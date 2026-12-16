<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Http\Livewire\Concerns\{PicksInternalReturnCategory, ShowsErrorAlert};
use App\Models\{Note, Production};
use App\Services\Hiring\{HiringInternalReturnOrigin, HiringReturnService};
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/**
 * Modal "Retorno interno" da Lista de Contratação: manda as obras marcadas para RI num serviço. Aberto por estado (`getNotes`, ids de
 * Nota); regra em `HiringReturnService::open`. As obras passam a aparecer em "Aguardando retorno interno".
 */
class GoWaiting extends Component
{
    use PicksInternalReturnCategory;
    use ShowsErrorAlert;

    public bool $open = false;

    /** @var array<int, int> */
    public array $noteIds = [];

    public $service_s = '';

    /** Motivo da espera: o nome da subcategoria escolhida no catálogo (preenchido pelo `PicksInternalReturnCategory`). */
    public $category = '';

    public $comment = '';

    protected $listeners = [
        'getNotes',
        'closeAll' => 'close',
    ];

    protected function rules(): array
    {
        return ['service_s' => 'required', 'comment' => 'required|min:10|max:5000'] + $this->riCategoryRules();
    }

    protected function messages(): array
    {
        return [
            'service_s.required' => 'Escolha o serviço que vai resolver o retorno.',
            'comment.required'   => 'Descreva o que precisa ser resolvido.',
            'comment.min'        => 'A mensagem precisa de pelo menos 10 caracteres.',
            'comment.max'        => 'A mensagem pode ter no máximo 5.000 caracteres.',
        ] + $this->riCategoryMessages();
    }

    /** @param array<int, int|string> $notesIds */
    public function getNotes($notesIds): void
    {
        $this->resetForm();
        $this->noteIds = array_values(array_unique(array_filter(array_map('intval', (array) $notesIds))));
        $this->open    = $this->noteIds !== [];
    }

    public function removeNote(int $noteId): void
    {
        $this->noteIds = array_values(array_diff($this->noteIds, [$noteId]));

        if (!$this->noteIds) {
            $this->close();
        }
    }

    public function send(): void
    {
        $this->validate();

        try {
            [$category, $subcategoryId] = $this->riClassification();

            $result = app(HiringReturnService::class)->open($this->noteIds, (string) $this->service_s, $category, $subcategoryId, (string) $this->category, (string) $this->comment, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir o retorno interno', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $created = count($result['created']);
        $html    = $created === 1 ? '1 obra foi para retorno interno.' : "{$created} obras foram para retorno interno.";

        if ($result['conflicts']) {
            $html .= '<br><br>Já tinham retorno interno aberto neste serviço por outra área; o despachante decide como atender: <strong>' . e(implode(', ', $result['conflicts'])) . '</strong>.';
        }

        if ($result['skipped']) {
            $html .= '<br><br>Já estavam em "Aguardando retorno interno" neste serviço (não foram enviadas de novo): <strong>' . e(implode(', ', $result['skipped'])) . '</strong>.';
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $created ? ($result['skipped'] ? 'warning' : 'success') : 'warning',
            'title'    => $created ? 'Retorno interno aberto' : 'Nenhum retorno aberto',
            'html'     => $html,
        ]);

        $this->close();
        $this->emitUp('closeAll');
        $this->emit('refresh_list');
    }

    public function close(): void
    {
        $this->resetForm();
        $this->open = false;
    }

    private function resetForm(): void
    {
        $this->noteIds   = [];
        $this->service_s = '';
        $this->comment   = '';
        $this->resetRiCategory();
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function render()
    {
        $notes = $this->open ? Note::whereIn('id', $this->noteIds)->orderBy('note')->get(['id', 'note', 'rubrica', 'lexp']) : collect();
        $last  = $this->open && $this->service_s
            ? Production::with('User:id,name')->whereIn('note_id', $this->noteIds)->where('service_id', $this->service_s)
                ->orderBy('created_at')->get()->keyBy('note_id')
            : collect();

        return view('livewire.construction.hiring.actions.go-waiting', [
            'notes'    => $notes,
            'last'     => $last,
            'services' => $this->open ? app(InternalReturnSettings::class)->destinationsFor(HiringInternalReturnOrigin::KEY) : collect(),
        ]);
    }
}
