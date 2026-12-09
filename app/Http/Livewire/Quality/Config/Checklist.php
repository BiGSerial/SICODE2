<?php

namespace App\Http\Livewire\Quality\Config;

use App\Models\{QualityChecklistItem, QualityChecklistSection, QualityChecklistTemplate};
use App\Services\Quality\QualityRoles;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Qualidade → Configuração → Checklist EDP. Itens do modelo ativo, por seção. A gravidade tem duas leituras: a que o N1 vê ao
 * preencher (`severity_sp`) e a que o N2 vê ao revisar (`severity_qa`). Mudanças valem para checklists novos; os já abertos
 * guardam uma cópia dos itens (QualityChecklistService).
 */
class Checklist extends Component
{
    public const SEVERITIES = ['Grave', 'Atenção'];

    public string $search = '';

    public string $status = 'active';

    public string $section = '';

    public ?int $editId = null;

    public bool $editing = false;

    public array $form = [];

    protected $queryString = [
        'search'  => ['except' => '', 'as' => 'q'],
        'status'  => ['except' => 'active', 'as' => 'situacao'],
        'section' => ['except' => '', 'as' => 'secao'],
    ];

    public function mount(): void
    {
        $this->guard();
    }

    private function guard(): void
    {
        abort_unless(app(QualityRoles::class)->canManage(auth()->user()), 403);
    }

    private function template(): QualityChecklistTemplate
    {
        return QualityChecklistTemplate::query()->with('Sections.Items')->where('active', true)->latest('id')->firstOrFail();
    }

    public function clearFilters(): void
    {
        $this->search  = '';
        $this->status  = 'active';
        $this->section = '';
    }

    public function create(?int $sectionId = null): void
    {
        $this->guard();
        $this->resetErrorBag();
        $template = $this->template();
        $section  = $template->Sections->firstWhere('id', $sectionId) ?? $template->Sections->first();

        $this->editId  = null;
        $this->editing = true;
        $this->form    = [
            'section'     => $section?->id,
            'code'        => '',
            'question'    => '',
            'severity_sp' => 'Grave',
            'severity_qa' => 'Grave',
            'sort_order'  => (int) $template->Sections->flatMap->Items->max('sort_order') + 1,
            'active'      => true,
        ];
    }

    public function edit(int $id): void
    {
        $this->guard();
        $this->resetErrorBag();
        $item = $this->item($id);

        $this->editId  = $item->id;
        $this->editing = true;
        $this->form    = [
            'section'     => $item->quality_checklist_section_id,
            'code'        => $item->code,
            'question'    => $item->question,
            'severity_sp' => $item->severity_sp,
            'severity_qa' => $item->severity_qa,
            'sort_order'  => $item->sort_order,
            'active'      => $item->active,
        ];
    }

    public function close(): void
    {
        $this->editing = false;
    }

    public function save(): void
    {
        $this->guard();
        $template = $this->template();
        $itemIds  = $template->Sections->flatMap->Items->pluck('id');

        $data = $this->validate([
            'form.section'     => ['required', 'integer', Rule::in($template->Sections->pluck('id')->all())],
            'form.code'        => ['required', 'string', 'max:20', Rule::unique('quality_checklist_items', 'code')->whereIn('id', $itemIds->all())->ignore($this->editId)],
            'form.question'    => ['required', 'string', 'max:5000'],
            'form.severity_sp' => ['required', Rule::in(self::SEVERITIES)],
            'form.severity_qa' => ['required', Rule::in(self::SEVERITIES)],
            'form.sort_order'  => ['nullable', 'integer', 'min:0'],
            'form.active'      => ['boolean'],
        ], [
            'form.code.required'     => 'Informe o código (ex.: EDP-74).',
            'form.code.unique'       => 'Já existe um item com este código no checklist.',
            'form.question.required' => 'Escreva a pergunta.',
        ])['form'];

        $attributes = [
            'quality_checklist_section_id' => $data['section'],
            'code'                         => trim($data['code']),
            'question'                     => trim($data['question']),
            'severity_sp'                  => $data['severity_sp'],
            'severity_qa'                  => $data['severity_qa'],
            'sort_order'                   => (int) ($data['sort_order'] ?? 0),
            'active'                       => (bool) ($data['active'] ?? true),
        ];

        $this->editId ? $this->item($this->editId)->update($attributes) : QualityChecklistItem::create($attributes);

        $this->editing = false;
        $this->notify($this->editId ? 'Item atualizado.' : 'Item cadastrado.');
    }

    public function toggleActive(int $id): void
    {
        $this->guard();
        $item = $this->item($id);
        $item->update(['active' => !$item->active]);
        $this->notify($item->active ? 'Item ativado: entra nos próximos checklists.' : 'Item desativado: sai dos próximos checklists.');
    }

    private function item(int $id): QualityChecklistItem
    {
        $sections = $this->template()->Sections->pluck('id');

        return QualityChecklistItem::query()->whereIn('quality_checklist_section_id', $sections)->findOrFail($id);
    }

    private function notify(string $title): void
    {
        $this->dispatchBrowserEvent('swal', [
            'toast'             => true, 'position' => 'top-end', 'icon' => 'success', 'title' => $title,
            'showConfirmButton' => false, 'timer' => 2200, 'timerProgressBar' => true,
        ]);
    }

    public function hasCriteria(): bool
    {
        return $this->search !== '' || $this->status !== 'active' || $this->section !== '';
    }

    public function render()
    {
        $template = $this->template();
        $items    = $template->Sections->flatMap->Items;
        $term     = mb_strtolower(trim($this->search));

        $sections = $template->Sections
            ->when($this->section !== '', fn ($s) => $s->where('id', (int) $this->section))
            ->map(function (QualityChecklistSection $section) use ($term) {
                $rows = $section->Items->sortBy('sort_order')
                    ->filter(fn ($i) => $this->status === 'all' || ($this->status === 'active') === (bool) $i->active)
                    ->filter(fn ($i) => $term === '' || str_contains(mb_strtolower($i->code . ' ' . $i->question), $term))
                    ->values();

                return ['section' => $section, 'rows' => $rows, 'total' => $section->Items->count()];
            })
            ->filter(fn ($s) => $s['rows']->isNotEmpty() || !$this->hasCriteria())
            ->values();

        $active = $items->where('active', true);

        return view('livewire.quality.config.checklist', [
            'template' => $template,
            'sections' => $sections,
            'stats'    => [
                'active'   => $active->count(),
                'graveN1'  => $active->where('severity_sp', 'Grave')->count(),
                'graveN2'  => $active->where('severity_qa', 'Grave')->count(),
                'inactive' => $items->where('active', false)->count(),
            ],
        ]);
    }
}
