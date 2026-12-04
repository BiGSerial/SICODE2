<?php

namespace App\Http\Livewire\Partner\Show;

use App\Http\Livewire\Partner\Concerns\AuthorizesPartnerAccess;
use App\Models\{File, Partial};
use App\Services\Files\FileStorageService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class ShowPartialInfo extends Component
{
    use AuthorizesPartnerAccess;

    /** Abas do modal (padrão dos modais de informe). */
    public const TABS = ['overview' => 'Visão geral', 'company' => 'Arquivos da empresa', 'fiscal' => 'Arquivos da fiscalização'];

    /** Aba só para usuário interno (EDP): evidências do engenheiro na aprovação/rejeição (a parceira não vê). */
    public const INTERNAL_TABS = ['engineer' => 'Evidências do engenheiro'];

    public ?Partial $form = null;

    public string $tab = 'overview';

    protected $listeners = [
        'show_form',
    ];

    public function show_form(Partial $form)
    {
        $this->tab = 'overview';

        $query = Partial::query()->whereKey($form->id);

        if (!$this->userCanInspectInternalReports()) {
            $this->authorizePartnerAccess('partial_reports.show');
            $this->applyPartnerCompanyScope($query);
            $this->applyPartnerBranchScopeToNoteRelation($query);
        }

        $this->form = $query->firstOrFail()->load(['Orders', 'Company', 'User', 'Engineer', 'Supervisor', 'Payer', 'Files.Service']);

        // dd($this->form);

        if ($this->form) {

            $this->dispatchBrowserEvent('showModal', [
                'id' => 'modal_partial_info',
            ]);
        }
    }

    /** @return array<string, string> abas visíveis para quem está vendo */
    public function tabs(): array
    {
        return self::TABS + (\App\Models\Partial::canSeeEngineerEvidence(auth()->user()) ? self::INTERNAL_TABS : []);
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, $this->tabs())) {
            $this->tab = $tab;
        }
    }

    public function downloadFile(File $file)
    {
        if (!$this->userCanInspectInternalReports()) {
            $this->authorizePartnerAccess('partial_reports.show');
        }

        // Só os arquivos deste informe parcial (da empresa ou da fiscalização).
        abort_unless($this->form && $this->fileGroups()->flatten()->contains('id', $file->id), 403);

        return app(FileStorageService::class)->download($file);
    }

    /** Baixa evidência do engenheiro deste parcial (só EDP). */
    public function downloadEvidence(int $id)
    {
        abort_unless($this->form && \App\Models\Partial::canSeeEngineerEvidence(auth()->user()), 403);

        $evidence = $this->form->engineerEvidences()->whereKey($id)->firstOrFail();

        return app(\App\Services\Files\EvidenceFileService::class)->download($evidence);
    }

    /**
     * Arquivos do informe parcial separados por quem anexou: `company` = enviados pela empreiteira no informe (sem atividade);
     * `fiscal` = anexados pelo fiscal ao encerrar a fiscalização (ligados ao parcial ou, nos antigos, só à atividade de Fiscalização
     * vinculada a este parcial).
     *
     * @return \Illuminate\Support\Collection{company: \Illuminate\Support\Collection, fiscal: \Illuminate\Support\Collection}
     */
    public function fileGroups(): \Illuminate\Support\Collection
    {
        if (!$this->form) {
            return collect(['company' => collect(), 'fiscal' => collect(), 'engineer' => collect()]);
        }

        $linked = $this->form->Files;

        $fiscalActivities = $this->form->productions()
            ->whereHas('Service', fn ($q) => $q->where('folder', 'fiscalizacao'))
            ->with('morphFiles.Service')
            ->get();

        $fiscal = $linked->filter(fn (File $f) => $f->service_id !== null)
            ->merge($fiscalActivities->flatMap(fn ($production) => $production->morphFiles))
            ->unique('id')->sortBy('created_at')->values();

        return collect([
            'company' => $linked->filter(fn (File $f) => $f->service_id === null)->reject(fn (File $f) => $fiscal->contains('id', $f->id))->values(),
            'fiscal'  => $fiscal,
            // Evidência do engenheiro (evidence_files): só para a EDP; a parceira não recebe nem pode baixar.
            'engineer' => \App\Models\Partial::canSeeEngineerEvidence(auth()->user()) ? $this->form->engineerEvidences()->with('user:id,name')->get() : collect(),
        ]);
    }

    public function render()
    {
        $form = $this->form;

        [$status, $statusClass] = match (true) {
            !$form                                => ['', ''],
            (bool) $form->deny                    => ['REJEITADO', 'text-bg-danger'],
            $form->payment && $form->allow        => ['PAGO', 'text-bg-success'],
            $form->supervision && !$form->payment => ['EM MEDIÇÃO', 'text-bg-info'],
            $form->allow && !$form->supervision   => ['EM FISCALIZAÇÃO', 'text-bg-info'],
            default                               => ['EM AVALIAÇÃO', 'text-bg-warning'],
        };

        // Só as ordens associadas a esta Parcial (order_partial), não as demais ordens da nota (de outros informes).
        $orders = $form ? $form->Orders->pluck('ordem')->filter()->unique()->values() : collect();

        return view('livewire.partner.show.show-partial-info', [
            'status'      => $status,
            'statusClass' => $statusClass,
            'orders'      => $orders,
            'internal'    => $this->userCanInspectInternalReports(),
            'fileGroups'  => $this->fileGroups(),
            'tab'         => $this->tab,
            'tabs'        => $this->tabs(),
        ]);
    }

    private function userCanInspectInternalReports(): bool
    {
        $user = auth()->user();

        return ($user && !$user->onlyparner)
            || Gate::allows('management')
            || Gate::allows('admin')
            || Gate::allows('superadm');
    }
}
