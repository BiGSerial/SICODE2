<?php

namespace App\Services\Payment\Letters;

use App\Jobs\Files\GeneratePaymentLetterZipJob;
use App\Models\{File, FileDownloadBatch, FiveNote, Notetimeline, Production, User, WorkReport};
use App\Models\Payment\{PaymentLetter, PaymentLetterReceipt};
use App\Services\Files\{FileStorageService, StorageContextResolver};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Support\Errors\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Regra única da carta de pagamento (docs/pagamento/CARTA_DE_PAGAMENTO.md).
 *
 * Encerramento da Medição/Pagamento (`plan()` diz o que a tela pede; `close()` grava, dentro da transação do encerramento):
 * - Parcial e final sem D5: a carta (ou o motivo de não haver) é obrigatória e é liberada na hora.
 * - Final com D5 no 1º ciclo (D5 despachada à parceira): a carta é anexada e fica RETIDA, invisível para a parceira.
 * - Final no 2º ciclo (D5 fiscalizada, arquivada pela Medição): libera a carta retida; se não houver (D5 antiga, ou o
 *   1º ciclo encerrou sem carta), pede a carta ou o motivo, como no caso normal.
 *
 * A data da parceira é sempre `released_at`; `attached_at` fica para a auditoria e vai no histórico da nota.
 * "Assinatura" = sha256 do arquivo (conferido antes de cada download) + sha256 do registro (arquivo, vínculo, quem e quando).
 */
class PaymentLetterService
{
    public const MAX_KB = 20480;

    public const MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MIN_REASON = 20;

    public const STATEMENT_VERSION = 'payment_letter_receipt_2026_12_18_v2';

    public const TIMELINE_CATEGORY = 'payment_letter';

    /** Máximo de cartas por ZIP (montado em fila). */
    public const ZIP_LIMIT = 1000;

    /** Status do histórico da nota: 0 não é status de atividade, então não interfere em quem lê "iniciou/pausou/encerrou". */
    private const TIMELINE_STATUS = 0;

    public function __construct(
        private readonly FileStorageService $storage,
        private readonly StorageContextResolver $context,
    ) {
    }

    /**
     * O que o encerramento desta medição faz com a carta.
     *
     * @return array{mode: 'attach_release'|'attach_retain'|'release_retained', kind: string, retained: Collection<int, PaymentLetter>}
     */
    public function plan(Production $production, ?FiveNote $five, bool $creatingD5 = false): array
    {
        $kind   = $production->partial ? PaymentLetter::KIND_PARTIAL : PaymentLetter::KIND_FINAL;
        $staged = $this->stagedFor($production);

        // Parcial não tem D5: paga e libera.
        if ($kind === PaymentLetter::KIND_PARTIAL) {
            return ['mode' => 'attach_release', 'kind' => $kind, 'retained' => collect(), 'staged' => $staged];
        }

        if ($creatingD5 || ($five && !$five->is_supervisioned)) {
            return ['mode' => 'attach_retain', 'kind' => $kind, 'retained' => collect(), 'staged' => $staged];
        }

        $retained = $five
            ? PaymentLetter::query()->where('five_note_id', $five->id)->where('status', PaymentLetter::STATUS_RETAINED)->with('AttachedBy:id,name')->get()
            : collect();

        return ['mode' => $retained->isNotEmpty() ? 'release_retained' : 'attach_release', 'kind' => $kind, 'retained' => $retained, 'staged' => $staged];
    }

    /** Carta associada em lote a esta medição, ainda não usada por um encerramento (a mais recente). */
    public function stagedFor(Production $production): ?PaymentLetter
    {
        return PaymentLetter::query()
            ->where('production_id', $production->id)
            ->where('status', PaymentLetter::STATUS_STAGED)
            ->with('AttachedBy:id,name')
            ->latest('id')
            ->first();
    }

    /** A carta (ou o motivo de não haver) é obrigatória para encerrar? Hoje não: config `sicode.payment_letter.required`. */
    public static function required(): bool
    {
        return (bool) config('sicode.payment_letter.required', false);
    }

    /** Sem carta e sem "Não há carta": só vale quando a carta não é obrigatória (nada é gravado). */
    public static function skipped(?UploadedFile $upload, bool $noLetter): bool
    {
        return !self::required() && !$noLetter && !$upload;
    }

    /** Recusa antes de abrir a transação: carta ou motivo, formato e tamanho. */
    public function validateInput(array $plan, ?UploadedFile $upload, bool $noLetter, ?string $reason): void
    {
        if ($plan['mode'] === 'release_retained' || self::skipped($upload, $noLetter)) {
            return;
        }

        // A carta associada em lote vale como a anexada aqui (sem outro arquivo e sem "Não há carta").
        if (!$upload && !$noLetter && ($plan['staged'] ?? null)) {
            return;
        }

        if ($noLetter) {
            if (mb_strlen(trim((string) $reason)) < self::MIN_REASON) {
                throw PaymentLetterException::of(ErrorCode::PaymentLetterReasonTooShort, 'Descreva por que não há carta de pagamento (mínimo de ' . self::MIN_REASON . ' caracteres). O motivo fica registrado para auditoria.');
            }

            return;
        }

        if (!$upload) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterRequired, 'Anexe a carta de pagamento ou marque "Não há carta" e descreva o motivo.');
        }

        $extension = strtolower((string) $upload->getClientOriginalExtension());

        if (!in_array($extension, self::MIMES, true) || ($upload->getSize() ?: 0) > self::MAX_KB * 1024) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterFileInvalid, 'A carta de pagamento deve ser PDF, JPG ou PNG, com até 20 MB.');
        }
    }

    /**
     * Grava o que o encerramento decidiu. Chamado dentro da transação do encerramento, depois que a D5 (se houver) já existe.
     *
     * @return Collection<int, PaymentLetter> cartas gravadas ou liberadas
     */
    public function close(Production $production, ?FiveNote $five, array $plan, ?UploadedFile $upload, bool $noLetter, ?string $reason, User $user, ?string $scopeLabel = null): Collection
    {
        $this->validateInput($plan, $upload, $noLetter, $reason);

        $staged = $plan['staged'] ?? null;

        // Outra carta ou "Não há carta" no encerramento: a associada em lote sai de cena (fica registrada como descartada).
        if ($staged && ($upload || $noLetter)) {
            $this->discard($staged, $user, $upload ? 'outra carta anexada no encerramento' : '"Não há carta" marcado no encerramento', $production);
            $staged = null;
        }

        if ($plan['mode'] === 'release_retained') {
            $letters = $plan['retained']->map(fn (PaymentLetter $letter) => $this->release($letter, $production, $user));

            return $staged ? $letters->push($this->promote($staged, $production, $five, $plan['kind'], false, $user)) : $letters;
        }

        if ($staged) {
            return collect([$this->promote($staged, $production, $five, $plan['kind'], $plan['mode'] === 'attach_retain', $user)]);
        }

        if (self::skipped($upload, $noLetter)) {
            return collect();
        }

        $retain   = $plan['mode'] === 'attach_retain';
        $identity = $this->identity($production, $five, $plan['kind']);
        $now      = now();

        $attributes = $identity + [
            'kind'          => $plan['kind'],
            'scope_label'   => $scopeLabel ? mb_substr($scopeLabel, 0, 120) : null,
            'production_id' => $production->id,
            'attached_by'   => $user->id,
            'attached_at'   => $now,
        ];

        if ($noLetter) {
            $attributes += [
                'status'         => PaymentLetter::STATUS_MISSING,
                'missing_reason' => trim((string) $reason),
            ];
        } else {
            $attributes += $this->storeFile($upload, $production) + [
                'status'      => $retain ? PaymentLetter::STATUS_RETAINED : PaymentLetter::STATUS_RELEASED,
                'released_by' => $retain ? null : $user->id,
                'released_at' => $retain ? null : $now,
            ];
        }

        [$attributes['signature'], $attributes['signature_payload']] = $this->sign([
            'event'          => 'attach',
            'kind'           => $attributes['kind'],
            'status'         => $attributes['status'],
            'note_id'        => $attributes['note_id'],
            'work_report_id' => $attributes['work_report_id'],
            'partial_id'     => $attributes['partial_id'],
            'five_note_id'   => $attributes['five_note_id'],
            'company_id'     => $attributes['company_id'],
            'production_id'  => $production->id,
            'file_sha256'    => $attributes['sha256'] ?? null,
            'original_name'  => $attributes['original_name'] ?? null,
            'missing_reason' => $attributes['missing_reason'] ?? null,
            'user_id'        => $user->id,
            'user_name'      => $user->name,
            'at'             => $now->toIso8601String(),
        ]);

        $letter = PaymentLetter::create($attributes);

        $this->timeline($letter, $user, match ($letter->status) {
            PaymentLetter::STATUS_MISSING  => "Usuário {$user->name} encerrou a medição sem carta de pagamento. Motivo: {$letter->missing_reason}",
            PaymentLetter::STATUS_RETAINED => "Usuário {$user->name} anexou a carta de pagamento, retida até o encerramento da D5" . ($five?->note_d5 ? " nº {$five->note_d5}" : '') . '. A parceira ainda não vê a carta.',
            default                        => "Usuário {$user->name} anexou a carta de pagamento e a liberou para a parceira.",
        }, $production);

        return collect([$letter]);
    }

    /**
     * Associa em lote a carta a uma medição da pilha (`PaymentLetterBatch`): o arquivo é gravado e assinado agora, mas a carta fica
     * guardada (`staged`), sem aparecer para a parceira nem para a Engenharia. O encerramento da Medição a usa como se tivesse sido
     * anexada ali (libera ou retém pela D5). Carta nova para a mesma medição substitui a anterior (que fica como descartada).
     */
    public function stage(Production $production, UploadedFile $upload, User $user, array $batch = []): PaymentLetter
    {
        $this->validateInput(['mode' => 'attach_release'], $upload, false, null);

        $previous = $this->stagedFor($production);
        $now      = now();
        $kind     = $production->partial ? PaymentLetter::KIND_PARTIAL : PaymentLetter::KIND_FINAL;

        $attributes = [
            'kind'          => $kind,
            'status'        => PaymentLetter::STATUS_STAGED,
            'note_id'       => $production->note_id,
            'production_id' => $production->id,
            'attached_by'   => $user->id,
            'attached_at'   => $now,
        ] + $this->storeFile($upload, $production);

        [$attributes['signature'], $attributes['signature_payload']] = $this->sign([
            'event'         => 'stage',
            'kind'          => $kind,
            'note_id'       => $production->note_id,
            'production_id' => $production->id,
            'file_sha256'   => $attributes['sha256'],
            'original_name' => $attributes['original_name'],
            'batch'         => $batch,
            'user_id'       => $user->id,
            'user_name'     => $user->name,
            'at'            => $now->toIso8601String(),
        ]);

        $letter = PaymentLetter::create($attributes);

        if ($previous) {
            $this->discard($previous, $user, "substituída pela carta {$letter->original_name}, associada em lote", $production);
        }

        $this->timeline($letter, $user, "Usuário {$user->name} associou em lote a carta de pagamento {$letter->original_name}. Ela fica guardada até o encerramento da Medição; a parceira ainda não vê.", $production);

        return $letter;
    }

    /** Encerramento usa a carta associada em lote: completa o vínculo (informe, D5, empresa), libera ou retém e assina de novo. */
    private function promote(PaymentLetter $letter, Production $production, ?FiveNote $five, string $kind, bool $retain, User $user): PaymentLetter
    {
        $now      = now();
        $identity = $this->identity($production, $five, $kind);

        $attributes = $identity + [
            'kind'        => $kind,
            'status'      => $retain ? PaymentLetter::STATUS_RETAINED : PaymentLetter::STATUS_RELEASED,
            'released_by' => $retain ? null : $user->id,
            'released_at' => $retain ? null : $now,
        ];

        [$attributes['signature'], $attributes['signature_payload']] = $this->sign([
            'event'           => 'attach',
            'from'            => 'staged',
            'staged_at'       => $letter->attached_at?->toIso8601String(),
            'staged_by'       => $letter->attached_by,
            'stage_signature' => $letter->signature,
            'kind'            => $kind,
            'status'          => $attributes['status'],
            'note_id'         => $attributes['note_id'],
            'work_report_id'  => $attributes['work_report_id'],
            'partial_id'      => $attributes['partial_id'],
            'five_note_id'    => $attributes['five_note_id'],
            'company_id'      => $attributes['company_id'],
            'production_id'   => $production->id,
            'file_sha256'     => $letter->sha256,
            'original_name'   => $letter->original_name,
            'user_id'         => $user->id,
            'user_name'       => $user->name,
            'at'              => $now->toIso8601String(),
        ]);

        $letter->forceFill($attributes)->save();

        $this->timeline($letter, $user, $retain
            ? "Usuário {$user->name} encerrou a medição com a carta de pagamento associada em lote ({$letter->original_name}), retida até o encerramento da D5" . ($five?->note_d5 ? " nº {$five->note_d5}" : '') . '. A parceira ainda não vê a carta.'
            : "Usuário {$user->name} encerrou a medição e liberou para a parceira a carta de pagamento associada em lote ({$letter->original_name}).", $production);

        return $letter;
    }

    private function discard(PaymentLetter $letter, User $user, string $why, ?Production $production): void
    {
        $letter->forceFill(['status' => PaymentLetter::STATUS_DISCARDED])->save();

        $this->timeline($letter, $user, "Carta de pagamento associada em lote ({$letter->original_name}) descartada: {$why}.", $production);
    }

    /** Libera a carta retida da D5 (2º ciclo encerrado pela Medição). */
    public function release(PaymentLetter $letter, Production $production, User $user): PaymentLetter
    {
        if ($letter->status !== PaymentLetter::STATUS_RETAINED) {
            return $letter;
        }

        $now = now();

        $letter->forceFill([
            'status'                => PaymentLetter::STATUS_RELEASED,
            'released_by'           => $user->id,
            'released_at'           => $now,
            'release_production_id' => $production->id,
        ])->save();

        $this->timeline($letter, $user, "Usuário {$user->name} encerrou a D5 e liberou a carta de pagamento para a parceira (anexada em {$letter->attached_at->format('d/m/Y H:i')}).", $production);

        return $letter;
    }

    /**
     * Recebimento pela parceira: confere acesso, declaração, nome completo e integridade; grava o aceite assinado e o histórico.
     * O download só acontece depois deste registro.
     */
    public function receive(PaymentLetter $letter, User $user, string $signedName, bool $accepted, ?string $ip = null, ?string $userAgent = null): PaymentLetterReceipt
    {
        $this->assertPartnerCanSee($letter, $user);

        if (!$accepted) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotAccepted, 'Leia e marque a declaração de recebimento para baixar a carta.');
        }

        $signedName = preg_replace('/\s+/u', ' ', trim($signedName));

        if (mb_strlen($signedName) < 5 || count(explode(' ', $signedName)) < 2) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNameRequired, 'Escreva o seu nome completo (nome e sobrenome) para assinar o recebimento.');
        }

        $this->assertIntegrity($letter);

        $now       = now();
        $statement = $this->statementText($letter);

        [$signature, $payload] = $this->sign([
            'event'             => 'receipt',
            'payment_letter_id' => $letter->id,
            'letter_signature'  => $letter->signature,
            'file_sha256'       => $letter->sha256,
            'statement_version' => self::STATEMENT_VERSION,
            'statement_text'    => $statement,
            'signed_name'       => $signedName,
            'user_id'           => $user->id,
            'user_name'         => $user->name,
            'company_id'        => $user->company_id,
            'ip'                => $ip,
            'at'                => $now->toIso8601String(),
        ]);

        $receipt = $letter->Receipts()->create([
            'user_id'           => $user->id,
            'company_id'        => $user->company_id,
            'signed_name'       => $signedName,
            'statement_text'    => $statement,
            'statement_version' => self::STATEMENT_VERSION,
            'file_sha256'       => $letter->sha256,
            'integrity_ok'      => true,
            'ip'                => $ip,
            'user_agent'        => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            'accepted_at'       => $now,
            'signature'         => $signature,
            'signature_payload' => $payload,
        ]);

        if (!$letter->first_received_at) {
            $letter->forceFill(['first_received_at' => $now])->save();
        }

        $this->timeline($letter, $user, "Parceira recebeu a carta de pagamento: declaração aceita e assinada por \"{$signedName}\" (usuário {$user->name}).", null);

        return $receipt;
    }

    /**
     * Parceira: depois do recebimento assinado (por qualquer usuário da empresa), baixa de novo sem assinar outra vez.
     * Continua conferindo a visibilidade e a integridade do arquivo.
     */
    public function downloadReceived(PaymentLetter $letter, User $user): StreamedResponse
    {
        $this->assertPartnerCanSee($letter, $user);

        if ($letter->first_received_at === null) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotSigned, 'Assine o recebimento da carta antes do primeiro download.');
        }

        $this->assertIntegrity($letter);

        return $this->download($letter);
    }

    public function download(PaymentLetter $letter): StreamedResponse
    {
        return $this->storage->download($this->transientFile($letter), $this->downloadName($letter));
    }

    /** Nome do arquivo entregue: o original com a versão (ex.: carta_v2.pdf), o mesmo gravado no storage. */
    public function downloadName(PaymentLetter $letter): string
    {
        return basename((string) $letter->path) ?: 'carta.' . ($letter->extension ?: 'pdf');
    }

    /**
     * Engenharia: só baixa depois que a parceira assinou o recebimento; daí em diante, quantas vezes quiser.
     * Retida (D5 aberta), liberada sem aceite e "sem carta" aparecem na lista, mas sem download.
     */
    public function engineerCanDownload(PaymentLetter $letter): bool
    {
        return $letter->isReleased() && $letter->hasFile() && $letter->first_received_at !== null;
    }

    public function downloadForEngineer(PaymentLetter $letter, User $user): StreamedResponse
    {
        if (!$this->engineerCanDownload($letter) || !$user->can('engineer')) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotSigned, 'A carta só pode ser baixada depois que a parceira assinar o recebimento.');
        }

        $this->assertIntegrity($letter);

        return $this->download($letter);
    }

    /**
     * Visualização na tela da Engenharia (miniatura da 1ª página e "Abrir"): mesmas regras do download, mas abre no navegador.
     */
    public function previewForEngineer(PaymentLetter $letter, User $user): \Illuminate\Http\Response
    {
        if (!$this->engineerCanDownload($letter) || !$user->can('engineer')) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotSigned, 'A carta só pode ser vista depois que a parceira assinar o recebimento.');
        }

        $name = $this->downloadName($letter);

        return response($this->storage->get($this->transientFile($letter)), 200, [
            'Content-Type'           => $letter->mime ?: 'application/pdf',
            'Content-Disposition'    => 'inline; filename="' . addslashes($name) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=300',
        ]);
    }

    /**
     * Download em massa (Engenharia): só as cartas assinadas; o ZIP é montado em fila e o link chega na Central de Notificações.
     *
     * @param  array<int, int|string>  $letterIds
     * @return int quantas cartas entram no ZIP
     */
    public function queueZip(array $letterIds, User $user): int
    {
        $ids = PaymentLetter::query()
            ->whereIn('id', array_map('intval', $letterIds))
            ->where('status', PaymentLetter::STATUS_RELEASED)
            ->whereNotNull('path')
            ->whereNotNull('first_received_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotSigned, 'Nenhuma das cartas escolhidas foi assinada pela parceira ainda. Só cartas assinadas podem ser baixadas.');
        }

        if (count($ids) > self::ZIP_LIMIT) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterRule, 'Escolha até ' . self::ZIP_LIMIT . ' cartas por ZIP (' . count($ids) . ' no filtro). Use os filtros para dividir.');
        }

        $batch = FileDownloadBatch::create(['user_id' => $user->id, 'status' => 'queued', 'file_ids' => $ids, 'output_pattern' => null]);

        GeneratePaymentLetterZipJob::dispatch($batch->id);

        return count($ids);
    }

    /** Recalcula o SHA-256 do arquivo e compara ao gravado no anexo; divergiu, nada é entregue. */
    public function assertIntegrity(PaymentLetter $letter, ?string $localPath = null): void
    {
        $file = $this->transientFile($letter);

        if (!$this->storage->exists($file) || !$this->storage->matchesStoredChecksum($file, $localPath)) {
            // O id do erro vai ao log com a carta (CodedException::errorId), para o suporte achar a divergência.
            throw PaymentLetterException::of(ErrorCode::PaymentLetterIntegrity, 'O arquivo da carta não confere com o que foi anexado no SICODE. O download foi bloqueado; avise a Medição/Pagamento.');
        }
    }

    /** Cópia local do arquivo para quem precisa de caminho físico (ZIP). O chamador apaga depois. */
    public function temporaryLocalCopy(PaymentLetter $letter): ?string
    {
        return $this->storage->temporaryLocalCopy($this->transientFile($letter));
    }

    /** Declaração que a parceira aceita; entra inteira no recebimento e na assinatura. */
    /** Abertura e fecho da declaração (o meio são os dados da carta, `statementFacts`). */
    public const STATEMENT_INTRO = 'Declaro, em nome da empresa, que recebi a carta de pagamento identificada abaixo e que o arquivo entregue é o mesmo registrado no SICODE.';

    public const STATEMENT_CLOSING = 'Assino com o meu nome completo. O recebimento fica registrado com o meu usuário, a data, a hora e o endereço de acesso.';

    /**
     * Dados da carta mostrados na declaração (rótulo, valor, ícone) e gravados no texto assinado.
     *
     * @return array<int, array{label: string, value: string, icon: string}>
     */
    public function statementFacts(PaymentLetter $letter): array
    {
        $reference = match (true) {
            $letter->kind === PaymentLetter::KIND_PARTIAL => 'Informe parcial nº ' . ($letter->partial_id ?? '—'),
            (bool) $letter->work_report_id                => 'Informe final nº ' . $letter->work_report_id,
            default                                       => 'D5 nº ' . ($letter->FiveNote?->note_d5 ?? '—'),
        };

        return [
            ['label' => 'Nota/OV', 'value' => (string) ($letter->Note?->note ?? '—'), 'icon' => 'ri-file-list-3-line'],
            ['label' => 'Referência', 'value' => $reference, 'icon' => 'ri-links-line'],
            ['label' => 'Empresa', 'value' => (string) ($letter->Company?->name ?? '—'), 'icon' => 'ri-building-line'],
            ['label' => 'Liberada pela EDP em', 'value' => $letter->released_at?->format('d/m/Y H:i') ?? '—', 'icon' => 'ri-calendar-check-line'],
            ['label' => 'Código de integridade (SHA-256)', 'value' => (string) $letter->sha256, 'icon' => 'ri-shield-check-line'],
        ];
    }

    /** Texto assinado no recebimento: abertura, os dados da carta (um por linha) e o fecho. */
    public function statementText(PaymentLetter $letter): string
    {
        $facts = collect($this->statementFacts($letter))->map(fn ($f) => $f['label'] . ': ' . $f['value'])->implode("\n");

        return self::STATEMENT_INTRO . "\n\n" . $facts . "\n\n" . self::STATEMENT_CLOSING;
    }

    /** A parceira só vê carta liberada, com arquivo, da empresa dela (matriz enxerga as unidades). */
    public function assertPartnerCanSee(PaymentLetter $letter, User $user): void
    {
        $permission = $letter->kind === PaymentLetter::KIND_PARTIAL ? 'partial_reports.payment_letters' : 'conclusion_reports.payment_letters';

        $visible = $user->superadm || in_array((string) $letter->company_id, PartnerAccessGate::visibleCompanyIdsFor($user), true);

        if (!$letter->isReleased() || !$letter->hasFile() || !$visible || !PartnerAccessGate::allows($user, $permission)) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterNotAvailable, 'Esta carta de pagamento não está disponível para a sua empresa.');
        }
    }

    /** @return array{note_id: int, work_report_id: ?int, partial_id: ?int, five_note_id: ?int, company_id: ?string} */
    private function identity(Production $production, ?FiveNote $five, string $kind): array
    {
        $context = $production->measurementContext;

        if ($kind === PaymentLetter::KIND_PARTIAL) {
            $partial = $context?->partial ?? $production->partialForThis();

            return [
                'note_id'        => $production->note_id,
                'work_report_id' => null,
                'partial_id'     => $partial?->id,
                'five_note_id'   => null,
                'company_id'     => $partial?->company_id,
            ];
        }

        $report = $context?->workReport
            ?? ($five?->work_report_id ? WorkReport::find($five->work_report_id) : null)
            ?? $production->currentWorkReportsForStage(\App\Models\WorkReportFlowProduction::STAGE_PAYMENT)->first()
            ?? $production->Note?->WorkForm;

        return [
            'note_id'        => $production->note_id,
            'work_report_id' => $report?->id,
            'partial_id'     => null,
            'five_note_id'   => $five?->id,
            // "Parceira dona do informe"; D5 sem informe fica com a empresa da D5.
            'company_id' => $report?->company_id ?? $five?->company_id,
        ];
    }

    private function storeFile(UploadedFile $upload, Production $production): array
    {
        $extension = strtolower((string) $upload->getClientOriginalExtension());
        $directory = $this->context->scopedDirectory('payment_letters/' . $production->note_id);
        $disk      = $this->context->filesDisk();
        $name      = $this->versionedName((string) $upload->getClientOriginalName(), $extension, $directory, $disk);
        $stored    = $this->storage->putUploadedAs($upload, $directory, $name, $disk);

        return [
            'original_name' => mb_substr((string) $upload->getClientOriginalName(), 0, 255),
            'disk'          => $stored['disk'],
            'path'          => $stored['path'],
            'mime'          => $stored['mime'],
            'extension'     => $extension,
            'size'          => $stored['size'],
            'sha256'        => $stored['sha256'],
        ];
    }

    /**
     * Nome original + versão (carta.pdf → carta_v1.pdf, carta_v2.pdf…): carta de mesmo nome nunca sobrescreve outra.
     * A versão conta as cartas já gravadas com o mesmo nome original e pula qualquer nome que já exista no disco.
     */
    public function versionedName(string $originalName, string $extension, string $directory, string $disk): string
    {
        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $base = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', \Illuminate\Support\Str::ascii($base)) ?? '', '._-');
        $base = mb_substr($base !== '' ? $base : 'carta', 0, 150);

        $version = PaymentLetter::query()->where('original_name', $originalName)->count() + 1;

        while ($this->storage->exists(new File(['path' => "{$directory}/{$base}_v{$version}.{$extension}", 'disk' => $disk]))) {
            $version++;
        }

        return "{$base}_v{$version}.{$extension}";
    }

    /** Modelo transitório para o FileStorageService (a carta não entra na tabela `files`, senão apareceria nos anexos da nota). */
    private function transientFile(PaymentLetter $letter): File
    {
        return new File(['path' => $letter->path, 'disk' => $letter->disk, 'sha256' => $letter->sha256, 'mime' => $letter->mime]);
    }

    /** @return array{0: string, 1: array} */
    private function sign(array $payload): array
    {
        return [hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $payload];
    }

    private function timeline(PaymentLetter $letter, User $user, string $info, ?Production $production): void
    {
        Notetimeline::create([
            'note_id'       => $letter->note_id,
            'service_id'    => $production?->service_id ?? $letter->Production?->service_id,
            'user_id'       => $user->id,
            'info'          => $info,
            'status'        => self::TIMELINE_STATUS,
            'production_id' => $production?->id,
            'category'      => self::TIMELINE_CATEGORY,
        ]);
    }
}
