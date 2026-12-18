<?php

namespace App\Services\Payment\Letters;

use App\Models\{Order, Production, Service, User, WorkReportFlowProduction};
use App\Models\Payment\PaymentLetter;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Support\Errors\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\{Collection, Str};

/**
 * Cartas de pagamento em lote (docs/pagamento/CARTA_DE_PAGAMENTO.md): a Medição sobe vários arquivos e escolhe se o lote é de
 * informes finais ou parciais. Cada arquivo se acha pelo nome, "ORDEM - CENTRO DE TRABALHO - NOTA/OV"
 * (ex.: "200000098587 - ENGELGUA - 4900402693.pdf"):
 *
 * 1. a ordem acha, na pilha do usuário (a medição em aberto com ele, sem RI), a obra cujo informe (final ou parcial) tem essa ordem;
 * 2. a Nota/OV do nome tem de ser a da obra achada;
 * 3. a carta fica associada à medição (`PaymentLetterService::stage`), guardada até o encerramento, que segue a regra de sempre.
 *
 * Nada é associado fora da pilha do usuário. O centro de trabalho só aparece no resultado (não decide nada).
 */
class PaymentLetterBatch
{
    /** Arquivos por lote. */
    public const MAX_FILES = 200;

    /** ORDEM - CENTRO DE TRABALHO - NOTA/OV (separadores "-", "_" ou espaço; o que vier depois da Nota/OV é ignorado). */
    public const NAME_PATTERN = '/^\s*(\d{8,12})\s*[-_ ]+\s*([A-Za-z0-9]+)\s*[-_ ]+\s*(\d{6,12})(?!\d)/u';

    public const RESULTS = [
        'attached' => ['Associada', 'green', 'ri-checkbox-circle-line'],
        'replaced' => ['Associada (substituiu a anterior)', 'green', 'ri-refresh-line'],
        'name'     => ['Nome fora do padrão', 'red', 'ri-file-warning-line'],
        'file'     => ['Arquivo não aceito', 'red', 'ri-file-forbid-line'],
        'kind'     => ['Lote errado', 'amber', 'ri-arrow-left-right-line'],
        'order'    => ['Ordem fora da sua pilha', 'red', 'ri-search-line'],
        'note'     => ['Nota/OV não confere', 'red', 'ri-error-warning-line'],
        'twice'    => ['Repetida no lote', 'amber', 'ri-file-copy-line'],
        'error'    => ['Não gravada', 'red', 'ri-close-circle-line'],
    ];

    public function __construct(private readonly PaymentLetterService $letters)
    {
    }

    /** @return array{order: string, work_center: string, note: string}|null */
    public static function parseName(string $fileName): ?array
    {
        if (!preg_match(self::NAME_PATTERN, pathinfo($fileName, PATHINFO_FILENAME), $m)) {
            return null;
        }

        return ['order' => $m[1], 'work_center' => mb_strtoupper($m[2]), 'note' => $m[3]];
    }

    /**
     * Associa cada arquivo à medição certa da pilha. Um resultado por arquivo, na ordem recebida.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<array{file: string, status: string, message: string, order: ?string, work_center: ?string, note: ?string, production_id: ?int, letter_id: ?int}>
     */
    public function attach(array $files, string $kind, User $user, Service $service): array
    {
        if (!in_array($kind, [PaymentLetter::KIND_FINAL, PaymentLetter::KIND_PARTIAL], true)) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterRule, 'Escolha se o lote é de informes finais ou parciais.');
        }

        if (count($files) > self::MAX_FILES) {
            throw PaymentLetterException::of(ErrorCode::PaymentLetterRule, 'Envie até ' . self::MAX_FILES . ' cartas por lote (' . count($files) . ' no envio).');
        }

        $stack   = $this->stack($user, $service);
        $used    = [];
        $results = [];
        $batch   = ['id' => (string) Str::uuid(), 'kind' => $kind, 'files' => count($files)];

        foreach ($files as $file) {
            $name   = (string) $file->getClientOriginalName();
            $parsed = self::parseName($name);
            $row    = ['file' => $name, 'order' => $parsed['order'] ?? null, 'work_center' => $parsed['work_center'] ?? null, 'note' => $parsed['note'] ?? null, 'production_id' => null, 'letter_id' => null];

            $extension = strtolower((string) $file->getClientOriginalExtension());

            if (!in_array($extension, PaymentLetterService::MIMES, true) || ($file->getSize() ?: 0) > PaymentLetterService::MAX_KB * 1024) {
                $results[] = $row + ['status' => 'file', 'message' => 'A carta deve ser PDF, JPG ou PNG, com até 20 MB.'];

                continue;
            }

            if (!$parsed) {
                $results[] = $row + ['status' => 'name', 'message' => 'O nome deve ser "ORDEM - CENTRO DE TRABALHO - NOTA/OV" (ex.: 200000098587 - ENGELGUA - 4900402693).'];

                continue;
            }

            [$status, $message, $production] = $this->locate($stack, $parsed, $kind);

            if ($production && isset($used[$production->id])) {
                [$status, $message, $production] = ['twice', "Outro arquivo deste lote ({$used[$production->id]}) já é a carta desta obra.", null];
            }

            if (!$production) {
                $results[] = $row + ['status' => $status, 'message' => $message];

                continue;
            }

            try {
                $replacing = $this->letters->stagedFor($production) !== null;
                $letter    = $this->letters->stage($production, $file, $user, $batch + ['file' => $name, 'order' => $parsed['order'], 'work_center' => $parsed['work_center']]);

                $used[$production->id] = $name;
                $results[]             = ['production_id' => $production->id, 'letter_id' => $letter->id] + $row + [
                    'status'  => $replacing ? 'replaced' : 'attached',
                    'message' => $message . ($replacing ? ' A carta associada antes fica descartada.' : ''),
                ];
            } catch (PaymentLetterException $e) {
                $results[] = $row + ['status' => 'error', 'message' => $e->userMessage(['file' => $name, 'production_id' => $production->id])];
            }
        }

        return $results;
    }

    /**
     * Ordem primeiro: as obras da pilha cujo informe tem a ordem; depois a Nota/OV do nome confere a obra.
     *
     * @param  Collection<int, Production>  $stack
     * @return array{0: string, 1: string, 2: ?Production}
     */
    private function locate(Collection $stack, array $parsed, string $kind): array
    {
        $order   = self::digits($parsed['order']);
        $byOrder = $stack->filter(fn (Production $p) => in_array($order, $this->orders($p), true));
        $label   = $kind === PaymentLetter::KIND_PARTIAL ? 'parcial' : 'final';

        if ($byOrder->isEmpty()) {
            $sameNote = $stack->first(fn (Production $p) => $this->sameNote($p, $parsed['note']));

            return $sameNote
                ? ['order', "A ordem {$parsed['order']} não está no informe da Nota/OV {$parsed['note']} que está na sua pilha.", null]
                : ['order', "Nenhuma obra na sua pilha de medição tem a ordem {$parsed['order']} (Nota/OV {$parsed['note']}).", null];
        }

        $sameKind = $byOrder->filter(fn (Production $p) => (bool) $p->partial === ($kind === PaymentLetter::KIND_PARTIAL));

        if ($sameKind->isEmpty()) {
            $other = $kind === PaymentLetter::KIND_PARTIAL ? 'final' : 'parcial';

            return ['kind', "A ordem {$parsed['order']} está na sua pilha numa medição {$other}, não {$label}. Envie no lote de informes {$other}s.", null];
        }

        $match = $sameKind->filter(fn (Production $p) => $this->sameNote($p, $parsed['note']));

        if ($match->isEmpty()) {
            $notes = $sameKind->map(fn (Production $p) => $p->Note?->note)->filter()->unique()->implode(', ');

            return ['note', "A ordem {$parsed['order']} é da Nota/OV {$notes}, mas o nome do arquivo diz {$parsed['note']}.", null];
        }

        // Mais de uma medição em aberto da mesma obra com essa ordem: fica com a mais antiga (a primeira da fila).
        $production = $match->sortBy('id')->first();

        return ['attached', "Nota/OV {$production->Note?->note}, informe {$label}. Vai para a parceira quando a medição for encerrada.", $production];
    }

    /**
     * A pilha do usuário: medições em aberto com ele nesta atividade (como a lista "Acompanhamento"), sem RI e sem as finalizadas.
     *
     * @return Collection<int, Production>
     */
    public function stack(User $user, Service $service): Collection
    {
        $query = Production::query()
            ->where('service_id', $service->uuid)
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('completed')->orWhere('completed', false));

        app(InternalReturnQuery::class)->excludeInternalReturns($query);

        return $query->with([
            'Note:id,note',
            'Note.WorkForm:id,note_id',
            'Note.WorkForm.Orders:orders.id,orders.ordem',
            'Note.Partials:id,note_id',
            'Note.Partials.orders:orders.id,orders.ordem',
            'partialInforms.orders:orders.id,orders.ordem',
            'WorkReportFlowProductions' => fn ($q) => $q->where('stage', WorkReportFlowProduction::STAGE_PAYMENT)->where('is_current', true)
                ->with(['WorkReport:id,note_id', 'WorkReport.Orders:orders.id,orders.ordem']),
        ])->get();
    }

    /** Ordens do informe desta medição: o da parcial do vínculo, ou os informes finais do escopo (sem vínculo, o informe da nota). */
    private function orders(Production $production): array
    {
        if ($production->partial) {
            $partial = $production->partialInforms->first() ?? $production->Note?->Partials->sortByDesc('id')->first();
            $orders  = $partial?->orders ?? collect();
        } else {
            $reports = $production->currentWorkReportsForStage(WorkReportFlowProduction::STAGE_PAYMENT);
            $orders  = $reports->isNotEmpty()
                ? $reports->flatMap(fn ($report) => $report->Orders ?? collect())
                : ($production->Note?->WorkForm?->Orders ?? collect());
        }

        return $orders->map(fn (Order $order) => self::digits($order->ordem))->filter()->values()->all();
    }

    private function sameNote(Production $production, string $note): bool
    {
        return self::digits($production->Note?->note) === self::digits($note);
    }

    /** Só os dígitos, sem zeros à esquerda (o nome e o SAP às vezes diferem nisso). */
    private static function digits(mixed $value): string
    {
        return ltrim(preg_replace('/\D/', '', (string) $value), '0');
    }
}
