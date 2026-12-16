<?php

namespace App\Services\Hiring;

use App\Models\{File, HiringWaiting, Note, Order, Production, Reclaim, Service, User, Viability};
use App\Services\Files\FileUploadService;
use App\Support\Errors\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Regras do Retorno Interno (RI) da Contratação (docs/ERROS.md, 500–509). Toda ação recebe ids do navegador e só age sobre o que a
 * consulta da tela (`HiringReturnQuery`) devolve; a recusa sai com código.
 */
class HiringReturnService
{
    public function __construct(private HiringReturnQuery $query)
    {
    }

    /**
     * Abre RI para as obras escolhidas na Lista de Contratação: grava a espera (`HiringWaiting`) e o RI e, se a obra já teve
     * atividade no serviço de destino, devolve a atividade para o mesmo usuário (prioridade de D5). Obra que já tem RI aberto no
     * serviço por outra área não ganha RI novo: a Contratação passa a acompanhar o RI aberto (`linked`). Antes ela era pulada em
     * silêncio, a tela dizia "sucesso" e o RI nunca aparecia em "Aguardando retorno interno". Já acompanhado pela Contratação = `skipped`.
     *
     * @param array<int, int|string> $noteIds
     *
     * @return array{created: array<int, string>, linked: array<int, string>, skipped: array<int, string>}
     */
    public function open(array $noteIds, string $serviceUuid, string $category, string $comment, User $by): array
    {
        if (!Service::where('uuid', $serviceUuid)->where('canReturn', true)->exists()) {
            throw HiringException::of(ErrorCode::HiringReturnServiceInvalid, 'Serviço de destino inválido para retorno interno.');
        }

        $notes = Note::whereIn('id', array_values(array_unique(array_map('intval', $noteIds))))->get();

        if ($notes->isEmpty()) {
            throw HiringException::of(ErrorCode::HiringReturnNothingSelected, 'Nenhuma obra válida foi selecionada para o retorno interno.');
        }

        $created = [];
        $linked  = [];
        $skipped = [];

        DB::transaction(function () use ($notes, $serviceUuid, $category, $comment, $by, &$created, &$linked, &$skipped) {
            foreach ($notes as $note) {
                $active = Reclaim::where('note_id', $note->id)->where('service_id', $serviceUuid)->active()->with('Waiting')->latest('id')->first();

                if ($active) {
                    // RI já aberto no serviço (por outra área ou pela própria Contratação): não abre outro. Se a Contratação ainda não
                    // acompanha esse RI, passa a acompanhar (espera ligada a ele) e o pedido vira comentário do RI.
                    if ($active->Waiting && !$active->Waiting->complete) {
                        $skipped[] = (string) $note->note;

                        continue;
                    }

                    $active->Waiting?->delete();
                    HiringWaiting::create(['note_id' => $note->id, 'user_id' => $by->id, 'category' => $category, 'reclaim_id' => $active->id]);
                    $active->Comments()->create(['user_id' => $by->id, 'message' => $comment, 'restrict' => false, 'granted' => false, 'dismissed' => false]);
                    $linked[] = (string) $note->note;

                    continue;
                }

                $reclaim = Reclaim::create(['note_id' => $note->id, 'service_id' => $serviceUuid, 'category' => $category, 'completed' => false]);

                HiringWaiting::create(['note_id' => $note->id, 'user_id' => $by->id, 'category' => $category, 'reclaim_id' => $reclaim->id]);

                $reclaim->Comments()->create(['user_id' => $by->id, 'message' => $comment, 'restrict' => false, 'granted' => false, 'dismissed' => false]);

                $last = Production::where('note_id', $note->id)->where('service_id', $serviceUuid)->latest('created_at')->first();
                $user = $last ? User::find($last->user_id) : null;

                if ($user) {
                    $production = Production::create([
                        'note_id'     => $note->id,
                        'service_id'  => $serviceUuid,
                        'user_id'     => $user->id,
                        'company_id'  => $user->company_id,
                        'dispatch_by' => $by->id,
                        'att_by'      => $by->id,
                        'dt_note'     => $note->dt_status,
                        'dispatch_at' => now(),
                        'att_at'      => now(),
                        'status'      => 2,
                        'dt_status'   => $note->dt_status,
                        'd5'          => true,
                        'status_note' => $note->nstats,
                    ]);

                    $reclaim->update(['production_id' => $production->id]);
                }

                $created[] = (string) $note->note;
            }
        });

        return compact('created', 'linked', 'skipped');
    }

    /** RI da espera já resolvido volta para quem resolveu (reabre o RI e a atividade, com prioridade). */
    public function giveBack(int $reclaimId): Reclaim
    {
        $reclaim = $this->find($reclaimId);
        $waiting = $this->openWaiting($reclaim);

        if (!$reclaim->completed) {
            throw HiringException::of(ErrorCode::HiringReturnStillOpen, "O retorno interno da obra {$reclaim->Note?->note} ainda está em resolução.");
        }

        if (!$reclaim->Production) {
            throw HiringException::of(ErrorCode::HiringReturnNoActivity, "O retorno interno da obra {$reclaim->Note?->note} não tem atividade para devolver.");
        }

        DB::transaction(function () use ($reclaim, $waiting) {
            $waiting->update(['complete' => false]);
            $reclaim->update(['completed' => false, 'completed_at' => null]);
            $reclaim->Production->update([
                'completed'    => false,
                'completed_at' => null,
                'confirmed'    => false,
                'confirmed_at' => null,
                'status'       => 2,
                'priority'     => true,
            ]);
        });

        return $reclaim;
    }

    /**
     * Cancela o retorno interno, de qualquer origem: apaga o RI, a espera da Contratação (se houver), a ligação com a viabilidade e a
     * atividade aberta para ele. Qualquer usuário com acesso à Contratação cancela (`HiringAccess`).
     */
    public function cancel(int $reclaimId, User $by): string
    {
        HiringAccess::assertCanWork($by);

        $reclaim = $this->find($reclaimId);
        $note    = (string) $reclaim->Note?->note;

        DB::transaction(function () use ($reclaim) {
            $reclaim->Production?->delete();
            HiringWaiting::where('reclaim_id', $reclaim->id)->delete();
            $reclaim->Viabilities()->detach();
            $reclaim->Comments()->detach();
            $reclaim->delete();
        });

        return $note;
    }

    /**
     * Envia para a viabilidade as obras de RIs da espera já resolvidos. `items` = [reclaimId => ['contratar' => bool, 'reter' => bool,
     * 'files' => UploadedFile[]]]. Conclui a espera, cria a viabilidade com as ordens abertas e anexa os arquivos de projeto.
     *
     * @param array<int, array{contratar?: bool, reter?: bool, files?: array<int, UploadedFile>}> $items
     */
    public function viabilize(array $items, string $companyId, string $engineerId, User $by): int
    {
        if (!$items) {
            throw HiringException::of(ErrorCode::HiringReturnNothingSelected, 'Nenhum retorno interno selecionado para enviar à viabilidade.');
        }

        $reclaims = $this->query->query(['ids' => array_keys($items)])->with('Waiting', 'Note')->get()->keyBy('id');

        foreach (array_keys($items) as $id) {
            $reclaim = $reclaims->get($id);

            if (!$reclaim) {
                throw HiringException::of(ErrorCode::HiringReturnNotInList, 'Um ou mais retornos internos não estão mais na lista. Atualize a tela.');
            }

            $this->openWaiting($reclaim);

            if (!$reclaim->completed) {
                throw HiringException::of(ErrorCode::HiringReturnStillOpen, "O retorno interno da obra {$reclaim->Note?->note} ainda está em resolução.");
            }
        }

        DB::transaction(function () use ($items, $reclaims, $companyId, $engineerId, $by) {
            foreach ($items as $id => $item) {
                $reclaim = $reclaims->get($id);
                $note    = $reclaim->Note;
                $orders  = Order::where('note_id', $note->id)->where('statusSist', 'not like', 'ENC%')->where('statusSist', 'not like', 'ENT%')->pluck('id');

                if ($orders->isEmpty()) {
                    throw HiringException::of(ErrorCode::HiringReturnNoOpenOrder, "A obra {$note->note} não tem ordem aberta para a viabilidade.");
                }

                $reclaim->Waiting->update(['complete' => true]);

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

    /** RI que está na lista da Contratação; fora dela, recusa com código. */
    public function find(int $reclaimId): Reclaim
    {
        $reclaim = $this->query->query(['ids' => [$reclaimId]])->with('Waiting', 'Note', 'Production')->first();

        if (!$reclaim) {
            throw HiringException::of(ErrorCode::HiringReturnNotInList, 'Este retorno interno não está mais na lista da Contratação. Atualize a tela.');
        }

        return $reclaim;
    }

    private function openWaiting(Reclaim $reclaim): HiringWaiting
    {
        if (!$reclaim->Waiting || $reclaim->Waiting->complete) {
            throw HiringException::of(ErrorCode::HiringReturnWrongOrigin, 'Este retorno interno não é acompanhado pela Contratação.');
        }

        return $reclaim->Waiting;
    }
}
