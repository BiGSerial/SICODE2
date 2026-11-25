<?php

namespace App\Http\Livewire\Config\System;

use App\Models\Holiday;
use App\Services\Holidays\HolidayImportService;
use App\Support\SicodeRules;
use Illuminate\Support\Collection;
use Livewire\Component;
use RuntimeException;

/**
 * Administração → Configurações → Integrações → Calendário de feriados (antes em Engenharia → ADS → Calendário).
 *
 * Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10): mostra sempre o calendário LOCAL (tabela `holidays`), que é o que o sistema
 * usa (prazo da ADS, dias úteis do processo pós-obra, vencimentos). A sincronização com a Feriados API só atualiza esses dados e vem de
 * um modal (§11): "Carregar da API" mostra a prévia com o que muda e "Confirmar atualização" substitui o calendário da UF/ano.
 */
class HolidayCalendar extends Component
{
    public const STATES = ['ES', 'SP', 'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SE', 'TO'];

    public string $state = '';

    public int $year = 0;

    public bool $syncOpen = false;

    /** @var array<int, array<string, mixed>> Prévia da API (só enquanto o modal está aberto). */
    public array $previewRows = [];

    public ?string $errorMessage = null;

    protected function queryString(): array
    {
        return ['state' => ['as' => 'uf'], 'year' => ['as' => 'ano']];
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        // UF: a pedida na URL; senão a da região do servidor se ela tiver calendário; senão a UF que tem calendário gravado (o registro
        // local sempre aparece — a tela antiga abria fixa em ES e o calendário importado "sumia" no SP).
        if (!in_array(strtoupper($this->state), self::STATES, true)) {
            $region      = $this->regionState();
            $this->state = Holiday::query()->where('state', $region)->exists()
                ? $region
                : (string) (Holiday::query()->orderByDesc('year')->orderByDesc('imported_at')->value('state') ?: $region);
        }
        $this->state = strtoupper($this->state);

        // Abre no ano atual; se ele ainda não tem calendário local e a UF tem outro ano importado, abre no mais recente (o registro
        // local sempre aparece).
        if ($this->year < 2000 || $this->year > 2100) {
            $this->year = (int) now()->year;

            if (!$this->hasLocal($this->state, $this->year)) {
                $this->year = (int) (Holiday::query()->where('state', $this->state)->max('year') ?: $this->year);
            }
        }
    }

    public function updatedState(): void
    {
        $this->state = in_array(strtoupper($this->state), self::STATES, true) ? strtoupper($this->state) : 'ES';
    }

    public function updatedYear(): void
    {
        $this->year = max(2000, min(2100, (int) $this->year));
    }

    /** Atalho "Gravados no sistema": abre a UF/ano escolhida. */
    public function pick(string $state, int $year): void
    {
        $this->state = in_array(strtoupper($state), self::STATES, true) ? strtoupper($state) : $this->state;
        $this->year  = max(2000, min(2100, $year));
    }

    /** Aviso de calendário da região ausente: abre a sincronização já na UF da região e no ano atual. */
    public function syncRegion(): void
    {
        $this->pick($this->regionState(), (int) now()->year);
        $this->openSync();
    }

    public function shiftYear(int $delta): void
    {
        $this->year = max(2000, min(2100, $this->year + $delta));
    }

    // ───────────────────────────── Sincronização (modal) ─────────────────────────────

    public function openSync(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $this->previewRows  = [];
        $this->errorMessage = null;
        $this->syncOpen     = true;
    }

    public function closeSync(): void
    {
        $this->syncOpen     = false;
        $this->previewRows  = [];
        $this->errorMessage = null;
    }

    /** Passo 1: carrega da Feriados API a prévia da UF/ano (nada é gravado). */
    public function loadPreview(HolidayImportService $service): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $this->errorMessage = null;
        $this->previewRows  = [];

        try {
            $this->previewRows = $service->preview($this->state, $this->year);

            if ($this->previewRows === []) {
                $this->errorMessage = 'A Feriados API não retornou feriados para ' . $this->state . '/' . $this->year . '. Nada a atualizar.';
            }
        } catch (\Throwable $exception) {
            $this->errorMessage = $this->friendlyError($exception);
        }
    }

    /** Passo 2: confirma e substitui o calendário local da UF/ano pela prévia carregada. */
    public function confirmSync(HolidayImportService $service): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        if ($this->previewRows === []) {
            $this->errorMessage = 'Carregue os dados da API antes de confirmar.';

            return;
        }

        try {
            $count = $service->replaceCalendar($this->state, $this->year, $this->previewRows);
        } catch (\Throwable $exception) {
            $this->errorMessage = $this->friendlyError($exception);

            return;
        }

        $this->closeSync();
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Calendário atualizado',
            'html'     => "{$this->state}/{$this->year}: {$count} feriado(s). Os prazos de ADS da UF serão recalculados.",
            'timer'    => 3500,
        ]);
    }

    /**
     * O que a prévia muda no calendário local: cada linha da API com a situação (novo, alterado, igual) e os feriados locais que saem.
     *
     * @return array{rows: array<int, array<string, mixed>>, removed: Collection, counts: array<string, int>}
     */
    public function getDiffProperty(): array
    {
        $local = $this->localRows()->keyBy(fn (Holiday $h) => $h->date->toDateString());
        $api   = collect($this->previewRows)->keyBy(fn (array $r) => substr((string) $r['date'], 0, 10));

        $rows = $api->map(function (array $row, string $date) use ($local) {
            $current = $local->get($date);

            return $row + ['status' => match (true) {
                !$current                                                     => 'new',
                trim((string) $current->name) !== trim((string) $row['name']) => 'changed',
                default                                                       => 'same',
            }, 'local_name' => $current?->name];
        })->values()->all();

        $removed = $local->reject(fn (Holiday $h, string $date) => $api->has($date))->values();

        return [
            'rows'    => $rows,
            'removed' => $removed,
            'counts'  => [
                'new'     => collect($rows)->where('status', 'new')->count(),
                'changed' => collect($rows)->where('status', 'changed')->count(),
                'same'    => collect($rows)->where('status', 'same')->count(),
                'removed' => $removed->count(),
            ],
        ];
    }

    // ───────────────────────────── Dados ─────────────────────────────

    private function localRows(): Collection
    {
        return Holiday::query()
            ->where('state', $this->state)
            ->where('year', $this->year)
            ->orderBy('date')
            ->get();
    }

    /** UF da região deste servidor: é o calendário que os prazos daqui usam (ProcessClock, prazo da ADS). */
    private function regionState(): string
    {
        $state = strtoupper(SicodeRules::ruleset());

        return in_array($state, self::STATES, true) ? $state : 'ES';
    }

    /** UFs e anos com calendário gravado (atalhos da tela). */
    private function localCalendars(): Collection
    {
        return Holiday::query()->selectRaw('state, year, COUNT(*) as total')->groupBy('state', 'year')
            ->orderBy('state')->orderByDesc('year')->get();
    }

    private function hasLocal(string $state, int $year): bool
    {
        return Holiday::query()->where('state', $state)->where('year', $year)->exists();
    }

    private function friendlyError(\Throwable $exception): string
    {
        return match ((int) $exception->getCode()) {
            401     => 'Chave ausente ou inválida na Feriados API.',
            404     => 'Endpoint ou recurso não encontrado na Feriados API.',
            422     => 'Parâmetros inválidos para consulta de feriados.',
            429     => 'Limite de requisições da Feriados API excedido. Tente de novo mais tarde.',
            default => $exception instanceof RuntimeException ? $exception->getMessage() : 'Não foi possível consultar a Feriados API: ' . $exception->getMessage(),
        };
    }

    public function render()
    {
        $rows = $this->localRows();

        return view('livewire.config.system.holiday-calendar', [
            'rows'          => $rows,
            'calendars'     => $this->localCalendars(),
            'region'        => $this->regionState(),
            'regionMissing' => !$this->hasLocal($this->regionState(), (int) now()->year),
            'importedAt'    => $rows->max('imported_at'),
            'counts'        => [
                'total'   => $rows->count(),
                'weekday' => $rows->filter(fn (Holiday $h) => !$h->date->isWeekend())->count(),
                'banking' => $rows->where('is_banking_holiday', true)->count(),
            ],
            'diff' => $this->syncOpen && $this->previewRows !== [] ? $this->diff : null,
        ]);
    }
}
