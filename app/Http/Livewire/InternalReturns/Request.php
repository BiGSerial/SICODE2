<?php

namespace App\Http\Livewire\InternalReturns;

use App\Http\Livewire\Concerns\{PicksInternalReturnCategory, ShowsErrorAlert};
use App\Models\Production;
use App\Services\Ads\AdsComparisonService;
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\Production\ActivityInternalReturns;
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithFileUploads};
use Throwable;

/**
 * Modal "Abrir RI" de qualquer atividade (global, no layout): a lista da atividade abre por `$dispatchTo('internal-returns.request',
 * 'openRequestRi', productionId)`, com `<x-ri.row-actions>`. Só oferece as atividades ligadas no configurador; ao abrir, a atividade de
 * quem pediu fica pausada esperando o RI (ActivityInternalReturnOrigin).
 */
class Request extends Component
{
    use PicksInternalReturnCategory;
    use ShowsErrorAlert;
    use WithFileUploads;

    protected $listeners = ['openRequestRi' => 'open'];

    public ?int $productionId = null;

    /** Atividade (uuid) que vai corrigir; o trait das categorias lê daqui. */
    public string $service_s = '';

    public string $message = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public $attachments = [];

    /** Correção da ADS pedida pela Medição: [partner, fiscal] (ids das leituras). Gravada só quando o RI é aberto. */
    public array $adsCorrection = [];

    /**
     * `$message`/`$folder`: texto e destino já sugeridos (ex.: "Pedir correção ao fiscal" da comparação da ADS na Medição, com as
     * linhas divergentes). Quem pede ainda revisa e confirma; destino fora dos ligados no configurador é ignorado.
     */
    public function open(int $productionId, ?string $message = null, ?string $folder = null, array $adsCorrection = []): void
    {
        $this->reset(['message', 'attachments', 'service_s', 'adsCorrection']);
        $this->resetRiCategory();
        $this->resetErrorBag();

        if (!$production = $this->production($productionId)) {
            $this->errorAlert('A atividade precisa estar com você, aberta e sem pausa, e ter para quem devolver.', 'Não foi possível abrir o RI');

            return;
        }

        $this->productionId = $productionId;
        $targets            = $this->activity()->targets($production->Service?->folder);
        $this->service_s    = $targets->count() === 1 ? (string) $targets->first()->uuid : '';

        if ($folder && ($suggested = $targets->firstWhere('folder', $folder))) {
            $this->service_s = (string) $suggested->uuid;
        }

        $this->message       = mb_substr((string) $message, 0, 5000);
        $this->adsCorrection = array_map('intval', array_intersect_key($adsCorrection, array_flip(['partner', 'fiscal'])));
    }

    public function close(): void
    {
        $this->productionId  = null;
        $this->adsCorrection = [];
    }

    public function submit(): void
    {
        $this->validate(
            ['service_s' => 'required', 'message' => 'required|string|max:5000', 'attachments.*' => 'file|max:51200'] + $this->riCategoryRules(),
            ['service_s.required' => 'Escolha para quem devolver.', 'message.required' => 'Descreva o que precisa ser corrigido.'] + $this->riCategoryMessages()
        );

        if ($this->riNeedsFile() && empty($this->attachments)) {
            $this->addError('attachments', 'Esta subcategoria exige anexo.');

            return;
        }

        $production = $this->productionId ? $this->production($this->productionId) : null;
        $target     = $production ? $this->activity()->targets($production->Service->folder)->firstWhere('uuid', $this->service_s) : null;

        if (!$target) {
            $this->close();
            $this->errorAlert('A atividade mudou enquanto o pedido estava aberto. Atualize a lista e tente de novo.', 'Não foi possível abrir o RI');

            return;
        }

        $origin = $this->activity()->originFor($production->Service->folder);

        try {
            [$category, $subcategory] = $this->riClassification();

            DB::transaction(function () use ($production, $origin, $category, $subcategory) {
                $ref = app(InternalReturns::class)->request(new RequestData(
                    noteId: (int) $production->note_id,
                    originKey: $origin->key(),
                    requestedBy: (string) auth()->id(),
                    destinationServiceId: $this->service_s,
                    message: $this->message,
                    category: $category,
                    subcategoryId: $subcategory,
                    originSubject: $production,
                    originProductionId: $production->id,
                    attachments: array_values($this->attachments ?: []),
                ));

                $origin->pause($production, $ref, $this->message, auth()->user());

                // Correção da ADS (docs/ads/COMPONENTES_ADS.md): a decisão da Medição nasce com o RI, nunca sem ele.
                if (count($this->adsCorrection) === 2) {
                    app(AdsComparisonService::class)->requestCorrection($this->adsCorrection['partner'], $this->adsCorrection['fiscal'], auth()->user(), $production->id, $ref->id);
                }
            });
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível abrir o RI', ErrorCode::InternalReturnUnexpected, ['production_id' => $production->id]);

            return;
        }

        $this->close();
        $this->emit('refresh_list');
        $this->emit('refresh_accomany');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center', 'icon' => 'success', 'title' => 'RI aberto para ' . e($target->service),
            'html'     => 'A sua atividade fica pausada até o RI ser entregue e você validar; esse tempo conta como parada.', 'timer' => 4000,
        ]);
    }

    private function activity(): ActivityInternalReturns
    {
        return app(ActivityInternalReturns::class);
    }

    private function production(int $id): ?Production
    {
        return $this->activity()->requestable($id, (string) auth()->id());
    }

    public function render()
    {
        $production = $this->productionId ? Production::query()->with('Note:id,note', 'Service')->find($this->productionId) : null;

        return view('livewire.internal-returns.request', [
            'production' => $production,
            'targets'    => $production ? $this->activity()->targets($production->Service?->folder) : collect(),
        ]);
    }
}
