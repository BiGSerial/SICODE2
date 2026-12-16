<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, User};
use App\Services\Hiring\{HiringReturnQuery, HiringReturnService};
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithFileUploads};

/**
 * Modal "Enviar para viabilidade" de "Aguardando retorno interno" (Contratação): manda para a viabilidade as obras de RIs da espera
 * já resolvidos. Aberto por estado (`openForReturns`, ids de RI); regra em `HiringReturnService::viabilize`.
 */
class Waitinghiring extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public bool $open = false;

    public $company_id = '';

    public $responsible_id = '';

    /** [reclaimId => ['contratar' => bool, 'reter' => bool]] */
    public array $items = [];

    /** [reclaimId => UploadedFile[]] — projeto para obra sem arquivo de projeto. */
    public array $uploads = [];

    protected $listeners = [
        'openForReturns',
        'closeAll' => 'close',
    ];

    protected function rules(): array
    {
        return [
            'company_id'     => 'required|exists:companies,id',
            'responsible_id' => 'required|exists:users,id',
            'uploads.*.*'    => 'file|max:10240|mimes:xlsx,xls,ods,ots,doc,docx,odt,ott,pdf,jpg,jpeg,png,webp,gif,bmp,tiff',
        ];
    }

    protected $messages = [
        'company_id.required'     => 'Escolha a empreiteira.',
        'company_id.exists'       => 'Empreiteira inválida.',
        'responsible_id.required' => 'Escolha o responsável.',
        'responsible_id.exists'   => 'Responsável inválido.',
        'uploads.*.*.max'         => 'Cada arquivo pode ter no máximo 10 MB.',
        'uploads.*.*.mimes'       => 'Formato não aceito: use planilha, documento, PDF ou imagem.',
    ];

    /** @param array<int, int|string> $reclaimIds */
    public function openForReturns(array $reclaimIds): void
    {
        $this->resetForm();

        foreach (array_unique(array_map('intval', $reclaimIds)) as $id) {
            $this->items[$id] = ['contratar' => false, 'reter' => false];
        }

        $this->open = $this->items !== [];
    }

    public function updatedCompanyId(): void
    {
        $this->responsible_id = '';
    }

    public function removeItem(int $id): void
    {
        unset($this->items[$id], $this->uploads[$id]);

        if (!$this->items) {
            $this->close();
        }
    }

    public function send(): void
    {
        $this->validate();

        if (!User::where('id', $this->responsible_id)->where('responsible', true)
            ->whereHas('Companies', fn ($q) => $q->where('companies.id', $this->company_id))->exists()) {
            $this->addError('responsible_id', 'O responsável não é da empreiteira escolhida.');

            return;
        }

        $payload = [];

        foreach ($this->items as $id => $item) {
            $payload[$id] = ['contratar' => !empty($item['contratar']), 'reter' => !empty($item['reter']), 'files' => $this->uploads[$id] ?? []];
        }

        try {
            $count = app(HiringReturnService::class)->viabilize($payload, (string) $this->company_id, (string) $this->responsible_id, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível enviar para a viabilidade', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Enviado para a viabilidade',
            'html'     => $count === 1 ? '1 obra seguiu para a viabilidade.' : "{$count} obras seguiram para a viabilidade.",
            'timer'    => 5000,
        ]);

        $this->close();
        $this->emitTo('construction.hiring.waiting', 'refresh_list');
    }

    public function close(): void
    {
        $this->resetForm();
        $this->open = false;
    }

    private function resetForm(): void
    {
        $this->items          = [];
        $this->uploads        = [];
        $this->company_id     = '';
        $this->responsible_id = '';
        $this->resetErrorBag();
        $this->resetValidation();
    }

    public function render()
    {
        $reclaims = $this->open
            ? app(HiringReturnQuery::class)->query(['ids' => array_keys($this->items)])
                ->with(['Note:id,note,rubrica,lexp', 'Note.Orders' => fn ($q) => $q->select('id', 'note_id', 'ordem')
                    ->where('statusSist', 'not like', 'ENC%')->where('statusSist', 'not like', 'ENT%'),
                    'Note.Files' => fn ($q) => $q->select('id', 'note_id', 'file_name')->where('file_name', 'like', 'PROJETO%'), 'Service:uuid,service'])
                ->get()->keyBy('id')
            : collect();

        return view('livewire.construction.hiring.actions.waitinghiring', [
            'reclaims'     => $reclaims,
            'companies'    => $this->open ? Company::whereRelation('contracts', 'construction', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'responsibles' => $this->open && $this->company_id
                ? User::where('responsible', true)->whereHas('Companies', fn ($q) => $q->where('companies.id', $this->company_id))->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }
}
