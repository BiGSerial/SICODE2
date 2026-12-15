<?php

namespace App\Http\Livewire\Responsible;

use App\Enum\AdsRequestStatus;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Ads\ExportResponsibleAdsRequestsJob;
use App\Models\{AdsRequest, Note, SystemSetting};
use App\Models\SicodeSql\AdsRequest as SqlAdsRequest;
use App\Services\Ads\ResponsibleAdsRequestsQuery;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Gate};
use Livewire\{Component, WithPagination};

/**
 * Solicitações de ADS internas (lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Mesmo componente nas rotas
 * responsible.ads.requests e engineers.ads.requests (alias `responsible.ads-requests`), com as mesmas ações nos dois perfis.
 * Também montada nas atividades: services.ads.requests e dispatch.ads.requests (Fiscalização), com activityService/activityAccess.
 * Pedido: notas -> pré-análise -> processar (espelho no SQL Server). Listas e Excel do histórico: App\Services\Ads\ResponsibleAdsRequestsQuery.
 */
class AdsRequests extends Component
{
    use WithListFilters;
    use WithPagination;

    private const ADS_LINK_REUSE_START_DATE        = '2026-08-01 00:00:00';
    private const ADS_LINK_REUSE_DAYS              = 7;
    private const AUTO_REUSE_DESCRIPTION           = 'Solicitação automática concluída com reaproveitamento de ADS já disponível.';
    private const AUTO_REUSE_AVAILABLE_DESCRIPTION = 'ADS já disponível. Solicitação finalizada automaticamente com link já existente.';

    public const PER_PAGE = [25, 50, 100];

    protected $paginationTheme = 'bootstrap';

    protected $listeners = ['confirm_ads_requests_process' => 'confirmProcessRequests'];

    public $notesInput = '';

    public $previewItems = [];

    public $selectedPreviewItems = [];

    public $companyId;

    /** active | history: só a aba aberta é consultada. */
    public string $tab = 'active';

    public $activeSearch = '';

    public $perPage = 25;

    public $historyStart;

    public $historyEnd;

    public $historySearch = '';

    public bool $sqlSyncEnabled = true;

    public bool $isProcessingRequests = false;

    protected $queryString = [
        'tab'           => ['except' => 'active', 'as' => 'aba'],
        'activeSearch'  => ['except' => '', 'as' => 'q'],
        'historySearch' => ['except' => '', 'as' => 'qh'],
        'filters'       => ['except' => [], 'as' => 'f'],
    ];

    /**
     * Atividade de onde a tela foi aberta (uuid do serviço) e o tipo de acesso: `service` (/services/{s}/ads_requests)
     * ou `dispatch` (/dispatch/{s}/ads_requests). Vazio nas rotas de Responsável e Engenharia.
     */
    public ?string $activityService = null;

    public string $activityAccess = 'service';

    public function mount(?string $activityService = null, string $activityAccess = 'service')
    {
        $this->activityService = $activityService;
        $this->activityAccess  = $activityAccess === 'dispatch' ? 'dispatch' : 'service';

        $this->authorizeScreen();

        $this->historyStart   = now()->subDays(30)->toDateString();
        $this->historyEnd     = now()->toDateString();
        $this->sqlSyncEnabled = !SystemSetting::getBool('ads_auto_test_mode', false);
        $this->tab            = $this->tab === 'history' ? 'history' : 'active';
        $this->filters        = $this->normalizeFilters($this->filters);
    }

    public function hydrate(): void
    {
        $this->authorizeScreen();
    }

    /**
     * Responsável, Engenharia ou quem tem a atividade de onde a tela foi aberta (Fiscalização em Serviços ou em Despacho):
     * a mesma regra do middleware da rota (check.service.dispatch), conferida de novo pelo vínculo do próprio usuário,
     * então trocar `activityService` no navegador não abre acesso a uma atividade que ele não tem.
     */
    protected function authorizeScreen(): void
    {
        abort_unless(Gate::allows('responsible') || Gate::allows('engineer') || $this->allowedByActivity(), 403);
    }

    private function allowedByActivity(): bool
    {
        $user = auth()->user();

        if (!$user || !$this->activityService) {
            return false;
        }

        if ($user->superadm) {
            return true;
        }

        $link = $user->ToServices->firstWhere('service_id', $this->activityService);

        return (bool) ($this->activityAccess === 'dispatch' ? $link?->dispatch : $link?->service);
    }

    /** Filtro Empresa do histórico: as empresas que o usuário usa para pedir (superadm/gerente: todas). */
    protected function listFilterDefinitions(): array
    {
        return ['company' => ['label' => 'Empresa']];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->companyOptions
                ->map(fn ($company) => ['v' => (string) $company->id, 'l' => (string) $company->name])->values()->all(),
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . auth()->id();
    }

    protected function afterListFiltersChanged(): void
    {
        $this->resetPage('historyPage');
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) $this->filters]);
    }

    public function updatedTab(): void
    {
        $this->tab = $this->tab === 'history' ? 'history' : 'active';
        $this->resetPage('activePage');
        $this->resetPage('historyPage');
    }

    public function updatedHistoryStart()
    {
        $this->resetPage('historyPage');
    }

    public function updatedHistoryEnd()
    {
        $this->resetPage('historyPage');
    }

    public function updatedPerPage()
    {
        $this->perPage = in_array((int) $this->perPage, self::PER_PAGE, true) ? (int) $this->perPage : 25;
        $this->resetPage('activePage');
        $this->resetPage('historyPage');
    }

    public function updatedHistorySearch()
    {
        $this->resetPage('historyPage');
    }

    public function updatedActiveSearch()
    {
        $this->resetPage('activePage');
    }

    /** A empresa escolhida para o pedido precisa estar entre as do usuário (o valor vem do navegador). */
    public function updatedCompanyId(): void
    {
        if (!$this->validCompanyId()) {
            $this->companyId = null;
        }
    }

    protected function validCompanyId(): ?string
    {
        $id = (string) $this->companyId;

        return $id !== '' && $this->companyOptions->contains(fn ($company) => (string) $company->id === $id) ? $id : null;
    }

    public function analyzeNotes()
    {
        $noteNumbers = $this->parseNotesInput();

        if (!$noteNumbers) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Informe ao menos uma nota.',
                'timer'    => 3000,
            ]);

            return;
        }

        if (!$this->validCompanyId()) {
            $this->companyId = null;
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Selecione uma empresa antes de analisar.',
                'timer'    => 3000,
            ]);

            return;
        }

        $items = [];

        foreach ($noteNumbers as $noteNumber) {
            $note = Note::query()
                ->where('note', $noteNumber)
                ->first();

            if (!$note) {
                $items[$noteNumber] = [
                    'note_number'         => $noteNumber,
                    'note_id'             => null,
                    'status_label'        => 'Nao existe no SICODE',
                    'status_tone'         => 'red',
                    'message'             => 'Nao existe registro para esta nota no SICODE.',
                    'can_process'         => false,
                    'previous_request_id' => null,
                    'previous_status'     => null,
                    'last_url'            => null,
                    'last_url_age'        => null,
                ];

                continue;
            }

            $hasOrders = $note->Orders()->exists();

            if (!$hasOrders) {
                $items[$noteNumber] = [
                    'note_number'         => $noteNumber,
                    'note_id'             => $note->id,
                    'status_label'        => 'Sem ordem',
                    'status_tone'         => 'red',
                    'message'             => 'Nao consta ORDERS para a nota selecionada.',
                    'can_process'         => false,
                    'previous_request_id' => null,
                    'previous_status'     => null,
                    'last_url'            => null,
                    'last_url_age'        => null,
                ];

                continue;
            }

            $hasLibOrder = $note->Orders()
                ->where('statusSist', 'like', 'LIB%')
                ->exists();

            if (!$hasLibOrder) {
                $items[$noteNumber] = [
                    'note_number'         => $noteNumber,
                    'note_id'             => $note->id,
                    'status_label'        => 'Sem ordem LIB',
                    'status_tone'         => 'amber',
                    'message'             => 'Não há ORDEM liberada para processar.',
                    'can_process'         => false,
                    'previous_request_id' => null,
                    'previous_status'     => null,
                    'last_url'            => null,
                    'last_url_age'        => null,
                ];

                continue;
            }

            $previousRequest      = $this->getActiveRequestFor($note->id);
            $latestRequestWithUrl = $this->getLatestRequestWithUrlFor($note->id);

            if ($previousRequest) {
                $items[$noteNumber] = [
                    'note_number'         => $noteNumber,
                    'note_id'             => $note->id,
                    'status_label'        => 'Reagendar',
                    'status_tone'         => 'amber',
                    'message'             => 'Solicitacao em andamento sera cancelada e reagendada.',
                    'can_process'         => true,
                    'previous_request_id' => $previousRequest->id,
                    'previous_status'     => $previousRequest->status?->label(),
                    'will_cancel'         => true,
                    'last_url'            => $latestRequestWithUrl?->url,
                    'last_url_age'        => $this->formatElapsed($latestRequestWithUrl?->updated_at ?? $latestRequestWithUrl?->completed_at ?? $latestRequestWithUrl?->created_at),
                ];

                continue;
            }

            $items[$noteNumber] = [
                'note_number'         => $noteNumber,
                'note_id'             => $note->id,
                'status_label'        => 'Apto',
                'status_tone'         => 'green',
                'message'             => 'Pronto para solicitar.',
                'can_process'         => true,
                'previous_request_id' => null,
                'previous_status'     => null,
                'will_cancel'         => false,
                'last_url'            => $latestRequestWithUrl?->url,
                'last_url_age'        => $this->formatElapsed($latestRequestWithUrl?->updated_at ?? $latestRequestWithUrl?->completed_at ?? $latestRequestWithUrl?->created_at),
            ];
        }

        $this->previewItems         = $items;
        $this->selectedPreviewItems = [];
    }

    public function removePreview(string $noteNumber)
    {
        if (isset($this->previewItems[$noteNumber])) {
            unset($this->previewItems[$noteNumber]);
        }

        $this->selectedPreviewItems = array_values(array_filter(
            $this->selectedPreviewItems,
            fn ($selected) => (string) $selected !== (string) $noteNumber
        ));
    }

    public function removeSelectedPreview()
    {
        if (!$this->selectedPreviewItems) {
            return;
        }

        foreach ($this->selectedPreviewItems as $noteNumber) {
            if (isset($this->previewItems[$noteNumber])) {
                unset($this->previewItems[$noteNumber]);
            }
        }

        $this->selectedPreviewItems = [];
    }

    public function removeAllPreview()
    {
        $this->previewItems         = [];
        $this->selectedPreviewItems = [];
    }

    public function processRequests()
    {
        if ($this->isProcessingRequests) {
            return;
        }

        $cancelNotes = $this->getCancelablePreviewNotes();

        if ($cancelNotes) {
            $this->dispatchBrowserEvent('alertar', [
                'title'         => 'Confirmar reagendamento',
                'msg'           => $this->buildCancelNotesMessage($cancelNotes),
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, cancelar e reenviar',
                'btnCanceltxt'  => 'Nao, cancelar',
                'action'        => 'confirm_ads_requests_process',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Nenhuma solicitacao foi alterada.',
            ]);

            return;
        }

        $this->isProcessingRequests = true;

        try {
            $this->processRequestsInternal();
        } finally {
            $this->isProcessingRequests = false;
        }
    }

    public function confirmProcessRequests()
    {
        if ($this->isProcessingRequests) {
            return;
        }

        $this->isProcessingRequests = true;

        try {
            $this->processRequestsInternal(true);
        } finally {
            $this->isProcessingRequests = false;
        }
    }

    protected function processRequestsInternal(bool $force = false): void
    {
        if (!$this->previewItems) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nenhuma nota valida para processar.',
                'timer'    => 3000,
            ]);

            return;
        }

        $processableCount = collect($this->previewItems)
            ->where('can_process', true)
            ->count();

        if ($processableCount === 0) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nao foi possivel concluir a solicitacao',
                'html'     => $this->buildBlockedPreviewHtml(),
            ]);

            return;
        }

        if (!$force && $this->getCancelablePreviewNotes()) {
            return;
        }

        if (!($companyId = $this->validCompanyId())) {
            $this->companyId = null;
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Selecione uma empresa antes de processar.',
                'timer'    => 3000,
            ]);

            return;
        }

        $batchId           = (string) Str::uuid();
        $created           = 0;
        $skippedDuplicates = 0;
        $mirrorFailures    = [];
        $toMirror          = [];

        DB::transaction(function () use ($companyId, $batchId, &$created, &$skippedDuplicates, &$toMirror) {
            foreach ($this->previewItems as $item) {
                if (!$item['can_process']) {
                    continue;
                }

                $activeRequests = AdsRequest::query()
                    ->where('note_id', $item['note_id'])
                    ->whereIn('status', $this->activeStatuses())
                    ->lockForUpdate()
                    ->orderByDesc('created_at')
                    ->get();

                $previousRequest  = $activeRequests->first();
                $shouldReschedule = !empty($item['will_cancel']);

                if ($previousRequest && !$shouldReschedule) {
                    $skippedDuplicates++;

                    continue;
                }

                $version = (int) AdsRequest::query()
                    ->where('note_id', $item['note_id'])
                    ->max('version');

                if ($previousRequest) {
                    foreach ($activeRequests as $activeRequest) {
                        $activeRequest->update([
                            'status'           => AdsRequestStatus::CANCELED,
                            'canceled_at'      => now(),
                            'superseded_by_id' => null,
                        ]);

                        if ($this->sqlSyncEnabled) {
                            $this->syncCanceledToSqlServer($activeRequest);
                        }
                    }
                }

                $request = AdsRequest::query()->create([
                    'requested_by' => auth()->id(),
                    'company_id'   => $companyId,
                    'note_id'      => $item['note_id'],
                    'batch_id'     => $batchId,
                    'partner'      => false,
                    'completed'    => false,
                    'status'       => AdsRequestStatus::QUEUED,
                    'version'      => $version + 1,
                ]);

                if ($previousRequest) {
                    $previousRequest->update([
                        'superseded_by_id' => $request->id,
                    ]);
                }

                $toMirror[] = [
                    'request'     => $request,
                    'note_number' => $item['note_number'],
                ];

                $created++;
            }
        });

        if ($this->sqlSyncEnabled) {
            foreach ($toMirror as $payload) {
                if (!$this->mirrorToSqlServer($payload['request'], $payload['note_number'])) {
                    $mirrorFailures[] = $payload['note_number'];
                }
            }
        }

        $this->previewItems         = [];
        $this->selectedPreviewItems = [];

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $created . ' solicitacao(oes) criada(s).' . ($skippedDuplicates ? " {$skippedDuplicates} duplicada(s) ignorada(s)." : ''),
            'timer'    => 3500,
        ]);

        if ($mirrorFailures) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Falha ao enviar algumas notas ao SQL Server.',
                'timer'    => 4000,
            ]);
        }
    }

    protected function mirrorToSqlServer(AdsRequest $request, string $noteNumber): bool
    {
        try {
            $user    = $request->requestedBy()->first();
            $company = $request->company()->first();
            $status  = $request->status instanceof AdsRequestStatus
                ? $request->status->value
                : AdsRequestStatus::QUEUED->value;
            $payload = [
                'batch_id'     => $request->batch_id,
                'note'         => $noteNumber,
                'company'      => $company?->name,
                'status'       => $status,
                'attempts'     => $request->attempts ?? 0,
                'partner'      => $request->partner ? 1 : 0,
                'register'     => $user?->Registration,
                'user'         => $user?->name,
                'email'        => $user?->email,
                'description'  => $request->description,
                'completed_at' => $request->completed_at,
                'created_at'   => $request->created_at,
                'updated_at'   => $request->updated_at,
            ];
            $sqlTable = DB::connection('sqlsrv2')->table('dbo.ads_requests');

            if ($sqlTable->where('sicode_id', $request->id)->exists()) {
                $sqlTable->where('sicode_id', $request->id)->update($payload);
            } else {
                $sqlTable->insert(array_merge(['sicode_id' => $request->id], $payload));
            }

            return $this->syncRequestFromSqlServer($request);
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }

    protected function syncCanceledToSqlServer(AdsRequest $request): bool
    {
        try {
            $affected = DB::connection('sqlsrv2')
                ->table('dbo.ads_requests')
                ->where('sicode_id', $request->id)
                ->update([
                    'status'       => AdsRequestStatus::CANCELED->value,
                    'updated_at'   => now(),
                    'completed_at' => $request->canceled_at ?? now(),
                ]);

            if ((int) $affected === 0) {
                $noteNumber = $request->note?->note ?? (string) $request->note_id;

                return $this->mirrorToSqlServer($request, $noteNumber);
            }

            return $this->syncRequestFromSqlServer($request);
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }

    protected function getActiveRequestFor(int $noteId): ?AdsRequest
    {
        return AdsRequest::query()
            ->where('note_id', $noteId)
            ->whereIn('status', $this->activeStatuses())
            ->latest('created_at')
            ->first();
    }

    protected function activeStatuses(): array
    {
        return collect(AdsRequestStatus::cases())
            ->map(fn (AdsRequestStatus $status) => $status->value)
            ->reject(fn (string $status) => in_array($status, [
                AdsRequestStatus::DONE->value,
                AdsRequestStatus::CANCELED->value,
                AdsRequestStatus::FAILED->value,
            ], true))
            ->values()
            ->all();
    }

    protected function getLatestRequestWithUrlFor(int $noteId): ?AdsRequest
    {
        if (!$this->canReuseAdsLink()) {
            return null;
        }

        return AdsRequest::query()
            ->where('note_id', $noteId)
            ->whereNotNull('url')
            ->whereRaw("NULLIF(LTRIM(RTRIM(url)), '') IS NOT NULL")
            ->where('created_at', '>', now()->subDays(self::ADS_LINK_REUSE_DAYS))
            ->where(function ($query) {
                $query->whereNull('description')
                    ->orWhere(function ($descriptionQuery) {
                        $descriptionQuery
                            ->where('description', 'not like', self::AUTO_REUSE_DESCRIPTION . '%')
                            ->where('description', 'not like', self::AUTO_REUSE_AVAILABLE_DESCRIPTION . '%');
                    });
            })
            ->latest('created_at')
            ->first();
    }

    protected function canReuseAdsLink(): bool
    {
        return now()->greaterThanOrEqualTo(Carbon::parse(self::ADS_LINK_REUSE_START_DATE));
    }

    protected function formatElapsed($value): ?string
    {
        if (!$value) {
            return null;
        }

        $date = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $date->diffForHumans(now(), [
            'parts'  => 2,
            'short'  => true,
            'syntax' => Carbon::DIFF_RELATIVE_TO_NOW,
        ]);
    }

    protected function getCancelablePreviewNotes(): array
    {
        return collect($this->previewItems)
            ->filter(fn ($item) => !empty($item['can_process']) && !empty($item['will_cancel']))
            ->pluck('note_number')
            ->values()
            ->all();
    }

    protected function buildCancelNotesMessage(array $notes): string
    {
        $list  = array_slice($notes, 0, 8);
        $extra = count($notes) > 8 ? ' e mais ' . (count($notes) - 8) . '...' : '';

        return 'Existem solicitacoes em andamento que serao canceladas e reagendadas para as notas: <strong>' .
            implode(', ', $list) . $extra . '</strong>. Deseja continuar?';
    }

    protected function buildBlockedPreviewHtml(): string
    {
        $blocked = collect($this->previewItems)
            ->filter(fn ($item) => empty($item['can_process']))
            ->values();

        if ($blocked->isEmpty()) {
            return '<p class="mb-0">Nenhuma nota apta para processamento.</p>';
        }

        $items = $blocked
            ->take(12)
            ->map(function ($item) {
                $note    = e((string) ($item['note_number'] ?? '-'));
                $message = e((string) ($item['message'] ?? 'Sem detalhe.'));

                return "<li><strong>{$note}:</strong> {$message}</li>";
            })
            ->implode('');

        $extra = $blocked->count() > 12
            ? '<p class="mt-2 mb-0 text-muted">E mais ' . ($blocked->count() - 12) . ' nota(s) bloqueada(s).</p>'
            : '';

        return "<div class='text-start'><p class='mb-2'>Nenhuma nota da lista está apta. Motivos:</p><ul class='mb-0'>{$items}</ul>{$extra}</div>";
    }

    protected function parseNotesInput(): array
    {
        $raw = preg_split('/[\s,;]+/', trim((string) $this->notesInput));

        return collect($raw)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function clearHistoryFilters()
    {
        $this->historyStart  = null;
        $this->historyEnd    = null;
        $this->historySearch = '';
        $this->filters       = [];
        $this->resetPage('historyPage');
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) []]);
    }

    public function exportHistory()
    {
        // Só dispara o Job e avisa: a lista não muda, não precisa redesenhar.
        $this->skipRender();

        ExportResponsibleAdsRequestsJob::dispatch($this->historyFilters(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação solicitada. Aguarde a notificação.',
            'timer'    => 3000,
        ]);
    }

    /** Filtros do histórico (tela e Excel leem os mesmos). */
    protected function historyFilters(): array
    {
        return [
            'search'    => (string) $this->historySearch,
            'start'     => $this->historyStart,
            'end'       => $this->historyEnd,
            'companies' => $this->filterValues('company'),
        ];
    }

    public function getCompanyOptionsProperty()
    {
        return app(ResponsibleAdsRequestsQuery::class)->companyOptions(auth()->user());
    }

    public function getActiveRequestsProperty()
    {
        return app(ResponsibleAdsRequestsQuery::class)
            ->active((string) $this->activeSearch)
            ->paginate($this->perPage, ['*'], 'activePage');
    }

    public function syncAllRequests()
    {
        if (!$this->sqlSyncEnabled) {
            $this->notifyTestMode();

            return;
        }

        $requests = $this->activeRequests;

        if ($requests->isEmpty()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'info',
                'title'    => 'Nenhuma solicitacao em andamento.',
                'timer'    => 3000,
            ]);

            return;
        }

        $sqlRows = $this->loadSqlStatusBySicodeIds($requests->pluck('id'));

        $updated = 0;
        $resent  = 0;
        $failed  = 0;

        foreach ($requests as $request) {
            $sqlRow = $sqlRows->get($request->id);

            if (!$sqlRow) {
                $noteNumber = $request->note?->note ?? (string) $request->note_id;

                if ($this->mirrorToSqlServer($request, $noteNumber)) {
                    $resent++;
                } else {
                    $failed++;
                }

                continue;
            }

            if (
                $request->status === AdsRequestStatus::CANCELED
                && $this->normalizeSqlStatus((string) $sqlRow->status) !== AdsRequestStatus::CANCELED->value
            ) {
                if ($this->syncCanceledToSqlServer($request)) {
                    $updated++;
                } else {
                    $failed++;
                }

                continue;
            }

            if ($this->applySqlRowToLocalRequest($request, $sqlRow)) {
                $updated++;
            }
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $failed > 0 ? 'warning' : 'success',
            'title'    => 'Sincronizacao concluida.',
            'text'     => "Atualizadas: {$updated} | Reenviadas: {$resent} | Falhas: {$failed}",
            'timer'    => 4000,
        ]);
    }

    public function getHistoryRequestsProperty()
    {
        return app(ResponsibleAdsRequestsQuery::class)
            ->history($this->historyFilters())
            ->paginate($this->perPage, ['*'], 'historyPage');
    }

    public function render()
    {
        $isActive            = $this->tab !== 'history';
        $activeRequests      = $isActive ? $this->activeRequests : null;
        $sqlStatusBySicodeId = $isActive && $this->sqlSyncEnabled
            ? $this->loadSqlStatusBySicodeIds($activeRequests->pluck('id'))
            : collect();

        return view('livewire.responsible.ads-requests', [
            'activeRequests'      => $activeRequests,
            'sqlStatusBySicodeId' => $sqlStatusBySicodeId,
            'historyRequests'     => $isActive ? null : $this->historyRequests,
            'companyOptions'      => $this->companyOptions,
            'sqlSyncEnabled'      => $this->sqlSyncEnabled,
            'counts'              => app(ResponsibleAdsRequestsQuery::class)->tabCounts(),
            'statusTones'         => ResponsibleAdsRequestsQuery::TONES,
        ]);
    }

    protected function notifyTestMode(): void
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'info',
            'title'    => 'Modo teste sem envio para SQL Server está habilitado.',
            'timer'    => 3200,
        ]);
    }

    protected function loadSqlStatusBySicodeIds($ids)
    {
        $ids = collect($ids)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $rows = collect();

        foreach ($ids->chunk(1800) as $chunk) {
            $rows = $rows->merge(
                SqlAdsRequest::query()
                    ->whereIn('sicode_id', $chunk->all())
                    ->get(['id', 'sicode_id', 'status', 'attempts', 'description', 'url', 'completed_at', 'updated_at'])
            );
        }

        return $rows->keyBy('sicode_id');
    }

    protected function syncRequestFromSqlServer(AdsRequest $request): bool
    {
        $sqlRow = SqlAdsRequest::query()
            ->where('sicode_id', $request->id)
            ->latest('updated_at')
            ->first();

        if (!$sqlRow && $request->sqlserver_id) {
            $sqlRow = SqlAdsRequest::query()->find($request->sqlserver_id);
        }

        if (!$sqlRow) {
            return false;
        }

        $this->applySqlRowToLocalRequest($request, $sqlRow);

        return true;
    }

    protected function applySqlRowToLocalRequest(AdsRequest $request, $sqlRow): bool
    {
        $sqlStatus = $this->normalizeSqlStatus($sqlRow->status)
            ?? ($request->status instanceof AdsRequestStatus ? $request->status->value : AdsRequestStatus::QUEUED->value);

        $request->fill([
            'status'       => $sqlStatus,
            'attempts'     => (int) ($sqlRow->attempts ?? 0),
            'description'  => $sqlRow->description,
            'url'          => $sqlRow->url,
            'completed_at' => $sqlRow->completed_at,
            'sqlserver_id' => $sqlRow->id,
            'completed'    => $sqlStatus === AdsRequestStatus::DONE->value,
            'updated_at'   => $sqlRow->updated_at,
        ]);

        if (!$request->isDirty()) {
            return false;
        }

        $request->timestamps = false;
        $request->save();

        return true;
    }

    protected function normalizeSqlStatus(?string $status): ?string
    {
        $normalized = mb_strtoupper(trim((string) $status));

        if ($normalized === '') {
            return null;
        }

        return AdsRequestStatus::tryFrom($normalized)?->value;
    }

}
