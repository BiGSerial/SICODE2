<?php

namespace App\Services\Payment;

use App\Models\{City, Note};
use Illuminate\Database\Eloquent\Builder;

class NoteFilter
{
    private array $filters = [];

    /**
     * Filtro principal para montar a pilha de notas elegíveis.
     *
     * Regras (OR entre grupos):
     *  (A) WorkForm OK + Orders/Operations coerentes (liberações padrão)
     *  (B) Partials válidas (sem WorkForm)
     *  (C) FiveNote pendente para Medicao ou liberacao final
     *
     * Filtros adicionais:
     *  - busca simples ($search)
     *  - company / rubrica / region / regional / city: de `$explicitFilters` quando informado; senão de $_SESSION['filter'][$filterGroup]
     *
     * As relações são carregadas pelos componentes após a paginação para manter a lista leve.
     */
    public function filter(?string $search, string $filterGroup, ?array $explicitFilters = null): Builder
    {
        if ($explicitFilters !== null) {
            // Telas no padrão de listas operacionais (WithListFilters) passam a seleção direto, sem sessão.
            $this->filters = $explicitFilters;
        } else {
            // Carrega filtros de sessão se existirem
            if (\PHP_SESSION_ACTIVE !== session_status()) {
                if (!session()->isStarted()) {
                    session()->start();
                }
            }

            if (isset($_SESSION['filter'][$filterGroup]) && is_array($_SESSION['filter'][$filterGroup])) {
                $this->filters = $_SESSION['filter'][$filterGroup];
            }
        }

        $companyIds = $this->filters['company'] ?? null;
        $rubricas   = $this->filters['rubrica'] ?? null;
        $cityCodes  = $this->municipioFilterValues();

        $query = Note::query();

        // ======== GRUPOS PRINCIPAIS (OR) ========
        $query->where(function (Builder $root) use ($companyIds) {

            // (A) WorkForm válido + Orders/Operations coerentes
            $root->where(function (Builder $q) use ($companyIds) {
                $q->whereHas('WorkForms', function (Builder $wf) use ($companyIds) {
                    // padronizado: campo boolean "rejected"
                    $wf->where('rejected', false)
                       ->when($companyIds, function (Builder $qq) use ($companyIds) {
                           $qq->where(function (Builder $mix) use ($companyIds) {
                               $mix->whereIn('company_id', (array) $companyIds)
                                   ->orWhereNull('company_id');
                           });
                       })
                       ->whereHas('Orders', fn (Builder $ord) => $this->wherePaymentReadyOrder($ord));
                });
            })

            // (B) Partials válidas: Parcial e Informe Final são escopos diferentes, então a Parcial entra mesmo com Final ainda não pronto
            ->orWhere(function (Builder $q) use ($companyIds) {
                $q->whereHas('Partials', function (Builder $p) use ($companyIds) {
                    $p->where('deny', false)
                    ->where('allow', true)
                      ->where('supervision', true)
                      ->where('payment', false)
                      ->when($companyIds, function (Builder $qq) use ($companyIds) {
                          $qq->where(function (Builder $mix) use ($companyIds) {
                              $mix->whereIn('company_id', (array) $companyIds)
                                  ->orWhereNull('company_id');
                          });
                      });
                });
            })

            // (C) FiveNote pendente para criacao/despacho pela Medicao, ou ja fiscalizada para liberacao final
            ->orWhere(function (Builder $q) {
                $q->whereHas("FiveNotes", function (Builder $fn) {
                    $fn->where("is_archived", false)
                        ->where(function (Builder $state) {
                            $state->where(function (Builder $pending) {
                                // Mantém a regra da D5 pendente no próprio filtro. Assim a
                                // query de exportação não depende do scope dinâmico do model,
                                // que pode ser resolvido pelo builder errado em workers antigos.
                                $pending->where('is_archived', false)
                                    ->where('is_supervisioned', false)
                                    ->where('is_completed', false)
                                    ->where('returned', false)
                                    ->where('visible_partner', false)
                                    ->where('is_payed', false)
                                    ->whereNull('dispatch_at')
                                    ->whereDoesntHave('productions', fn (Builder $production) => $production
                                        ->whereHas('Service', fn (Builder $service) => $service->where('service', 'Pagamento')))
                                    ->where(function (Builder $ready) {
                                        $ready->whereHas("WorkReport.Orders", fn (Builder $ord) => $this->wherePaymentReadyOrder($ord))
                                            ->orWhere(function (Builder $legacy) {
                                                $legacy->whereNull("work_report_id")
                                                    ->whereHas("note.WorkForms", function (Builder $wf) {
                                                        $wf->where("rejected", false)
                                                            ->whereHas("Orders", fn (Builder $ord) => $this->wherePaymentReadyOrder($ord));
                                                    });
                                            });
                                    });
                            })
                            ->orWhere(function (Builder $released) {
                                $released->where("is_supervisioned", true)
                                    ->where("is_completed", true);
                            });
                        });
                });
            });
        });

        // ======== INFORME CANCELADO ========
        // Nota cujo informe foi cancelado não pode ser despachada: o informe não existe. Ela só fica na lista enquanto alguém ainda
        // tem a atividade aberta (aparece sinalizada, para ser finalizada por cancelamento). Informe ativo ou Parcial válida mantêm a Nota.
        $query->where(function (Builder $q) {
            $q->whereDoesntHave('WorkFormsAny', fn (Builder $wf) => $wf->where('canceled', true))
                ->orWhereHas('WorkForms')
                ->orWhereHas('Partials', fn (Builder $p) => $p->where('deny', false)->where('allow', true)->where('supervision', true)->where('payment', false))
                ->orWhereHas('Productions', fn (Builder $production) => $production->where('completed', false)
                    ->whereHas('Service', fn (Builder $service) => $service->where('service', 'Pagamento')));
        });

        // ======== BUSCA SIMPLES ========
        $query->when($search, function (Builder $q) use ($search) {
            $like = "%{$search}%";
            $q->where(function (Builder $qq) use ($like) {
                $qq->where('note', 'like', $like)
                   ->orWhereRelation('Orders', 'ordem', 'like', $like);
            });
        });

        // ======== FILTROS ADICIONAIS (rubrica / city) ========
        $query->when($rubricas, function (Builder $q) use ($rubricas) {
            $q->where(function (Builder $qq) use ($rubricas) {
                $qq->whereIn('rubrica', (array) $rubricas)
                   ->orWhereNull('rubrica');
            });
        });

        $this->whereCities($query, $cityCodes);

        return $query;
    }

    /**
     * Só o filtro geográfico (Região / Regional / Município) sobre uma consulta de notas. A Lista para pagamento aplica à parte,
     * depois de achar as notas candidatas sem ele: dentro dos whereHas do filtro, o OR sem índice deixava a consulta lenta.
     */
    public function applyLocation(Builder $query, array $filters): Builder
    {
        $this->filters = $filters;

        return $this->whereCities($query, $this->municipioFilterValues());
    }

    private function whereCities(Builder $query, array $cityCodes): Builder
    {
        return $query->when($cityCodes, function (Builder $q) use ($cityCodes) {
            $q->where(function (Builder $qq) use ($cityCodes) {
                $qq->whereIn('notes.nexp', $cityCodes)
                   ->orWhereIn('notes.lexp', $cityCodes)
                   ->orWhereNull('notes.lexp');
            });
        });
    }

    private function wherePaymentReadyOrder(Builder $ord): Builder
    {
        return app(WorkReportPaymentCandidateQuery::class)->whereEligibleOrder($ord);
    }

    private function municipioFilterValues(): array
    {
        $cities    = $this->filters['city'] ?? [];
        $regions   = $this->filters['region'] ?? [];
        $regionals = $this->filters['regional'] ?? [];

        if (empty($cities) && empty($regions) && empty($regionals)) {
            return [];
        }

        $query = City::query();

        if (!empty($cities)) {
            $query->whereIn('rdMunicipio', (array) $cities);
        }

        if (!empty($regions)) {
            $query->whereIn('regiao', (array) $regions);
        }

        if (!empty($regionals)) {
            $query->whereIn('baseConstrucao', (array) $regionals);
        }

        return $query->pluck('rdMunicipio')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
