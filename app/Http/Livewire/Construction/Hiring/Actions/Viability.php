<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, File, Note, Order, User, Viability as ModelsViability};
use App\Services\Files\FileUploadService;
use App\Services\Hiring\{HiringAccess, HiringException, HiringListQuery};
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\{Component, WithFileUploads};

/**
 * Modal "Enviar para viabilidade" da Lista de Contratação (padrão `.ops-modal`, docs/PADRAO_LISTAS_OPERACIONAIS.md §11).
 * Aberto pela lista com `getNotes($ids)` (ids de Notas); o estado guarda só ids e escolhas, as notas são lidas a cada
 * requisição. Cada envio confere de novo se a obra ainda está disponível (sem viabilidade e sem retorno interno aberto).
 *
 * Regra de gravação (a mesma de sempre): uma viabilidade por nota com empreiteira e responsável escolhidos; "Reter" grava
 * status 16, sem data de envio e visível só para a parceira (`visible_partner`); senão status 1 com envio agora;
 * "Contratar" marca `hired`/`hired_at`. Vincula as ordens abertas (fora ENT/ENC) e grava a soma do MOA aberto como valor
 * (vazio quando zero). Projetos anexados viram arquivos da nota (`PROJETO_DESE_{nota}_Fnn-tt_Rev-n`) ligados à viabilidade.
 */
class Viability extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public const MIMES = 'xlsx,xls,ods,ots,doc,docx,odt,ott,pdf,jpg,jpeg,png,webp,gif,bmp,tiff';

    public bool $open = false;

    /** @var array<int, int> */
    public array $noteIds = [];

    public $company_id = '';

    public $responsible_id = '';

    /** Escolhas por nota: `[noteId => ['contratar' => bool, 'reter' => bool]]`. */
    public array $choices = [];

    /** Projetos anexados por nota: `[noteId => [TemporaryUploadedFile, ...]]`. */
    public array $uploads = [];

    protected $listeners = [
        'getNotes',
        'closeAll',
    ];

    protected function rules(): array
    {
        return [
            'company_id'     => ['required', Rule::in($this->companies()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'responsible_id' => ['required', Rule::in($this->responsibles()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'uploads.*.*'    => 'file|max:10240|mimes:' . self::MIMES,
        ];
    }

    protected $messages = [
        'company_id.required'     => 'Selecione a empreiteira.',
        'company_id.in'           => 'Empreiteira sem contrato de obra.',
        'responsible_id.required' => 'Selecione o responsável.',
        'responsible_id.in'       => 'O responsável precisa ser da empreiteira escolhida.',
        'uploads.*.*.file'        => 'O anexo deve ser um arquivo.',
        'uploads.*.*.max'         => 'Cada arquivo pode ter no máximo 10 MB.',
        'uploads.*.*.mimes'       => 'Tipos aceitos: ' . self::MIMES . '.',
    ];

    // ---------- Dados lidos por requisição ----------

    /** Empreiteiras com contrato de obra (e algum contrato que não é de serviço), como na tela antiga. */
    public function companies()
    {
        return Company::whereRelation('contracts', 'construction', true)
            ->whereRelation('contracts', 'service', false)
            ->select('id', 'name')->orderBy('name')->get();
    }

    /** Responsáveis (usuários marcados como Responsável) da empreiteira escolhida. */
    public function responsibles()
    {
        if (!$this->company_id) {
            return collect();
        }

        return User::whereHas('companies', fn ($q) => $q->where('companies.id', trim((string) $this->company_id)))
            ->where('responsible', true)
            ->select('id', 'name')->orderBy('name')->get();
    }

    private function notes()
    {
        if (!$this->noteIds) {
            return collect();
        }

        return Note::whereIn('id', $this->noteIds)
            ->with([
                'files'  => fn ($q) => $q->where('file_name', 'like', 'PROJETO%'),
                'orders' => fn ($q) => $q->where('statusSist', 'not like', 'ENC%')->where('statusSist', 'not like', 'ENT%'),
            ])
            ->orderBy('note')
            ->get();
    }

    // ---------- Abrir / fechar ----------

    /** @param array<int, mixed> $notesId ids de Notas vindos da lista */
    public function getNotes($notesId): void
    {
        $this->reset(['noteIds', 'choices', 'uploads', 'company_id', 'responsible_id']);
        $this->resetValidation();

        try {
            HiringAccess::assertCanWork(auth()->user());
            $ids = $this->sendableOrFail(HiringListQuery::cleanIds((array) $notesId));
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível enviar para a viabilidade', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $this->noteIds = $ids;

        foreach ($ids as $id) {
            $this->choices[$id] = ['contratar' => false, 'reter' => false];
        }

        $this->open = true;
    }

    /**
     * Só segue nota que a Lista de Contratação ainda oferece para ação (recorte mais amplo, "todos os centros": sem
     * viabilidade nenhuma, sem RI em espera aberto e com ordem aberta).
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function sendableOrFail(array $ids): array
    {
        if (!$ids) {
            throw HiringException::of(ErrorCode::HiringListOutOfList, 'Nenhuma obra válida para enviar à viabilidade. Atualize a lista e marque de novo.');
        }

        $ok = app(HiringListQuery::class)->actionableIds($ids, true);

        if (count($ok) !== count($ids)) {
            $refused = Note::whereIn('id', array_diff($ids, $ok))->orderBy('note')->limit(10)->pluck('note')->implode(', ');

            throw HiringException::of(
                ErrorCode::HiringListOutOfList,
                'Obra(s) já em viabilidade, em retorno interno ou fora da Lista de Contratação: ' . ($refused !== '' ? $refused : 'registro inexistente') . '. Atualize a tela.',
            );
        }

        return $ok;
    }

    public function updatedCompanyId(): void
    {
        $this->responsible_id = '';
        $this->resetValidation('responsible_id');
    }

    public function removeViability($noteId): void
    {
        $noteId        = (int) $noteId;
        $this->noteIds = array_values(array_filter($this->noteIds, fn ($id) => $id !== $noteId));
        unset($this->choices[$noteId], $this->uploads[$noteId]);

        if (!$this->noteIds) {
            $this->closeAll();
        }
    }

    public function removeNoteUpload($noteId, $index): void
    {
        if (isset($this->uploads[$noteId][$index])) {
            unset($this->uploads[$noteId][$index]);
            $this->uploads[$noteId] = array_values($this->uploads[$noteId]);
        }
    }

    public function closeAll(): void
    {
        $this->reset(['open', 'noteIds', 'choices', 'uploads', 'company_id', 'responsible_id']);
        $this->resetErrorBag();
        $this->resetValidation();

        $this->emitUp('closeAll');
    }

    // ---------- Enviar ----------

    /** Botão "Enviar" (confirmado no navegador por SweetAlert2): valida, confere a lista de novo e grava. */
    public function toViability(): void
    {
        $this->validate();

        try {
            $count = $this->goViability();
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível enviar para a viabilidade', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Viabilidade enviada',
            'html'     => $count === 1 ? '1 obra enviada para a viabilidade.' : "{$count} obras enviadas para a viabilidade.",
            'timer'    => 5000,
        ]);

        $this->closeAll();
        $this->emitTo('construction.hiring.main', 'refresh_list');
    }

    /** Grava as viabilidades numa transação (tudo ou nada). Devolve quantas obras foram enviadas. */
    private function goViability(): int
    {
        HiringAccess::assertCanWork(auth()->user());

        $ids = $this->sendableOrFail(HiringListQuery::cleanIds($this->noteIds));

        return DB::transaction(function () use ($ids) {
            $notes = Note::whereIn('id', $ids)->get()->keyBy('id');

            foreach ($ids as $noteId) {
                $note   = $notes[$noteId];
                $choice = $this->choices[$noteId] ?? ['contratar' => false, 'reter' => false];
                $retain = (bool) ($choice['reter'] ?? false);
                $hire   = (bool) ($choice['contratar'] ?? false);

                $orders = Order::where('statusSist', 'NOT LIKE', 'ENC%')
                    ->where('statusSist', 'NOT LIKE', 'ENT%')
                    ->where('note_id', $noteId)
                    ->get();

                if ($orders->isEmpty()) {
                    throw HiringException::of(ErrorCode::HiringViabilityNoOpenOrder, "A nota {$note->note} não tem ordem aberta para a viabilidade. Nada foi enviado.");
                }

                $viability = ModelsViability::create([
                    'note_id'         => $noteId,
                    'user_id'         => auth()->id(),
                    'company_id'      => $this->company_id,
                    'engineer_id'     => $this->responsible_id,
                    'sended_at'       => $retain ? null : date('Y-m-d H:i:s'),
                    'visible_partner' => $retain,
                    'hired'           => $hire,
                    'hired_at'        => $hire ? date('Y-m-d H:i:s') : null,
                    'status'          => $retain ? 16 : 1,
                ]);

                $sum = 0.0;

                foreach ($orders as $order) {
                    $sum += (float) $order->moaberto;
                    $viability->orders()->syncWithoutDetaching([$order->id]);
                }

                $viability->value = $sum > 0.0 ? $sum : null;
                $viability->save();

                $files = array_values($this->uploads[$noteId] ?? []);

                foreach ($files as $index => $file) {
                    $newName = 'PROJETO_DESE_' . $note->note . '_F' . str_pad($index + 1, 2, '0', STR_PAD_LEFT) . '-' . str_pad(count($files), 2, '0', STR_PAD_LEFT);
                    $rev     = File::where('file_name', 'like', $newName . '%')->count();

                    $created = app(FileUploadService::class)->create(
                        $file,
                        $note,
                        '/arquivos/PROJETO',
                        $newName . '_Rev-' . $rev,
                        $file->extension(),
                        [
                            'service_id' => null,
                            'suspicious' => false,
                        ],
                    );

                    // Mantém rastreabilidade do anexo pela origem da viabilidade
                    $viability->files()->syncWithoutDetaching([$created->id]);
                }
            }

            return count($ids);
        });
    }

    public function render()
    {
        $companies    = $this->open ? $this->companies() : collect();
        $responsibles = $this->open ? $this->responsibles() : collect();

        return view('livewire.construction.hiring.actions.viability', [
            'notes'           => $this->open ? $this->notes() : collect(),
            'companies'       => $companies,
            'responsibles'    => $responsibles,
            'companyName'     => (string) ($companies->first(fn ($c) => (string) $c->id === (string) $this->company_id)?->name ?? ''),
            'responsibleName' => (string) ($responsibles->first(fn ($u) => (string) $u->id === (string) $this->responsible_id)?->name ?? ''),
        ]);
    }
}
