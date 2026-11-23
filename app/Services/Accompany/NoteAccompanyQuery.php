<?php

namespace App\Services\Accompany;

use App\Models\{Production, Service};
use App\Support\Ops\SapUnchanged;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta do ACOMPANHAMENTO de Serviços das atividades "por nota" (Análises, Pré-análise, Cadastro, Incorporação, Reverso): a fila
 * de um usuário numa atividade (produções abertas e as finalizadas que ainda aguardam o SAP mudar, `SapUnchanged::applyNoteHold()`),
 * com busca e filtros. A tela (`IsActivityAccompanyList`) e o Excel
 * (`ExportNoteAccompanyListJob`) leem daqui, para mostrarem as mesmas Notas/OVs.
 */
class NoteAccompanyQuery
{
    /**
     * @param array{search?: string, multi?: array<int, string>, rubrica?: array<int, string>, city?: array<int, string>} $criteria
     * @param array<string, mixed> $profile ActivityAccompanyProfile::for()
     * @param bool $withSapWaiting false = sem as finalizadas que aguardam o SAP (botão "Ocultar finalizadas")
     */
    public function query(string $serviceUuid, string $userId, array $criteria, array $profile, bool $withSapWaiting = true): Builder
    {
        $service = Service::query()->where('uuid', $serviceUuid)->first();

        $query = Production::query()
            ->join('notes', 'productions.note_id', '=', 'notes.id')
            ->where('productions.service_id', $serviceUuid)
            ->where('productions.user_id', $userId)
            ->where(fn ($q) => $q->where('productions.completed', false)
                ->when($withSapWaiting && $service, fn ($w) => $w->orWhere(fn ($done) => SapUnchanged::applyNoteHold($done, $service))))
            ->select('productions.*')
            ->with('Note');

        $term = trim((string) ($criteria['search'] ?? ''));

        // Um só grupo: o OR da busca nunca pode escapar do escopo do usuário.
        $query->when($term !== '', function ($q) use ($term) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';

            return $q->where(fn ($w) => $w->where('notes.note', 'like', $like)->orWhere('notes.material', 'like', $like)->orWhere('notes.numPedido', 'like', $like));
        });

        $query->when($criteria['multi'] ?? [], fn ($q, $multi) => $q->where(fn ($w) => $w->whereIn('notes.note', $multi)->orWhereIn('notes.numPedido', $multi)));
        $query->when($criteria['rubrica'] ?? [], fn ($q, $values) => $q->whereIn('notes.rubrica', $values));
        $query->when($criteria['city'] ?? [], fn ($q, $values) => $q->whereIn('notes.lexp', $values));

        return $query
            ->orderByDesc('productions.priority')
            // Finalizada com SAP pendente (24 h ou mais) no topo; finalizada há pouco, aguardando o SAP, no fim.
            ->orderByRaw('CASE WHEN productions.completed = 1 THEN (CASE WHEN productions.completed_at <= ? THEN 0 ELSE 2 END) ELSE 1 END ASC', [now()->subHours(SapUnchanged::PENDING_HOURS)])
            ->orderBy($profile['order'] === 'days_left' ? 'notes.days_left' : 'notes.dt_created')
            ->orderBy('productions.id');
    }
}
