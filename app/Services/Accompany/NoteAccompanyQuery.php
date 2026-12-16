<?php

namespace App\Services\Accompany;

use App\Models\{Production, Service};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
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
     * @param array{search?: string, multi?: array<int, string>, rubrica?: array<int, string>, city?: array<int, string>, only_ri?: bool} $criteria
     * @param array<string, mixed> $profile ActivityAccompanyProfile::for()
     * @param bool $withSapWaiting false = sem as finalizadas que aguardam o SAP (botão "Ocultar finalizadas")
     */
    public function query(string $serviceUuid, string $userId, array $criteria, array $profile, bool $withSapWaiting = true): Builder
    {
        $service = Service::query()->where('uuid', $serviceUuid)->first();
        $onlyRi  = (bool) ($criteria['only_ri'] ?? false);
        $returns = app(InternalReturnQuery::class);

        $query = Production::query()
            ->join('notes', 'productions.note_id', '=', 'notes.id')
            ->where('productions.service_id', $serviceUuid)
            ->where('productions.user_id', $userId)
            ->where(fn ($q) => $q->where('productions.completed', false)
                ->when($withSapWaiting && $service && !$onlyRi, fn ($w) => $w->orWhere(fn ($done) => SapUnchanged::applyNoteHold($done, $service))))
            // RI fica em "Meus RIs" (a mesma lista, só com RI); fora dela, nunca aparece.
            ->tap(fn ($q) => $onlyRi ? $returns->onlyInternalReturns($q) : $returns->excludeInternalReturns($q))
            ->select('productions.*')
            ->with('Note');

        // Nota/OV, pedido, material e ordem (`AccompanySearch`), sempre dentro do escopo do usuário.
        AccompanySearch::term($query, $criteria['search'] ?? '');
        AccompanySearch::exact($query, (array) ($criteria['multi'] ?? []));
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
