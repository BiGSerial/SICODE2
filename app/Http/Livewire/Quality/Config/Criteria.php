<?php

namespace App\Http\Livewire\Quality\Config;

use App\Http\Livewire\Config\Services\Addstatus;
use App\Models\{Note, QualityPoolRule, Service};
use App\Services\Quality\{QualityActivities, QualityEligibilityService, QualityRoles};
use App\Support\QualityUi;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Qualidade → Configuração → Critérios e atividades. Os critérios do Pool aparecem como frases ("Entra no Pool se…",
 * "Sai do Pool se…"), e o modal mostra, antes de salvar, quantas Notas o Pool passa a ter. Regra em QualityEligibilityService.
 */
class Criteria extends Component
{
    public bool $editing = false;

    public ?int $editId = null;

    public array $form = [];

    public bool $second = false;

    public string $activityProject = '';

    public string $activityBudget = '';

    public function mount(QualityActivities $activities): void
    {
        $this->guard();
        $map                   = $activities->map();
        $this->activityProject = (string) ($map['PROJECT'] ?? '');
        $this->activityBudget  = (string) ($map['BUDGET'] ?? '');
    }

    private function guard(): void
    {
        abort_unless(app(QualityRoles::class)->canManage(auth()->user()), 403);
    }

    private function eligibility(): QualityEligibilityService
    {
        return app(QualityEligibilityService::class);
    }

    // ------------------------------------------------------------------ Critérios

    public function create(bool $exclusion = false): void
    {
        $this->guard();
        $this->resetErrorBag();
        $this->editId  = null;
        $this->editing = true;
        $this->second  = false;
        $this->form    = ['exclusion' => $exclusion ? '1' : '0', 'column_search' => '', 'condition' => '', 'value' => '', 'column_search2' => '', 'condition2' => '', 'value2' => ''];
    }

    public function edit(int $id): void
    {
        $this->guard();
        $this->resetErrorBag();
        $rule = QualityPoolRule::query()->findOrFail($id);

        $this->editId  = $rule->id;
        $this->editing = true;
        $this->second  = (bool) $rule->column_search2;
        $this->form    = [
            'exclusion'      => $rule->exclusion ? '1' : '0',
            'column_search'  => $rule->column_search,
            'condition'      => $rule->condition,
            'value'          => $this->editableValue($rule->value, $rule->condition),
            'column_search2' => (string) $rule->column_search2,
            'condition2'     => (string) $rule->condition2,
            'value2'         => $this->editableValue($rule->value2, $rule->condition2),
        ];
    }

    public function close(): void
    {
        $this->editing = false;
    }

    public function removeSecond(): void
    {
        $this->second                 = false;
        $this->form['column_search2'] = $this->form['condition2'] = $this->form['value2'] = '';
    }

    public function save(): void
    {
        $this->guard();
        $columns    = (new Note())->getFillable();
        $conditions = array_keys(Addstatus::CONDITIONS);

        $data = $this->validate([
            'form.exclusion'      => ['required', 'in:0,1'],
            'form.column_search'  => ['required', Rule::in($columns)],
            'form.condition'      => ['required', Rule::in($conditions)],
            'form.value'          => ['required', 'string', 'max:500'],
            'form.column_search2' => ['nullable', Rule::requiredIf($this->second), Rule::in($columns)],
            'form.condition2'     => ['nullable', Rule::requiredIf($this->second), Rule::in($conditions)],
            'form.value2'         => ['nullable', Rule::requiredIf($this->second), 'string', 'max:500'],
        ], [
            'form.column_search.required'  => 'Escolha o campo da Nota.',
            'form.condition.required'      => 'Escolha a condição.',
            'form.value.required'          => 'Informe o valor.',
            'form.column_search2.required' => 'Escolha o campo da 2ª condição ou tire a 2ª condição.',
            'form.condition2.required'     => 'Escolha a condição da 2ª condição.',
            'form.value2.required'         => 'Informe o valor da 2ª condição.',
        ])['form'];

        $data['exclusion'] = $data['exclusion'] === '1';
        $this->eligibility()->saveRule($data, auth()->user(), $this->editId ? QualityPoolRule::query()->findOrFail($this->editId) : null);

        $this->editing = false;
        $this->notify($this->editId ? 'Critério atualizado.' : 'Critério adicionado.');
    }

    public function remove(int $id): void
    {
        $this->guard();
        QualityPoolRule::query()->whereKey($id)->delete();
        $this->notify('Critério removido.');
    }

    /** Quantas Notas o Pool teria com o critério do modal (null enquanto o critério estiver incompleto). */
    private function preview(int $current): ?int
    {
        $form = $this->form;

        if (!$this->editing || empty($form['column_search']) || empty($form['condition']) || trim((string) ($form['value'] ?? '')) === '') {
            return null;
        }

        $draft = new QualityPoolRule(QualityEligibilityService::normalizeRule(array_merge($form, ['exclusion' => ($form['exclusion'] ?? '0') === '1'])));
        $rules = $this->eligibility()->rules()->reject(fn ($rule) => $rule->id === $this->editId)->push($draft)->values();

        try {
            return $this->eligibility()->count($rules);
        } catch (\Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------------ Atividades

    public function saveActivities(QualityActivities $activities): void
    {
        $this->guard();
        $this->validate([
            'activityProject' => ['required', 'exists:services,uuid'],
            'activityBudget'  => ['required', 'exists:services,uuid', 'different:activityProject'],
        ], [
            'activityProject.required' => 'Escolha a atividade do 1º ciclo.',
            'activityBudget.required'  => 'Escolha a atividade do 2º ciclo.',
            'activityBudget.different' => 'O 2º ciclo precisa de uma atividade diferente da do 1º.',
        ]);

        $activities->save($this->activityProject, $this->activityBudget, auth()->user());
        $this->notify('Atividades salvas.');
    }

    // ------------------------------------------------------------------ Apoio

    /**
     * Frase de uma condição: campo, condição e valor (listas viram selos). `negated` quando a condição está invertida em relação ao
     * tipo da regra (critério antigo gravado com exclusões diferentes nas duas condições).
     *
     * @return array{field: string, condition: string, values: array<int, string>, negated: bool}|null
     */
    public function clause(?string $column, ?string $condition, ?string $value, bool $negated = false): ?array
    {
        if (!$column || !$condition) {
            return null;
        }

        return [
            'field'     => QualityUi::noteColumn($column),
            'condition' => mb_strtolower(Addstatus::CONDITIONS[$condition] ?? $condition),
            'values'    => in_array($condition, Addstatus::LIST_CONDITIONS, true) ? QualityEligibilityService::listValues($value) : [(string) $value],
            'negated'   => $negated,
        ];
    }

    private function editableValue(?string $value, ?string $condition): string
    {
        return in_array($condition, Addstatus::LIST_CONDITIONS, true) ? implode(', ', QualityEligibilityService::listValues($value)) : (string) $value;
    }

    private function notify(string $title): void
    {
        $this->dispatchBrowserEvent('swal', [
            'toast'             => true, 'position' => 'top-end', 'icon' => 'success', 'title' => $title,
            'showConfirmButton' => false, 'timer' => 2200, 'timerProgressBar' => true,
        ]);
    }

    public function render(QualityActivities $activities)
    {
        $rules   = $this->eligibility()->rules();
        $current = $this->eligibility()->count();
        $saved   = $activities->map();

        $columns = collect((new Note())->getFillable())->mapWithKeys(fn ($c) => [$c => QualityUi::noteColumn($c)])->sort()->all();

        return view('livewire.quality.config.criteria', [
            'include'           => $rules->where('exclusion', false)->values(),
            'exclude'           => $rules->where('exclusion', true)->values(),
            'fixedRules'        => QualityEligibilityService::FIXED_RULES,
            'poolCount'         => $current,
            'preview'           => $this->preview($current),
            'columns'           => $columns,
            'conditions'        => Addstatus::CONDITIONS,
            'listConditions'    => Addstatus::LIST_CONDITIONS,
            'services'          => Service::query()->orderBy('service')->get(['uuid', 'service']),
            'activitiesDirty'   => $this->activityProject !== (string) ($saved['PROJECT'] ?? '') || $this->activityBudget !== (string) ($saved['BUDGET'] ?? ''),
            'activitiesMissing' => $activities->missing(),
        ]);
    }
}
