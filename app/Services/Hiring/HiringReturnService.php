<?php

namespace App\Services\Hiring;

use App\Enum\InternalReturnStatus;
use App\Models\{Comment, File, HiringWaiting, Note, Order, User, Viability};
use App\Services\Files\FileUploadService;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Errors\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Regras do Retorno Interno (RI) da Contratação (docs/ERROS.md, 500–509). Toda ação recebe ids do navegador e só age sobre o que a
 * consulta da tela (`HiringReturnQuery`) devolve; a recusa sai com código.
 */
class HiringReturnService
{
    private const GONE = 'Este retorno interno não está mais na lista da Contratação. Atualize a tela.';

    /** Mensagens do RI que seguem para a viabilidade (a conversa solta fica só no RI). */
    private const CARRIED = ['request' => 'Pedido', 'complement' => 'Pedido atualizado', 'return' => 'Devolvido para correção', 'delivery' => 'Entrega', 'legacy' => 'Conversa'];

    public function __construct(private readonly HiringReturnQuery $query, private readonly InternalReturnQuery $returns)
    {
    }

    /**
     * Abre RI para as obras escolhidas na Lista de Contratação: grava a espera (`HiringWaiting`) e pede o RI ao módulo, que manda para o
     * último executor ativo ou para a fila do despacho. Obra que já tem RI aberto no serviço por outra área ganha o RI da Contratação com
     * a marca de conflito, e o despachante do destino decide (`conflicts`). Obra que já espera um retorno desse serviço = `skipped`.
     *
     * @param array<int, int|string> $noteIds
     *
     * @return array{created: array<int, string>, conflicts: array<int, string>, skipped: array<int, string>}
     */
    public function open(array $noteIds, string $serviceUuid, ?string $category, ?int $subcategoryId, ?string $reason, string $comment, User $by): array
    {
        HiringAccess::assertCanWork($by);

        if (!app(InternalReturnSettings::class)->destinationsFor(HiringInternalReturnOrigin::KEY)->contains('uuid', $serviceUuid)) {
            throw HiringException::of(ErrorCode::HiringReturnServiceInvalid, 'Serviço de destino inválido para retorno interno.');
        }

        $notes = Note::whereIn('id', array_values(array_unique(array_map('intval', $noteIds))))->orderBy('id')->get();

        if ($notes->isEmpty()) {
            throw HiringException::of(ErrorCode::HiringReturnNothingSelected, 'Nenhuma obra válida foi selecionada para o retorno interno.');
        }

        $waiting   = $this->waitingNotes($notes->pluck('id')->all(), $serviceUuid);
        $created   = [];
        $conflicts = [];
        $skipped   = [];

        DB::transaction(function () use ($notes, $waiting, $serviceUuid, $category, $subcategoryId, $reason, $comment, $by, &$created, &$conflicts, &$skipped) {
            foreach ($notes as $note) {
                if (isset($waiting[$note->id])) {
                    $skipped[] = (string) $note->note;

                    continue;
                }

                $wait = HiringWaiting::create(['note_id' => $note->id, 'user_id' => $by->id, 'category' => $reason ?: $category]);
                $ref  = HiringInternalReturn::request($wait, $serviceUuid, $comment, $category, $by, null, $subcategoryId);

                $created[] = (string) $note->note;

                if ($this->returns->find($ref)?->conflictWithId) {
                    $conflicts[] = (string) $note->note;
                }
            }
        });

        return compact('created', 'conflicts', 'skipped');
    }

    /**
     * RI da espera pronto para complementar o pedido (`complement`, ainda com o destino) ou devolver a entrega (`return`, já entregue) no
     * detalhe do RI. Só quem acompanha o RI faz isso: outra pessoa da Contratação passa a acompanhá-lo aqui.
     */
    public function follow(int $waitingId, string $action, User $by): InternalReturnRef
    {
        HiringAccess::assertCanWork($by);

        return DB::transaction(function () use ($waitingId, $action, $by) {
            $waiting = $this->find($waitingId);
            $ref     = HiringInternalReturn::ref($waiting);
            $status  = $ref ? $this->returns->find($ref)?->effectiveStatus : null;

            if ($action === 'return' && $status !== InternalReturnStatus::DELIVERED) {
                throw $status?->isWithDestination()
                    ? HiringException::of(ErrorCode::HiringReturnStillOpen, "O retorno interno da obra {$waiting->Note?->note} ainda está em resolução.")
                    : HiringException::of(ErrorCode::HiringReturnClosed, "O retorno interno da obra {$waiting->Note?->note} já foi encerrado: abra um novo.");
            }

            if ($action === 'complement' && !$status?->isWithDestination()) {
                throw HiringException::of(ErrorCode::HiringReturnClosed, "O retorno interno da obra {$waiting->Note?->note} já foi entregue ou encerrado: não dá mais para atualizar o pedido. Devolva para correção.");
            }

            HiringInternalReturn::follow($ref, $by);

            return $ref;
        });
    }

    /** Detalhe do RI da espera (pedido, conversa e histórico): só consulta, não muda quem acompanha. */
    public function detail(int $waitingId, User $by): InternalReturnRef
    {
        HiringAccess::assertCanWork($by);

        return HiringInternalReturn::ref($this->find($waitingId))
            ?? throw HiringException::of(ErrorCode::HiringReturnNotInList, self::GONE);
    }

    /**
     * Cancela a espera: o RI em resolução é cancelado (o destino é avisado) e o já entregue é encerrado. O RI e a conversa ficam no
     * histórico. Qualquer usuário com acesso à Contratação cancela (`HiringAccess`).
     */
    public function cancel(int $waitingId, User $by): string
    {
        HiringAccess::assertCanWork($by);

        $waiting = $this->find($waitingId);
        $note    = (string) $waiting->Note?->note;

        DB::transaction(function () use ($waiting, $by) {
            HiringInternalReturn::dismiss($waiting, $by);
            $waiting->delete();
        });

        return $note;
    }

    /**
     * Envia para a viabilidade as obras de RIs da espera já resolvidos. `items` = [waitingId => ['contratar' => bool, 'reter' => bool,
     * 'files' => UploadedFile[]]]. Conclui a espera, cria a viabilidade com as ordens abertas e anexa os arquivos de projeto.
     *
     * @param array<int, array{contratar?: bool, reter?: bool, files?: array<int, UploadedFile>}> $items
     */
    public function viabilize(array $items, string $companyId, string $engineerId, User $by): int
    {
        if (!$items) {
            throw HiringException::of(ErrorCode::HiringReturnNothingSelected, 'Nenhum retorno interno selecionado para enviar à viabilidade.');
        }

        HiringAccess::assertCanWork($by);

        $waitings = $this->query->query(['ids' => array_keys($items)])->with('Note', 'User')->get()->keyBy('id');
        $returns  = $this->returns->findMany($waitings->pluck('reclaim_id')->map(fn ($id) => (int) $id)->all());

        foreach (array_keys($items) as $id) {
            $waiting = $waitings->get($id);

            if (!$waiting) {
                throw HiringException::of(ErrorCode::HiringReturnNotInList, 'Um ou mais retornos internos não estão mais na lista. Atualize a tela.');
            }

            if ($returns->get((int) $waiting->reclaim_id)?->effectiveStatus->isWithDestination()) {
                throw HiringException::of(ErrorCode::HiringReturnStillOpen, "O retorno interno da obra {$waiting->Note?->note} ainda está em resolução.");
            }
        }

        DB::transaction(function () use ($items, $waitings, $companyId, $engineerId, $by) {
            foreach ($items as $id => $item) {
                $waiting = $waitings->get($id);
                $note    = $waiting->Note;
                $orders  = Order::where('note_id', $note->id)->where('statusSist', 'not like', 'ENC%')->where('statusSist', 'not like', 'ENT%')->pluck('id');

                if ($orders->isEmpty()) {
                    throw HiringException::of(ErrorCode::HiringReturnNoOpenOrder, "A obra {$note->note} não tem ordem aberta para a viabilidade.");
                }

                // A Contratação aceitou o retorno: o RI entregue é validado (encerrado) e a espera sai da lista.
                HiringInternalReturn::accept($waiting, $by);
                $waiting->update(['complete' => true]);

                $retain    = !empty($item['reter']);
                $hire      = !empty($item['contratar']);
                $viability = Viability::create([
                    'note_id'         => $note->id,
                    'user_id'         => $by->id,
                    'company_id'      => $companyId,
                    'engineer_id'     => $engineerId,
                    'sended_at'       => $retain ? null : now(),
                    'visible_partner' => $retain,
                    'hired'           => $hire,
                    'hired_at'        => $hire ? now() : null,
                    'status'          => $retain ? 16 : 1,
                ]);

                $viability->orders()->syncWithoutDetaching($orders->all());
                $this->carryConversation($waiting, $viability, $by);

                $files = array_values(array_filter((array) ($item['files'] ?? []), fn ($f) => $f instanceof UploadedFile));

                foreach ($files as $index => $file) {
                    $name = 'PROJETO_DESE_' . $note->note . '_F' . str_pad($index + 1, 2, '0', STR_PAD_LEFT) . '-' . str_pad(count($files), 2, '0', STR_PAD_LEFT);
                    $rev  = File::where('file_name', 'like', $name . '%')->count();

                    $created = app(FileUploadService::class)->create($file, $note, '/arquivos/PROJETO', $name . '_Rev-' . $rev, $file->extension(), [
                        'service_id' => null,
                        'suspicious' => false,
                    ]);

                    $viability->files()->syncWithoutDetaching([$created->id]);
                }
            }
        });

        return count($items);
    }

    /**
     * O que foi pedido e respondido no RI (pedido, atualizações, devoluções e entrega) entra na conversa da viabilidade, com autor e data
     * originais, para o engenheiro e o responsável. Como comentário restrito: a empreiteira não vê o RI.
     */
    private function carryConversation(HiringWaiting $waiting, Viability $viability, User $by): void
    {
        $ri = $waiting->reclaim_id ? $this->returns->find(InternalReturnRef::of((int) $waiting->reclaim_id)) : null;

        if (!$ri) {
            return;
        }

        foreach ($this->returns->conversation($ri->ref) as $message) {
            $title = self::CARRIED[$message->kind] ?? null;

            if (!$message->fromThisReturn || !$title || trim($message->message) === '') {
                continue;
            }

            $comment             = new Comment(['user_id' => $message->authorId ?? $by->id, 'message' => 'RI ' . $ri->destinationName . ' · ' . $title . ': ' . strip_tags($message->message), 'restrict' => true]);
            $comment->created_at = $message->createdAt;
            $viability->Comments()->save($comment);
        }
    }

    /** Espera que está na lista da Contratação; fora dela, recusa com código. */
    public function find(int $waitingId): HiringWaiting
    {
        return $this->query->query(['ids' => [$waitingId]])->with('Note', 'User')->first()
            ?? throw HiringException::of(ErrorCode::HiringReturnNotInList, self::GONE);
    }

    /**
     * Notas que já esperam retorno do serviço e ainda não foram decididas.
     *
     * @param array<int, int> $noteIds
     *
     * @return array<int, true> note_id => true
     */
    private function waitingNotes(array $noteIds, string $serviceUuid): array
    {
        return $this->query->query(['filters' => ['service' => [$serviceUuid]]])->whereIn('hiring_waitings.note_id', $noteIds)
            ->pluck('hiring_waitings.note_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }
}
