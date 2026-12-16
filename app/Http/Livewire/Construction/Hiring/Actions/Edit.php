<?php

namespace App\Http\Livewire\Construction\Hiring\Actions;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{Company, File, User, Viability};
use App\Services\Files\FileStorageService;
use App\Services\Hiring\{HiringAccess, HiringException};
use App\Services\Viability\LogRehiring;
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Modal de edição/recontratação da Contratação (padrão `.ops-modal`, docs/PADRAO_LISTAS_OPERACIONAIS.md §11).
 * Aberto pelas telas "À contratar" (`edit_hiring`, um id) e "Obras contratadas" (`edit_hiring` e `edit_hiring_bulk`, lista
 * de ids). Ao salvar avisa a lista pai com `refresh_list` e `clear_selection` (emitUp).
 *
 * - Alterar destino: troca parceira e responsável da viabilidade ABERTA (não concluída). Concluída só por Recontratação.
 * - Recontratação (`newsend`): cria uma NOVA viabilidade (mesma nota/ordens/arquivos, prazo reiniciado) e deixa a
 *   original e o histórico intactos (`createNewViabilityFrom`). Toda alteração grava auditoria (`LogRehiring`).
 * Só age sobre viabilidades das listas da Contratação (`editableQuery`), nunca um id qualquer vindo do navegador.
 */
class Edit extends Component
{
    use ShowsErrorAlert;

    /** Modo individual */
    public ?Viability $viability = null;

    /** Modo bulk */
    public array $ids = [];

    public bool $isBulk = false;

    /** Selects */
    public $companies;

    public $users = [];

    /** Flags de edição */
    public bool $rehiring = false;

    public bool $newsend = false;

    /** Selecionados no form */
    public $user_s;

    public $companyS; // camelCase para hook updatedCompanyS

    protected $listeners = [
        'edit_hiring'      => 'editHiring',      // individual
        'edit_hiring_bulk' => 'editHiringBulk',  // massa
        'alter_viability',
    ];

    protected function rules(): array
    {
        return [
            'companyS' => ['required', 'exists:companies,id'],
            'user_s'   => ['required', 'exists:users,id'],
        ];
    }

    protected function messages(): array
    {
        return [
            'companyS.required' => 'Escolha a parceira.',
            'companyS.*'        => 'Parceira inválida.',
            'user_s.required'   => 'Escolha o responsável.',
            'user_s.*'          => 'Responsável inválido.',
        ];
    }

    public function mount()
    {
        $this->companies = Company::orderBy('name')->get(['id', 'name']);
        $this->users     = User::where('responsible', true)->select('id', 'name')->orderBy('name')->get();
    }

    public function updatedCompanyS($companyId)
    {
        $this->user_s = null;
        $this->users  = $this->responsiblesOf($companyId);
    }

    public function recontratar()
    {
        $this->rehiring = !$this->rehiring;
    }

    /** Viabilidades que o modal aceita: as das listas "À contratar" (aberta, não contratada) e "Obras contratadas" (contratada). */
    public static function editableQuery(): Builder
    {
        return Viability::query()->where(function ($q) {
            $q->where('viabilities.hired', true)
                ->orWhere(fn ($open) => $open->where('viabilities.completed', false)->where('viabilities.hired', false));
        });
    }

    public function editHiring($viability)
    {
        $this->resetForm();

        try {
            HiringAccess::assertCanWork(auth()->user());

            $id    = $viability instanceof Viability ? $viability->getKey() : (int) $viability;
            $found = self::editableQuery()->whereKey($id)->with(['Note', 'Engineer', 'Company'])->first();

            if (!$found) {
                throw HiringException::of(ErrorCode::HiringEditNotFound, 'Viabilidade não encontrada nas listas da Contratação. Atualize a tela.');
            }
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir a edição', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $this->isBulk    = false;
        $this->viability = $found;
        $this->companyS  = $found->company_id ?: '';
        $this->users     = $found->company_id ? $this->responsiblesOf($found->company_id, $found->engineer_id) : $this->users;
        $this->user_s    = $found->engineer_id ?: '';

        $this->dispatchBrowserEvent('showModal', ['id' => 'modal_edit_hiring']);
    }

    public function editHiringBulk(array $ids)
    {
        $this->resetForm();

        try {
            HiringAccess::assertCanWork(auth()->user());

            $ids = self::cleanIds($ids);

            if ($ids === []) {
                throw HiringException::of(ErrorCode::HiringEditNothingSelected, 'Nenhuma viabilidade selecionada.');
            }
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir a edição', ErrorCode::HiringUnexpected, ['component' => static::class]);

            return;
        }

        $this->isBulk    = true;
        $this->ids       = $ids;
        $this->viability = null;

        $this->dispatchBrowserEvent('showModal', ['id' => 'modal_edit_hiring']);
    }

    /** Texto da confirmação (SweetAlert2, `data-confirm` do botão salvar): de → para. Nomes escapados. */
    public function getConfirmHtmlProperty(): string
    {
        $newCompany = e(optional($this->companies->first(fn ($c) => (string) $c->id === (string) $this->companyS))->name ?? '—');
        $newUser    = e(optional(collect($this->users)->first(fn ($u) => (string) $u->id === (string) $this->user_s))->name ?? '—');
        $oldCompany = $this->isBulk ? '—' : e(optional($this->viability?->Company)->name ?? '—');
        $oldUser    = $this->isBulk ? '—' : e(optional($this->viability?->Engineer)->name ?? '—');

        $intro = $this->newsend
            ? 'Cria uma recontratação (novo envio, prazo reiniciado) mantendo o histórico anterior sem alterações.'
            : 'Aplica a nova parceira e o novo responsável à viabilidade aberta.';

        if ($this->isBulk) {
            $intro .= ' Vale para ' . count($this->ids) . ' viabilidade(s).';
        }

        return "<p>{$intro}</p><p><strong>Parceira:</strong> {$oldCompany} → {$newCompany}<br><strong>Responsável:</strong> {$oldUser} → {$newUser}</p>";
    }

    public function alter_viability()
    {
        $this->validate();

        try {
            HiringAccess::assertCanWork(auth()->user());

            if ($this->isBulk) {
                $this->alterBulk();

                return;
            }

            $this->alterOne();
        } catch (\Throwable $e) {
            $this->errorAlert(
                $e,
                $this->newsend ? 'Não foi possível recontratar' : 'Não foi possível alterar a viabilidade',
                ErrorCode::HiringUnexpected,
                ['component' => static::class, 'viability_id' => $this->viability?->id, 'ids' => $this->ids],
            );
        }
    }

    private function alterOne(): void
    {
        $current = $this->viability ? self::editableQuery()->whereKey($this->viability->getKey())->first() : null;

        if (!$current) {
            throw HiringException::of(ErrorCode::HiringEditNotFound, 'Viabilidade não encontrada nas listas da Contratação. Atualize a tela.');
        }

        // snapshot "antes"
        $before = $current->fresh();

        if ($this->newsend) {
            DB::transaction(function () use ($current, $before) {
                $newViability = $this->createNewViabilityFrom($current);

                LogRehiring::handle($before, $newViability->fresh(), [
                    'was_newsend'     => true,
                    'was_rehiring'    => (bool) $this->rehiring,
                    'new_engineer_id' => $this->user_s,
                    'new_company_id'  => $this->companyS,
                    'meta'            => [
                        'source_viability_id' => $before->id,
                    ],
                ]);
            });

            $this->done('Viabilidade reenviada como NOVA com sucesso!');

            return;
        }

        if ($current->completed || $this->rehiring) {
            throw HiringException::of(ErrorCode::HiringEditCompletedNeedsRehire, 'Esta viabilidade já foi concluída: para mudar a parceira ou o responsável, escolha "Recontratação".');
        }

        DB::transaction(function () use ($current, $before) {
            $current->update([
                'engineer_id' => $this->user_s,
                'company_id'  => $this->companyS,
            ]);

            LogRehiring::handle($before, $current->fresh(), [
                'was_newsend'     => false,
                'was_rehiring'    => (bool) $this->rehiring,
                'new_engineer_id' => $this->user_s,
                'new_company_id'  => $this->companyS,
            ]);
        });

        $this->done('Alterado com sucesso!');
    }

    protected function alterBulk(): void
    {
        if (empty($this->ids)) {
            throw HiringException::of(ErrorCode::HiringEditNothingSelected, 'Nenhuma viabilidade selecionada.');
        }

        $viabs = self::editableQuery()->whereIn('viabilities.id', $this->ids)->get();

        if ($viabs->isEmpty()) {
            throw HiringException::of(ErrorCode::HiringEditNotFound, 'As viabilidades selecionadas não estão mais nas listas da Contratação. Atualize a tela.');
        }

        $skipped = 0;

        $changed = DB::transaction(function () use ($viabs, &$skipped) {
            $changed = 0;

            foreach ($viabs as $viab) {
                $before = $viab->fresh();

                if ($this->newsend) {
                    $newViability = $this->createNewViabilityFrom($viab);

                    LogRehiring::handle($before, $newViability->fresh(), [
                        'was_newsend'     => true,
                        'was_rehiring'    => (bool) $this->rehiring,
                        'new_engineer_id' => $this->user_s,
                        'new_company_id'  => $this->companyS,
                        'meta'            => [
                            'source_viability_id' => $before->id,
                        ],
                    ]);

                    $changed++;

                    continue;
                }

                if (!$viab->completed && !$this->rehiring) {
                    $viab->update([
                        'engineer_id' => $this->user_s,
                        'company_id'  => $this->companyS,
                    ]);

                    LogRehiring::handle($before, $viab->fresh(), [
                        'was_newsend'     => false,
                        'was_rehiring'    => (bool) $this->rehiring,
                        'new_engineer_id' => $this->user_s,
                        'new_company_id'  => $this->companyS,
                    ]);

                    $changed++;

                    continue;
                }

                $skipped++;
            }

            return $changed;
        });

        if ($changed === 0) {
            throw HiringException::of(ErrorCode::HiringEditCompletedNeedsRehire, 'Todas as viabilidades selecionadas já foram concluídas: para mudar a parceira ou o responsável, escolha "Recontratação".');
        }

        $msg = $this->newsend
            ? 'Viabilidades reenviadas como NOVAS com sucesso!'
            : 'Viabilidades alteradas com sucesso!';

        if ($skipped > 0) {
            $msg .= " {$skipped} já concluída(s) ficaram sem alteração (use Recontratação).";
        }

        $this->done($msg);
    }

    protected function createNewViabilityFrom(Viability $source): Viability
    {
        $newViability = Viability::create($this->payloadNewSend($source));

        $orderIds = $source->Orders()->pluck('orders.id')->all();

        if (empty($orderIds) && $source->order_id) {
            $orderIds = [$source->order_id];
        }

        if (!empty($orderIds)) {
            $newViability->Orders()->sync($orderIds);
        }

        $fileIds = $source->Files()->pluck('files.id')->all();

        if (!empty($fileIds)) {
            $newViability->Files()->sync($fileIds);
        }

        return $newViability;
    }

    protected function payloadNewSend(Viability $source): array
    {
        return [
            'order_id'        => $source->order_id,
            'note_id'         => $source->note_id,
            'user_id'         => auth()->id(),
            'engineer_id'     => $this->user_s,
            'company_id'      => $this->companyS,
            'rehired'         => $this->rehiring,
            'sended_at'       => now(),
            'hired'           => true,
            'hired_at'        => now(),
            'tacit'           => false,
            'approved'        => false,
            'rejected'        => false,
            'completed'       => false,
            'canceled'        => false,
            'engineer'        => false,
            'status'          => 1,
            'init_at'         => null,
            'tacit_at'        => null,
            'completed_at'    => null,
            'engineer_at'     => null,
            'replica'         => false,
            'treplica'        => false,
            'inActivity'      => false,
            'returned_at'     => null,
            'visible_partner' => false,
            'value'           => $source->value,
        ];
    }

    /** Baixa um arquivo da nota da viabilidade aberta no modal (nunca um id qualquer). */
    public function downloadFile($id)
    {
        if (!$this->viability) {
            return;
        }

        $file = File::query()->whereKey((int) $id)->where('note_id', $this->viability->note_id)->first();

        if ($file) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        }
    }

    private function done(string $message): void
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $message,
            'timer'    => 5000,
        ]);

        $this->closeAll();
        $this->emitUp('refresh_list');
        $this->emitUp('clear_selection');
    }

    /** Responsáveis da parceira (mantém o atual na lista, para o select não ficar vazio quando ele não está no vínculo). */
    private function responsiblesOf($companyId, $keepUserId = null)
    {
        return User::query()
            ->where(function ($q) use ($companyId, $keepUserId) {
                $q->where(fn ($r) => $r->where('users.responsible', true)
                    ->whereHas('Companies', fn ($c) => $c->where('companies.id', $companyId)))
                    ->when($keepUserId, fn ($k) => $k->orWhere('users.id', $keepUserId));
            })
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
    }

    /** @return array<int, int> */
    private static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0, $ids),
            fn (int $id) => $id > 0,
        )));
    }

    protected function closeAll(): void
    {
        $this->dispatchBrowserEvent('hideModal');
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetErrorBag();
        $this->resetValidation();

        $this->viability = null;
        $this->user_s    = null;
        $this->companyS  = null;
        $this->rehiring  = false;
        $this->newsend   = false;

        $this->ids    = [];
        $this->isBulk = false;
    }

    public function render()
    {
        return view('livewire.construction.hiring.actions.edit');
    }
}
