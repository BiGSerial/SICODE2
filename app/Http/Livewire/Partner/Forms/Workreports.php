<?php

namespace App\Http\Livewire\Partner\Forms;

use App\Models\{Company, Note, Order, WorkReport};
use App\Services\Partner\{BlockEvaluator, PepBudgetWatchService, WorkReportBudgetGuard};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Services\WorkReports\{FinalWorkReportCreationGuard, WorkReportAcceptanceSignature, WorkReportFinalScopeResolver};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Workreports extends Component
{
    use \App\Http\Livewire\Partner\Concerns\AuthorizesPartnerAccess;

    public bool $requireFilesForSubmit = true;

    public bool $canSelectCompany = false;

    public bool $selectCompanyFromUserRelations = false;

    public $companies = [];

    public ?Note $note = null;

    public ?WorkReport $workReport = null;

    public $preNote;

    public $notes;

    public $search;

    public $s_order;

    public bool $hasFiles = false;

    public bool $hasAsbuilt = false;

    public bool $hasPendingAsbuilt = false;

    public bool $hasEvidenceFile = false;

    public bool $showAsbuiltMissingFeedback = false;

    public $hasPartial;

    public $acceptance_meta_json;

    public $equipment;

    public $meeters;

    public $model_equipment = [
        'type'      => null,
        'patrimony' => null,
        'fases'     => null,
        'pole'      => null,
        'installed' => false,
    ];

    public $model_meeter = [
        'number' => null,
        'borne'  => null,
        'fases'  => null,
    ];

    public $form = [
        'note_id'              => null,
        'company_id'           => null,
        'user_id'              => null,
        'date'                 => null,
        'equipment'            => null,
        'connection'           => null,
        'changes'              => null,
        'observation'          => null,
        'damage'               => null,
        'description'          => '',
        'team'                 => null,
        'responsible'          => null,
        'acceptance_accepted'  => false,
        'acceptance_name'      => null,
        'asbuilt_confirmation' => false,
    ];

    public $temp_orders = [];

    public string $selectedFinalScopeMode = '';

    public int $pendingCreatedReportsCount = 0;

    public string $pendingCreatedReportsScopes = '';

    public $temp_equipment = [];

    public $temp_meeters = [];

    protected $listeners = [
        'confirm_informe',
        'send_informe',
        'hasFile',
        'hasAsbuilt',
        'hasPendingAsbuilt',
        'hasEvidenceFile',
        'savedFiles',
    ];

    protected function rules()
    {
        $rules = [
            'form.company_id'           => 'nullable',
            'form.date'                 => 'required|date|before_or_equal:today',
            'form.observation'          => 'nullable|string|max:5000',
            'form.responsible'          => 'required|string|max:255',
            'form.informer'             => 'required|string|max:255',
            'form.acceptance_accepted'  => 'accepted',
            'form.acceptance_name'      => 'required|string|max:255',
            'form.asbuilt_confirmation' => 'nullable|boolean',
        ];

        foreach (['equipment', 'changes', 'damage', 'connection'] as $field) {
            if (SicodeRules::workReportFieldEnabled($field)) {
                $rules["form.{$field}"] = 'required|boolean';
            }
        }

        $rules['form.team'] = SicodeRules::workReportFieldEnabled('team')
            ? 'required|string|max:255'
            : 'nullable|string|max:255';

        $rules['form.description'] = SicodeRules::workReportFieldEnabled('damage')
            ? 'required_if:form.damage,1|nullable|string|min:10|max:5000'
            : 'nullable|string|max:5000';

        $rules['form.dd'] = match (SicodeRules::workReportDdMode()) {
            'required' => 'required|string|max:255',
            default    => 'nullable|string|max:255',
        };

        return $rules;
    }

    public function mount()
    {
        $this->requireFilesForSubmit = SicodeRules::workReportRequiresFiles();

        foreach (['equipment', 'changes', 'damage', 'connection'] as $field) {
            if (!SicodeRules::workReportFieldEnabled($field)) {
                $this->form[$field] = false;
            }
        }

        if (!SicodeRules::workReportFieldEnabled('meeters')) {
            $this->meeters = false;
        }

        if (!SicodeRules::workReportFieldEnabled('team')) {
            $this->form['team'] = null;
        }

        $user                   = auth()->user();
        $this->form['informer'] = $user ? mb_convert_case(mb_strtolower($user->name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : null;

        $this->configureCompanySelection();
    }

    public function messages()
    {
        return [
            'form.date.required'                 => 'O campo [data de conclusão] é obrigatório.',
            'form.date.date'                     => 'O campo [data de conclusão] deve ser uma data válida.',
            'form.date.before_or_equal'          => 'O campo data de conclusão deve ser uma data anterior ou igual a hoje.',
            'form.equipment.required'            => 'O campo [Equipamento Instalados] é obrigatório.',
            'form.equipment.boolean'             => 'O campo [Equipamento Instalados] deve ser verdadeiro ou falso.',
            'form.changes.required'              => 'O campo [Houveram Mudanças] é obrigatório.',
            'form.changes.boolean'               => 'O campo [Houveram Mudanças] deve ser verdadeiro ou falso.',
            'form.observation.string'            => 'O campo [Observações] deve ser uma string.',
            'form.damage.required'               => 'O campo [Houve Dano] é obrigatório.',
            'form.damage.boolean'                => 'O campo [Houve Dano] deve ser verdadeiro ou falso.',
            'form.description.required_if'       => 'A descrição do DANO é obrigatório quado for informado a existência de DANO.',
            'form.description.string'            => 'O campo [Descrição] deve ser uma string.',
            'form.connection.required'           => 'O campo [Houve Ligação] é obrigatório.',
            'form.connection.boolean'            => 'O campo [Houve Ligação] deve ser verdadeiro ou falso.',
            'form.meeters.required'              => 'O campo [Medidores Istalados] é obrigatório.',
            'form.meeters.boolean'               => 'O campo [Medidores Istalados] deve ser verdadeiro ou falso.',
            'form.dd.required'                   => 'O campo [Numero da DD] é obrigatório.',
            'form.dd.string'                     => 'O campo [Numero da DD] deve ser uma string.',
            'form.team.required'                 => 'O campo [Nome da Equipe] é obrigatório.',
            'form.team.string'                   => 'O campo [Nome da Equipe] deve ser uma string.',
            'form.responsible.required'          => 'O campo [Encarregado Responsável] é obrigatório.',
            'form.responsible.string'            => 'O campo [Encarregado Responsável] deve ser uma string.',
            'form.informer.required'             => 'O campo [Informante Responsável] é obrigatório.',
            'form.informer.string'               => 'O campo [Informante Responsável] deve ser uma string.',
            'form.acceptance_accepted.accepted'  => 'Você precisa aceitar o termo de responsabilidade do informe.',
            'form.acceptance_name.required'      => 'Informe o nome completo para o aceite do termo.',
            'form.acceptance_name.string'        => 'O campo [Nome do Aceite] deve ser uma string.',
            'form.asbuilt_confirmation.accepted' => 'Confirme que o ASBUILT anexado corresponde à informação declarada sobre alteração de projeto.',
        ];
    }

    /**
     * Recebe evento oriundo de um componente Livewire informando que existe arquivo carregado.
     * @param [bool] $hasFile
     */
    public function hasFile(bool $hasFile)
    {
        $this->hasFiles = $hasFile;
    }

    public function hasAsbuilt(bool $hasAsbuilt)
    {
        $this->hasAsbuilt = $hasAsbuilt;

        if ($hasAsbuilt) {
            $this->showAsbuiltMissingFeedback = false;
        }
    }

    public function hasPendingAsbuilt(bool $hasPendingAsbuilt)
    {
        $this->hasPendingAsbuilt = $hasPendingAsbuilt;
    }

    public function hasEvidenceFile(bool $hasEvidenceFile)
    {
        $this->hasEvidenceFile = $hasEvidenceFile;
    }

    public function savedFiles()
    {
        // Revebe chamado pelo Component de Arquivos;
        $this->emitTo('files.manager.create-gen-files', 'cleanFiles');
        $multipleReports = $this->pendingCreatedReportsCount > 1;
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $multipleReports ? 'Informes criados por escopo' : 'Informe entregue com sucesso',
            'html'     => $multipleReports
                ? "Foram criados {$this->pendingCreatedReportsCount} informes independentes: {$this->pendingCreatedReportsScopes}."
                : null,
        ]);
        $this->note = null;
        $this->cleanAll();
        $this->initForm();

    }

    public function search()
    {
        if (trim($this->search)) {

            // NOTE: Implementar restriçao para evitar enviar Informe de Obra Final sem STATUS contrataçao.
            $this->notes = Note::where('note', trim($this->search))->orWhereRelation('Orders', 'ordem', trim($this->search))->orderBy('note')->get();

            if (!$this->notes->count()) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => ' NENHUMA OBRA ENCONTRADA.',
                    'html'     => '<div class="card"><div class="card-body text-start">
                                    Não encontramos nenhuma OBRA com os dados informados. Verifique o numero digitado e tente novamente. Se acaso acreditar que possa se tratar de um erro, gentileza entrar em contato com o setor responsável.
                                </div></div>',

                ]);

                return;
            }
        }
    }

    public function submit()
    {
        $this->authorizePartnerAccess('conclusion_reports.create');

        $this->configureCompanySelection();

        if (!$this->canInformNote($this->note)) {
            return;
        }

        if ($this->canSelectCompany && empty($this->form['company_id'])) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Empreiteira obrigatória',
                'html'     => 'Selecione a empreiteira responsável por este informe.',
            ]);

            return;
        }

        if ($this->selectCompanyFromUserRelations && !$this->selectedCompanyBelongsToUser()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Empreiteira inválida',
                'html'     => 'Selecione uma empreiteira vinculada ao seu usuário.',
            ]);

            return;
        }

        if ($this->requiresAsbuiltForSubmit() && !$this->hasAsbuilt) {
            $this->showMissingAsbuiltFeedback();

            return;
        }

        if (!$this->hasValidFinalScopeSelection()) {
            $this->showFinalScopeSelectionRequiredFeedback();

            return;
        }

        if (!$this->hasSelectedOrdersForNewWorkReport()) {
            return;
        }

        if (!$this->selectedOrdersAreAvailableForNewWorkReport()) {
            return;
        }

        if ($this->requireFilesForSubmit && !$this->hasEvidenceFile) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Arquivos Obrigatórios',
                'html'     => 'Desde do dia <strong>01/05/2025</strong>, tornou-se obrigatório o anexo de imagens evidenciando a obra, incluindo os ativos cadastrados. Favor anexar os arquivos antes de prosseguir.',
            ]);

            return;
        }

        if ($this->requiresAsbuiltConfirmation() && !$this->asBool($this->form['asbuilt_confirmation'] ?? false)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Confirmação do ASBUILT obrigatória',
                'html'     => 'Confirme que o ASBUILT anexado corresponde à informação declarada sobre alteração ou não alteração do projeto.',
            ]);

            return;
        }

        try {

            $this->validate();

            $scopeFeedback = $this->selectedFinalScopeMode === 'both'
                ? '<div class="alert alert-info"><strong>Dois informes serão gerados:</strong> um informe independente para Rede e outro para Ligação, com os mesmos dados informados e somente as ordens do respectivo escopo.</div>'
                : '';

            $this->dispatchBrowserEvent('alertar', [
                'title' => 'CONFIRMAR CONCLUSÂO OBRA ' . $this->note->note,
                'msg'   => '
                    <div class="card">
                        <div class="card-body text-start">
                           <p>Você está preste a confirmar a obra ' . $this->note->note . '. Reforçamos que a confirmação PARCIAL da obra poderá acarretar atrasos, incluindo qualquer recursos oriundo em depedência deste informa.</p>
                           ' . $scopeFeedback . '
                           <p>Você também confirmou que o ASBUILT anexado corresponde à informação declarada sobre alteração de projeto.</p>
                           <h4>Gostaria realmente de confirmar a conclusão desta OBRA?</h4>
                        </div>
                    </div>
                ',
                'icon'          => 'warning',
                'btnOktxt'      => 'Confirmar',
                'btnCanceltxt'  => 'Cancelar',
                'action'        => 'send_informe',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Cancelado a Confirmação do Formulário.',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = $e->validator->errors()->all();
            $html   = '<ul>';

            foreach ($errors as $error) {
                $html .= '<li>' . $error . '</li>';
            }
            $html .= '</ul>';

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => '<div class="card"><div class="card-body text-start">' . $html . '</div></div>',
            ]);

            // $this->resetErrorBag();
        }
    }

    public function send_informe()
    {
        $this->configureCompanySelection();

        if (!$this->canInformNote($this->note)) {
            return;
        }

        // O saldo pode ter zerado desde a seleção da obra: confere de novo antes de gravar.
        $budget = app(WorkReportBudgetGuard::class);

        if ($peps = $budget->blockedPeps($this->selectableOrdersForNote($this->note))) {
            $this->dispatchBrowserEvent('swal', $budget->swal($this->note->note));

            return;
        }

        $this->form['note_id'] = $this->note->id;

        if ($this->canSelectCompany) {
            $this->form['company_id'] = $this->form['company_id'] ?: null;
        } else {
            $this->form['company_id'] = $this->form['company_id'] ?: $this->defaultCompanyIdForUser();
        }

        if (empty($this->form['company_id'])) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Empreiteira não vinculada',
                'html'     => 'Não foi possível identificar uma empreiteira vinculada ao seu usuário.',
            ]);

            return;
        }

        if ($this->selectCompanyFromUserRelations && !$this->selectedCompanyBelongsToUser()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Empreiteira inválida',
                'html'     => 'Selecione uma empreiteira vinculada ao seu usuário.',
            ]);

            return;
        }

        $this->form['user_id']               = Auth()->User()->id;
        $this->form['informed_at']           = date('Y-m-d H:i:s');
        $this->form['acceptance_at']         = date('Y-m-d H:i:s');
        $this->form['acceptance_meta']       = $this->buildAcceptanceMeta();
        $this->form['selected_final_scopes'] = $this->selectedFinalScopesForSave();

        if (!$this->hasSelectedOrdersForNewWorkReport()) {
            return;
        }

        if (!$this->selectedOrdersAreAvailableForNewWorkReport()) {
            return;
        }

        if ($openPartial = app(FinalWorkReportCreationGuard::class)->openPartialFor($this->note, $this->form['selected_final_scopes'])) {
            $this->warnOpenPartial($openPartial);

            return;
        }

        $existingWorkReport = $this->activeWorkReportWithAnySelectedFinalScope($this->form['selected_final_scopes']);

        if ($existingWorkReport) {
            $scopeLabels = collect($this->form['selected_final_scopes'])
                ->map(fn (string $scope) => $this->finalScopeLabel($scope))
                ->implode(', ');

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Informe já existente',
                'html'     => "Já existe um informe final ativo para este tipo ({$scopeLabels}). Cancele ou reenvie o informe existente antes de criar outro do mesmo tipo.",
            ]);

            return;
        }

        if ($this->form['equipment'] == true && empty($this->temp_equipment)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => 'Não foram relacionados os Equipementos Instalados ou Removidos',
            ]);

            return;
        }

        if ($this->form['damage'] == true && !trim($this->form['description'])) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => 'O Detalhamento dos Danos Causados é Obrigatório.',
            ]);

            return;
        }

        if ($this->form['equipment'] == true && empty($this->temp_equipment)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => 'Os equipamentos Instalados/Desinstalados é obrigatório sua informação.',
            ]);

            return;
        }

        // dd($this->form['changes'], $this->hasFiles);

        if ($this->requiresAsbuiltForSubmit() && !$this->hasAsbuilt) {
            $this->showMissingAsbuiltFeedback();

            return;
        }

        if ($this->requireFilesForSubmit && !$this->hasEvidenceFile) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Arquivos Obrigatórios',
                'html'     => 'Desde do dia <strong>01/05/2025</strong>, tornou-se obrigatório o anexo de imagens evidenciando a obra, incluindo os ativos cadastrados. Favor anexar os arquivos antes de prosseguir.',
            ]);

            return;
        }

        if ($this->requiresAsbuiltConfirmation() && !$this->asBool($this->form['asbuilt_confirmation'] ?? false)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => 'Confirme que o ASBUILT anexado corresponde à informação declarada sobre alteração ou não alteração do projeto.',
            ]);

            return;
        }

        if ($this->meeters == true && empty($this->temp_meeters)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Erros de Validação',
                'html'     => 'É obrigatório a informação dos medidores instalados.',
            ]);

            return;
        }

        $creationScopes = collect($this->form['selected_final_scopes'] ?? [WorkReportFinalScopeResolver::SCOPE_GENERAL])
            ->filter()
            ->values()
            ->all();
        $orderIdsByScope = $this->tempOrderIdsByScope();

        if (count($creationScopes) > 1) {
            $missingScope = collect($creationScopes)
                ->first(fn (string $scope) => empty($orderIdsByScope[$scope] ?? []));

            if ($missingScope) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'Ordens por escopo incompletas',
                    'html'     => 'Não foi possível separar as ordens para cada escopo selecionado.',
                ]);

                return;
            }
        }

        DB::beginTransaction();

        try {
            $createdReports = [];

            foreach ($creationScopes as $scope) {
                $payload                          = $this->form;
                $payload['selected_final_scopes'] = [$scope];
                $form                             = WorkReport::create($payload);

                $form->informed_at = date('Y-m-d H:i:s');
                $form->save();

                $orderIds = $orderIdsByScope[$scope] ?? collect($this->temp_orders)->pluck('id')->all();
                $form->Orders()->sync($orderIds);

                if ($form->equipment && !empty($this->temp_equipment)) {
                    foreach ($this->temp_equipment as $equipment) {
                        $form->Equipment()->create($equipment);
                    }
                }

                if (!empty($this->temp_meeters)) {
                    foreach ($this->temp_meeters as $meeter) {
                        $form->Meeters()->create($meeter);
                    }
                }

                $createdReports[] = $form;
            }

            // Parcial ainda em aprovação do engenheiro no mesmo escopo é cancelada pelo Final.
            app(FinalWorkReportCreationGuard::class)->cancelPendingPartialsFor($this->note, $creationScopes);

            DB::commit();

            // Sem saldo no PEP não bloqueia: o informe entra na lista de observação da Engenharia.
            foreach ($createdReports as $createdReport) {
                app(PepBudgetWatchService::class)->registerWorkReport($createdReport);
            }

            $createdIds  = collect($createdReports)->pluck('id')->values()->all();
            $scopeLabels = collect($creationScopes)
                ->map(fn (string $scope) => $this->finalScopeLabel($scope))
                ->implode(' e ');

            if ($this->hasFiles) {
                $this->pendingCreatedReportsCount  = count($createdIds);
                $this->pendingCreatedReportsScopes = $scopeLabels;
                $this->workReport                  = $createdReports[0];
                $this->emitTo('files.manager.create-gen-files', 'setWorkReportIds', $createdIds);
                $this->emitTo('files.manager.create-gen-files', 'saveFiles');

                return;
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'success',
                'title'    => count($createdIds) > 1 ? 'Informes criados por escopo' : 'Informe entregue com sucesso',
                'html'     => count($createdIds) > 1
                    ? "Foram criados " . count($createdIds) . " informes independentes: {$scopeLabels}."
                    : null,
            ]);
            $this->note = null;
            $this->cleanAll();
            $this->initForm();
        } catch (\Throwable $th) {

            DB::rollback();

            dd(UnexpectedError::message($th, ErrorCode::PartnerUnexpected, ['component' => static::class]));
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Ocorreu algum erro ao enviar o form. Verifique e tente mais tarde.',
            ]);
        }
    }

    public function addOrders()
    {
        if ($order = Order::find($this->s_order)) {
            if (!$this->canSelectOrderForCurrentReport($order)) {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'Ordem indisponível',
                    'html'     => 'Esta ordem já está vinculada a outro informe ativo. Cancele o informe anterior para reutilizar a ordem.',
                ]);

                return;
            }

            $this->temp_orders[$order->id] = ['id' => $order->id, 'ordem' => $order->ordem];
            $this->syncFinalScopeModeWithDetectedScopes();
            $this->syncOrdersWithSelectedFinalScopeMode();
        }
    }

    public function remOrders($index)
    {
        if (isset($this->temp_orders[$index])) {
            unset($this->temp_orders[$index]);
        }
    }

    public function updatedSelectedFinalScopeMode(): void
    {
        $this->syncOrdersWithSelectedFinalScopeMode();
    }

    public function addEquipment()
    {

        if (!empty($this->model_equipment)) {
            foreach ($this->model_equipment as $key => $value) {
                if (!isset($value) || $value == '') {
                    $this->dispatchBrowserEvent('swal', [
                        'position' => 'center',
                        'icon'     => 'warning',
                        'title'    => 'Erro de Validação Equipamentos',
                        'html'     => 'Todos os campos são obrigatórios.',
                    ]);

                    return;
                }
            }
        }

        if (empty($this->temp_equipment)) {

            $this->temp_equipment[] = array_map('trim', $this->model_equipment);
        } else {
            $add = true;

            $this->model_equipment = array_map('trim', $this->model_equipment);

            foreach ($this->temp_equipment as $equip) {
                if ($equip['type'] == $this->model_equipment['type'] && $equip['patrimony'] == $this->model_equipment['patrimony']) {
                    $add = false;

                    break;
                }
            }

            if ($add) {
                $this->temp_equipment[] = $this->model_equipment;
            }
        }
    }

    public function remEquipment($index)
    {
        if (isset($this->temp_equipment[$index])) {
            unset($this->temp_equipment[$index]);
        }
    }

    public function addMeeters()
    {

        // dd($this->model_equipment);

        if (empty($this->temp_meeters)) {

            $this->temp_meeters[] = array_map('trim', $this->model_meeter);
        } else {
            $add                = true;
            $this->model_meeter = array_map('trim', $this->model_meeter);

            foreach ($this->temp_meeters as $equip) {
                if ($equip['number'] == $this->model_meeter['number']) {
                    $add = false;

                    break;
                }
            }

            if ($add) {
                $this->temp_meeters[] = $this->model_meeter;
            }
        }
    }

    public function remMeeters($index)
    {
        if (isset($this->temp_meeters[$index])) {
            unset($this->temp_meeters[$index]);
        }
    }

    public function confirm_informe()
    {
        $this->note = $this->preNote;

        $filteredOrders = $this->selectableOrdersForCurrentNote();

        if (count($filteredOrders)) {
            foreach ($filteredOrders as $order) {
                $this->temp_orders[$order->id] = ['id' => $order->id, 'ordem' => $order->ordem];
            }
        }

        $this->syncFinalScopeModeWithDetectedScopes();

        // if ($this->note->type_note == 2 && $this->note->Orders->count() > 1) {

        //     if ($filteredOrders->count() == 1) {
        //         foreach ($filteredOrders as $order) {
        //             $this->temp_orders[$order->id] = ['id' => $order->id, 'ordem' => $order->ordem];
        //         }
        //     }
        // } elseif ($this->note->type_note == 1) {

        //     foreach ($filteredOrders as $order) {
        //         $this->temp_orders[$order->id] = ['id' => $order->id, 'ordem' => $order->ordem];
        //     }
        // }
    }

    private function getPositionPartial($note)
    {
        $partialOpen = $note->Partials()->where('complete', false)->first();

        if ($partialOpen) {
            if ($partialOpen->allow) {
                return 'EM FISCALIZÇÃO';
            }

            if ($partialOpen->supervision) {
                return 'EM MEDIÇÃO';
            }

            if ($partialOpen->deny) {
                return false;
            }
        }

        return 'APROVAÇÂO DO ENGENHEIRO';
    }

    public function toConfirmWork(Note $note)
    {
        $this->preNote = $note;

        if (!$this->canInformNote($this->preNote)) {
            return;
        }

        $eval = (new BlockEvaluator())->evaluate($this->preNote);

        if (!$eval->command) {
            $productionInfo = '';

            if (isset($eval->production) && $eval->production) {
                $userName       = $eval->production->user->name ?? 'Não informado';
                $serviceName    = $eval->production->service->service ?? 'Não informado';
                $productionInfo = "<div class='alert alert-info'>
                <strong>Resposável:</strong><br>
                Usuário: {$userName}<br>
                Serviço: {$serviceName}
            </div>";
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'OBRA BLOQUEADA',
                'html'     => "<div class='card'>
                <div class='card-body'>
                    <h5 class='card-title'>Obra: <strong>{$this->preNote->note}</strong></h5>
                    <div class='alert alert-danger'>
                    <strong>Motivo do bloqueio:</strong><br>
                    {$eval->reason}
                    </div>
                    {$productionInfo}
                </div>
                </div>",
            ]);

            return;
        }

        $budget = app(WorkReportBudgetGuard::class);

        if ($peps = $budget->blockedPeps($this->selectableOrdersForNote($this->preNote))) {
            $this->dispatchBrowserEvent('swal', $budget->swal($this->preNote->note));

            return;
        }

        $this->dispatchBrowserEvent('alertar', [
            'title' => 'INFORMAR OBRA ' . $note->note,
            'msg'   => '
                <div class="card">
                    <div class="card-body text-start">
                        <h5 class="mb-3">Nota/OV: <strong>' . $note->note . '</strong></h5>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i> Esta obra foi selecionada para informar conclusão.
                        </div>
                        
                        <div class="alert alert-warning">
                            <strong>Atenção!</strong>
                            <ul class="mb-0 mt-2">
                                <li>Este canal é para obras <strong>100% concluídas</strong>.</li>
                                <li>Confirmações parciais, faltantes ou conflitantes poderão ser rejeitadas.</li>
                                <li>Em caso de rejeição, será necessário retorno para acertos.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            ',
            'icon'          => 'warning',
            'btnOktxt'      => 'Continuar com Informe',
            'btnCanceltxt'  => 'Cancelar Informe',
            'action'        => 'confirm_informe',
            'cancel_titulo' => 'Cancelado!',
            'cancel_msg'    => 'O Formulário foi cancelado com sucesso.',
        ]);
    }

    public function cleanAll()
    {
        $this->preNote    = "";
        $this->search     = "";
        $this->notes      = "";
        $this->hasPartial = "";
        $this->workReport = null;
    }

    public function calcelForm()
    {

        $this->initForm();
        $this->cleanAll();
        $this->note = null;
    }

    public function initForm()
    {

        $this->s_order                     = '';
        $this->equipment                   = '';
        $this->hasFiles                    = false;
        $this->pendingCreatedReportsCount  = 0;
        $this->pendingCreatedReportsScopes = '';
        $this->hasAsbuilt                  = false;
        $this->hasPendingAsbuilt           = false;
        $this->hasEvidenceFile             = false;
        $this->showAsbuiltMissingFeedback  = false;
        $this->temp_orders                 = [];
        $this->selectedFinalScopeMode      = '';
        $this->temp_equipment              = [];

        if (!SicodeRules::workReportFieldEnabled('meeters')) {
            $this->meeters = false;
        }

        $user         = auth()->user();
        $informerName = $user ? mb_convert_case(mb_strtolower($user->name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : null;

        $this->form = [
            'note_id'    => null,
            'company_id' => $this->companies && $this->companies->count() === 1
                ? $this->companies->first()->id
                : null,
            'user_id'              => null,
            'date'                 => null,
            'equipment'            => SicodeRules::workReportFieldEnabled('equipment') ? null : false,
            'connection'           => SicodeRules::workReportFieldEnabled('connection') ? null : false,
            'changes'              => SicodeRules::workReportFieldEnabled('changes') ? null : false,
            'observation'          => null,
            'damage'               => SicodeRules::workReportFieldEnabled('damage') ? null : false,
            'description'          => null,
            'team'                 => null,
            'responsible'          => null,
            'informer'             => $informerName,
            'dd'                   => null,
            'acceptance_accepted'  => false,
            'acceptance_name'      => null,
            'asbuilt_confirmation' => false,
        ];
        $this->model_equipment = [
            'type'      => null,
            'patrimony' => null,
            'fases'     => null,
            'pole'      => null,
            'installed' => null,
        ];

        $this->model_meeter = [
            'number' => null,
            'borne'  => null,
            'fases'  => null,
        ];

    }

    protected function buildAcceptanceMeta(): array
    {
        $meta = [];

        if (is_string($this->acceptance_meta_json) && trim($this->acceptance_meta_json) !== '') {
            $decoded = json_decode($this->acceptance_meta_json, true);

            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $acceptedAt = Carbon::parse($this->form['acceptance_at'] ?? now());
        $signature  = app(WorkReportAcceptanceSignature::class);

        $meta['server_ip']            = request()->ip();
        $meta['server_host']          = request()->getHost();
        $meta['server_user_agent']    = request()->userAgent();
        $meta['captured_at']          = $acceptedAt->toDateTimeString();
        $meta['asbuilt_confirmation'] = [
            'confirmed'                => $this->requiresAsbuiltConfirmation() && $this->asBool($this->form['asbuilt_confirmation'] ?? false),
            'has_asbuilt'              => $this->hasAsbuilt,
            'project_changes_declared' => $this->normalizeNullableBool($this->form['changes'] ?? null),
            'message'                  => 'Usuário confirmou visualmente que o ASBUILT anexado corresponde à informação declarada sobre alteração ou não alteração do projeto.',
        ];
        $meta['app_user'] = [
            'id'    => auth()->id(),
            'name'  => auth()->user()?->name,
            'email' => auth()->user()?->email,
        ];
        $meta['signature'] = $signature->make((string) ($this->form['acceptance_name'] ?? ''), $acceptedAt, [
            'note_id'     => $this->note?->id,
            'note_number' => $this->note?->note,
            'company_id'  => $this->form['company_id'] ?? null,
            'app_user_id' => auth()->id(),
        ]);

        return $meta;
    }

    public function getAcceptanceStatementTextProperty(): string
    {
        return app(WorkReportAcceptanceSignature::class)->statementText();
    }

    public function getAcceptanceContractTextProperty(): string
    {
        return app(WorkReportAcceptanceSignature::class)->contractText();
    }

    public function getFinalScopePreviewProperty(): array
    {
        if (!$this->note) {
            return [];
        }

        $orders = collect($this->temp_orders)
            ->map(fn (array $order) => (object) [
                'order_id'     => $order['id'] ?? null,
                'order_number' => $order['ordem'] ?? null,
            ]);

        return collect(app(WorkReportFinalScopeResolver::class)->resolve($this->note->type_note, $orders))
            ->map(fn (array $payload) => [
                'scope'  => $payload['scope'],
                'label'  => $this->finalScopeLabel($payload['scope']),
                'class'  => $this->finalScopeBadgeClass($payload['scope']),
                'orders' => collect($payload['orders'] ?? [])
                    ->pluck('number')
                    ->filter()
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    public function getDetectedFinalScopesProperty(): array
    {
        return collect($this->finalScopePreview)
            ->pluck('scope')
            ->values()
            ->all();
    }

    public function getAvailableFinalScopePreviewProperty(): array
    {
        if (!$this->note) {
            return [];
        }

        return collect(app(WorkReportFinalScopeResolver::class)->resolve($this->note->type_note, $this->selectableOrdersForCurrentNote()))
            ->map(fn (array $payload) => [
                'scope'  => $payload['scope'],
                'label'  => $this->finalScopeLabel($payload['scope']),
                'class'  => $this->finalScopeBadgeClass($payload['scope']),
                'orders' => collect($payload['orders'] ?? [])
                    ->pluck('number')
                    ->filter()
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    public function getAvailableDetectedFinalScopesProperty(): array
    {
        return collect($this->availableFinalScopePreview)
            ->pluck('scope')
            ->values()
            ->all();
    }

    public function getHasMultipleDetectedFinalScopesProperty(): bool
    {
        return count($this->availableDetectedFinalScopes) > 1;
    }

    public function finalScopeBadgesForNote(Note $note): array
    {
        $orders = $note->relationLoaded('Orders') ? $note->Orders : $note->Orders()->get();

        return collect(app(WorkReportFinalScopeResolver::class)->resolve($note->type_note, $orders))
            ->map(fn (array $payload) => [
                'scope' => $payload['scope'],
                'label' => $this->finalScopeLabel($payload['scope']),
                'class' => $this->finalScopeBadgeClass($payload['scope']),
            ])
            ->values()
            ->all();
    }

    public function canSelectOrderForCurrentReport($order): bool
    {
        return $this->orderUnavailableReason($order) === null;
    }

    public function orderUnavailableReason($order): ?string
    {
        if (!$order || $this->orderIsClosedForWorkReport($order)) {
            return 'ordem encerrada';
        }

        if (!$this->note) {
            return null;
        }

        if (in_array((int) $order->id, $this->activeWorkReportOrderIdsForNote($this->note), true)) {
            return 'já informada';
        }

        return null;
    }

    public function workReportStatusBadgeForNote(Note $note): array
    {
        $detectedScopes = collect(app(WorkReportFinalScopeResolver::class)->resolve($note->type_note, $this->selectableOrdersForNote($note)))
            ->pluck('scope')
            ->filter()
            ->unique()
            ->values();

        $activeScopes = WorkReport::query()
            ->with(['Note', 'Orders'])
            ->where('note_id', $note->id)
            ->where('canceled', false)
            ->get()
            ->flatMap(fn (WorkReport $workReport) => collect($workReport->finalScopePayloads())->pluck('scope'))
            ->filter()
            ->unique()
            ->values();

        if ($activeScopes->isEmpty()) {
            return [
                'class'     => 'bg-info text-dark',
                'label'     => 'NAO INFORMADA',
                'title'     => 'Clique para informar esta obra',
                'row_class' => 'cursor-pointer hover-highlight',
            ];
        }

        if ($detectedScopes->diff($activeScopes)->isNotEmpty()) {
            return [
                'class'     => 'bg-warning text-dark',
                'label'     => 'TIPO PENDENTE',
                'title'     => 'Esta obra possui informe ativo, mas ainda ha tipo pendente',
                'row_class' => 'cursor-pointer hover-highlight',
            ];
        }

        return [
            'class'     => 'bg-success',
            'label'     => 'INFORMADA',
            'title'     => 'Esta obra ja possui informe ativo para todos os tipos detectados',
            'row_class' => 'text-muted',
        ];
    }

    private function finalScopeLabel(string $scope): string
    {
        return match ($scope) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => 'Rede',
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => 'Ligacao',
            default                                        => 'Geral',
        };
    }

    private function finalScopeBadgeClass(string $scope): string
    {
        return match ($scope) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => 'text-bg-primary',
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => 'text-bg-warning',
            default                                        => 'text-bg-secondary',
        };
    }

    protected function syncFinalScopeModeWithDetectedScopes(): void
    {
        $detected = $this->availableDetectedFinalScopes;

        if (count($detected) === 1) {
            $this->selectedFinalScopeMode = $detected[0];

            return;
        }

        if (count($detected) === 0 || !in_array($this->selectedFinalScopeMode, ['network', 'connection', 'both'], true)) {
            $this->selectedFinalScopeMode = '';
        }
    }

    protected function hasValidFinalScopeSelection(): bool
    {
        $detected = $this->availableDetectedFinalScopes;

        if (count($detected) <= 1) {
            $this->syncFinalScopeModeWithDetectedScopes();
            $this->syncOrdersWithSelectedFinalScopeMode();

            return true;
        }

        $selected = $this->selectedFinalScopesForSave();

        $valid = !empty($selected)
            && empty(array_diff($selected, $detected));

        if ($valid) {
            $this->syncOrdersWithSelectedFinalScopeMode();
        }

        return $valid;
    }

    protected function tempOrderIdsByScope(): array
    {
        $orders = collect($this->temp_orders)
            ->map(fn (array $order) => (object) [
                'order_id'     => $order['id'] ?? null,
                'order_number' => $order['ordem'] ?? null,
            ]);

        return collect(app(WorkReportFinalScopeResolver::class)->resolve($this->note?->type_note, $orders))
            ->mapWithKeys(fn (array $payload) => [
                $payload['scope'] => collect($payload['orders'] ?? [])
                    ->pluck('id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    protected function selectedFinalScopesForSave(): ?array
    {
        $detected = $this->availableDetectedFinalScopes;

        if (count($detected) === 0) {
            return null;
        }

        if (count($detected) === 1) {
            return $detected;
        }

        return match ($this->selectedFinalScopeMode) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => [WorkReportFinalScopeResolver::SCOPE_NETWORK],
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => [WorkReportFinalScopeResolver::SCOPE_CONNECTION],
            'both'                                         => [
                WorkReportFinalScopeResolver::SCOPE_NETWORK,
                WorkReportFinalScopeResolver::SCOPE_CONNECTION,
            ],
            default => null,
        };
    }

    protected function activeWorkReportWithAnySelectedFinalScope(?array $selectedScopes): ?WorkReport
    {
        if (!$this->note) {
            return null;
        }

        $selectedScopes = collect($selectedScopes)
            ->map(fn ($scope) => (string) $scope)
            ->filter()
            ->unique()
            ->values();

        if ($selectedScopes->isEmpty()) {
            $selectedScopes = collect([WorkReportFinalScopeResolver::SCOPE_GENERAL]);
        }

        return WorkReport::query()
            ->with(['Note', 'Orders'])
            ->where('note_id', $this->note->id)
            ->where('canceled', false)
            ->get()
            ->first(function (WorkReport $workReport) use ($selectedScopes) {
                $activeScopes = collect($workReport->finalScopePayloads())
                    ->pluck('scope')
                    ->filter()
                    ->unique();

                return $activeScopes->intersect($selectedScopes)->isNotEmpty();
            });
    }

    protected function showFinalScopeSelectionRequiredFeedback(): void
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Escopo do informe obrigatório',
            'html'     => 'Foram detectados escopos de Rede e Ligação. Selecione se este informe final encerra Rede, Ligação ou Ambos.',
        ]);
    }

    protected function syncOrdersWithSelectedFinalScopeMode(): void
    {
        if (!$this->note || !in_array($this->selectedFinalScopeMode, ['network', 'connection', 'both'], true)) {
            return;
        }

        $orders = $this->selectableOrdersForCurrentNote();

        if ($this->selectedFinalScopeMode !== 'both') {
            $orders = $orders
                ->filter(fn ($order) => $this->scopeForOrder($order) === $this->selectedFinalScopeMode)
                ->values();
        }

        $this->temp_orders = $orders
            ->mapWithKeys(fn ($order) => [$order->id => ['id' => $order->id, 'ordem' => $order->ordem]])
            ->all();
    }

    protected function selectableOrdersForCurrentNote()
    {
        if (!$this->note) {
            return collect();
        }

        return $this->selectableOrdersForNote($this->note);
    }

    protected function selectableOrdersForNote(Note $note)
    {
        $orders                   = $note->relationLoaded('Orders') ? $note->Orders : $note->Orders()->get();
        $activeWorkReportOrderIds = $this->activeWorkReportOrderIdsForNote($note);

        return $orders
            ->filter(fn ($order) => !$this->orderIsClosedForWorkReport($order))
            ->filter(fn ($order) => !in_array((int) $order->id, $activeWorkReportOrderIds, true))
            ->values();
    }

    protected function orderIsClosedForWorkReport(object $order): bool
    {
        return strpos((string) $order->statusSist, 'ENT') === 0
            || strpos((string) $order->statusSist, 'ENC') === 0;
    }

    protected function activeWorkReportOrderIdsForNote(Note $note): array
    {
        return DB::table('order_work_report as owr')
            ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
            ->where('wr.note_id', $note->id)
            ->where('wr.canceled', false)
            ->pluck('owr.order_id')
            ->map(fn ($orderId) => (int) $orderId)
            ->unique()
            ->values()
            ->all();
    }

    protected function selectedOrdersAreAvailableForNewWorkReport(): bool
    {
        if (!$this->note || empty($this->temp_orders)) {
            return true;
        }

        $activeWorkReportOrderIds = $this->activeWorkReportOrderIdsForNote($this->note);

        $unavailableOrders = collect($this->temp_orders)
            ->filter(fn (array $order) => in_array((int) ($order['id'] ?? 0), $activeWorkReportOrderIds, true))
            ->pluck('ordem')
            ->filter()
            ->values();

        if ($unavailableOrders->isEmpty()) {
            return true;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Ordem já informada',
            'html'     => 'A(s) ordem(ns) ' . $unavailableOrders->implode(', ') . ' já está(ão) vinculada(s) a outro informe ativo. Cancele o informe anterior para reutilizar a ordem.',
        ]);

        return false;
    }

    protected function hasSelectedOrdersForNewWorkReport(): bool
    {
        if (!empty($this->temp_orders)) {
            return true;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'Ordem obrigatória',
            'html'     => 'Selecione ao menos uma ordem disponível para criar o informe. Ordens vinculadas a informes ativos só podem ser reutilizadas após o cancelamento do informe anterior.',
        ]);

        return false;
    }

    private function scopeForOrder(object $order): string
    {
        $payload = app(WorkReportFinalScopeResolver::class)
            ->resolve($this->note?->type_note, collect([$order]))[0] ?? null;

        return $payload['scope'] ?? WorkReportFinalScopeResolver::SCOPE_GENERAL;
    }

    public function render()
    {
        return view('livewire.partner.forms.workreports');
    }

    protected function configureCompanySelection(): void
    {
        $companyIds                    = $this->relatedCompanyIdsForUser();
        $shouldSelectFromUserRelations = $this->shouldSelectCompanyFromUserRelations($companyIds);

        if ($shouldSelectFromUserRelations) {
            $this->canSelectCompany               = true;
            $this->selectCompanyFromUserRelations = true;
        }

        $this->loadCompanies($this->selectCompanyFromUserRelations ? $companyIds->all() : null);

        if (!$this->canSelectCompany && $companyIds->count() === 1) {
            $this->form['company_id'] = $companyIds->first();
        }
    }

    protected function loadCompanies(?array $companyIds = null): void
    {
        if (!$this->canSelectCompany) {
            $this->companies = [];

            return;
        }

        $this->companies = Company::query()
            ->when($companyIds !== null, fn ($query) => $query->whereIn('id', $companyIds))
            ->orderByRaw('LOWER(name)')
            ->get(['id', 'name']);
    }

    protected function relatedCompanyIdsForUser()
    {
        $user = auth()->user();

        if (!$user) {
            return collect();
        }

        return collect(PartnerAccessGate::visibleCompanyIdsFor($user));
    }

    protected function defaultCompanyIdForUser(): ?string
    {
        return $this->relatedCompanyIdsForUser()->first();
    }

    protected function selectedCompanyBelongsToUser(): bool
    {
        $companyId = $this->form['company_id'] ?? null;

        return $companyId && $this->relatedCompanyIdsForUser()->contains($companyId);
    }

    protected function shouldSelectCompanyFromUserRelations($companyIds): bool
    {
        return get_class($this) === self::class && $companyIds->count() > 1;
    }

    protected function canInformNote(?Note $note): bool
    {
        if (!$note) {
            return false;
        }

        if ($openPartial = app(FinalWorkReportCreationGuard::class)->openPartialCoveringAllScopes($note)) {
            $this->warnOpenPartial($openPartial);

            return false;
        }

        if ((bool) config('features.suspend_work_report_note_status_blocks', true)) {
            return true;
        }

        $freshNote = Note::query()->find($note->id);

        if (!$freshNote || $freshNote->canceled) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'OBRA CANCELADA',
                'html'     => 'Não é permitido informar obra para uma nota cancelada.',
            ]);

            return false;
        }

        return true;
    }

    protected function warnOpenPartial(\App\Models\Partial $partial): void
    {
        $label = app(\App\Services\Partner\PartialScopeAvailabilityService::class)->label($partial->scope ?: WorkReportFinalScopeResolver::SCOPE_GENERAL);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'PARCIAL EM ANDAMENTO',
            'html'     => "Existe a Parcial #{$partial->id} ({$label}) em andamento neste escopo. Solicite o cancelamento do informe parcial antes de informar o final.",
        ]);
    }

    protected function requiresAsbuiltForSubmit(): bool
    {
        return $this->requireFilesForSubmit;
    }

    protected function showMissingAsbuiltFeedback(): void
    {
        $this->showAsbuiltMissingFeedback = true;

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'warning',
            'title'    => 'ASBUILT obrigatório',
            'html'     => '<div class="text-start">
                <div class="alert alert-danger py-2 mb-3">
                    <strong>Você não anexou o ASBUILT.</strong>
                </div>
                <div class="border rounded p-3 mb-3 bg-light">
                    <p class="mb-2">No campo <strong>Tipo de Envio</strong>, selecione <strong>ASBUILT</strong> e anexe o arquivo de acordo com a informação declarada em <strong>Houve Alterações no projeto?</strong>.</p>
                    <ul class="mb-0 ps-3">
                        <li class="mb-2"><strong>Se houve alteração:</strong> anexe o ASBUILT com as alterações executadas.</li>
                        <li><strong>Se não houve alteração:</strong> o executor declara, sob sua responsabilidade, que a obra foi executada conforme o projeto original, devendo anexar o projeto seguido da informação <strong>executado conforme projeto</strong> registrada no ASBUILT.</li>
                    </ul>
                </div>
                <div class="alert alert-warning py-2 mb-0">
                    Informações divergentes da execução realizada em campo poderão acarretar retrabalho, reprovação no encerramento da obra e aplicação das tratativas e sanções cabíveis.
                </div>
            </div>',
        ]);
    }

    protected function requiresAsbuiltConfirmation(): bool
    {
        return $this->requiresAsbuiltForSubmit() && $this->hasAsbuilt;
    }

    public function shouldShowAsbuiltConfirmation(): bool
    {
        return $this->requiresAsbuiltConfirmation();
    }

    protected function asBool($value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    protected function normalizeNullableBool($value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->asBool($value);
    }
}
