<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Services\WorkSchedules\{PendingWorksQuery, WorkResponsibles};
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Responsáveis por regional (docs/programacao/README.md, "Papéis"): só leitura. Programador e responsável vêm do cadastro do usuário
 * (atividade Programação, chave Responsável e bases de construção associadas); aqui a Gestão vê a cobertura de cada regional.
 * Regras em WorkResponsibles; aqui só o estado da tela.
 */
class Members extends Component
{
    public const COVERAGE = ['' => 'Todas', 'sem_programador' => 'Sem programador', 'sem_responsavel' => 'Sem responsável'];

    public string $search = '';

    /** Cartão ligado: chave de COVERAGE. */
    public string $cobertura = '';

    protected $queryString = [
        'search'    => ['except' => '', 'as' => 'buscar'],
        'cobertura' => ['except' => ''],
    ];

    private ?WorkResponsibles $responsiblesMemo = null;

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->can('work_schedule.manage'), 403);
    }

    public function mount(): void
    {
        $this->setCoverage($this->cobertura);
    }

    public function setCoverage(string $coverage): void
    {
        $this->cobertura = array_key_exists($coverage, self::COVERAGE) ? $coverage : '';
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'cobertura']);
    }

    private function responsibles(): WorkResponsibles
    {
        return $this->responsiblesMemo ??= app(WorkResponsibles::class);
    }

    /**
     * Regionais dos municípios e as que só aparecem no cadastro de alguém (base que saiu dos municípios), para nada ficar escondido.
     *
     * @return array<string, string> regional => região
     */
    private function bases(): array
    {
        $responsibles = $this->responsibles();

        return $responsibles->bases()
            + array_fill_keys(array_keys($responsibles->programmersByBase()), '')
            + array_fill_keys(array_keys($responsibles->responsiblesByBase()), '');
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function filtered(Collection $rows): Collection
    {
        $term = mb_strtolower(trim($this->search));

        return $rows
            ->when($this->cobertura === 'sem_programador', fn (Collection $all) => $all->where('programmers', []))
            ->when($this->cobertura === 'sem_responsavel', fn (Collection $all) => $all->where('responsibles', []))
            ->when($term !== '', fn (Collection $all) => $all->filter(fn (array $row) => str_contains(
                mb_strtolower(implode(' ', [$row['base'], $row['region'], ...array_column($row['programmers'], 'name'), ...array_column($row['responsibles'], 'name')])),
                $term
            )))
            ->values();
    }

    public function render()
    {
        $responsibles = $this->responsibles();
        $pending      = app(PendingWorksQuery::class)->pendingByBase();
        $programmers  = $responsibles->programmersByBase();
        $byBase       = $responsibles->responsiblesByBase();

        $rows = collect($this->bases())->map(fn (string $region, string $base) => [
            'base'         => $base,
            'region'       => $region,
            'pending'      => $pending[$base] ?? 0,
            'programmers'  => $programmers[$base] ?? [],
            'responsibles' => $byBase[$base] ?? [],
        ])->values();

        return view('livewire.work-schedules.members', [
            'rows'  => $this->filtered($rows),
            'stats' => [
                'bases'          => $rows->count(),
                'noProgrammer'   => $rows->where('programmers', [])->count(),
                'noResponsible'  => $rows->where('responsibles', [])->count(),
                'uncoveredWorks' => $rows->where('programmers', [])->sum('pending') + ($pending[''] ?? 0),
            ],
            'byCompany'   => count($responsibles->responsiblesByCompany()),
            'withoutBase' => $pending[''] ?? 0,
            'hasCriteria' => trim($this->search) !== '' || $this->cobertura !== '',
        ]);
    }
}
