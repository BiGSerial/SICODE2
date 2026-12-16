<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Helpers\SelectOptions;
use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Note, Production, Service};
use App\Services\Hiring\HiringReturnService;
use App\Support\Errors\ErrorCode;
use Livewire\Component;

/**
 * Modal "Retorno interno" da Lista de Contratação: manda as obras marcadas para RI num serviço. Aberto por estado (`getNotes`, ids de
 * Nota); regra em `HiringReturnService::open`. As obras passam a aparecer em "Aguardando retorno interno".
 */
class GoWaiting extends Component
{
    use ShowsErrorAlert;

    public bool $open = false;

    /** @var array<int, int> */
    public array $noteIds = [];

    public $service_s = '';

    public $category = '';

    public $comment = '';

    protected $listeners = [
        'getNotes',
        'closeAll' => 'close',
    ];

    protected $rules = [
        'service_s' => 'required',
        'category'  => 'required',
        'comment'   => 'required|min:10',
    ];

    protected $messages = [
        'service_s.required' => 'Escolha o serviço que vai resolver o retorno.',
        'category.required'  => 'Escolha o motivo.',
        'comment.required'   => 'Descreva o que precisa ser resolvido.',
        'comment.min'        => 'A mensagem precisa de pelo menos 10 caracteres.',
    ];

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
            $result = app(HiringReturnService::class)->open($this->noteIds, (string) $this->service_s, (string) $this->category, (string) $this->comment, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir o retorno interno', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $created = count($result['created']);
        $html    = $created === 1 ? '1 obra foi para retorno interno.' : "{$created} obras foram para retorno interno.";

        if ($result['linked']) {
            $html .= '<br><br>Já tinham retorno interno aberto neste serviço; a Contratação passou a acompanhá-lo: <strong>' . e(implode(', ', $result['linked'])) . '</strong>.';
            $created += count($result['linked']);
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
        $this->category  = '';
        $this->comment   = '';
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
            'notes'      => $notes,
            'last'       => $last,
            'services'   => $this->open ? Service::where('canReturn', true)->orderBy('service')->get(['uuid', 'service']) : collect(),
            'categories' => $this->open ? SelectOptions::getReclaimsOptions() : [],
        ]);
    }
}
