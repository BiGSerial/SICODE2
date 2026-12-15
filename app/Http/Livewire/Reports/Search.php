<?php

namespace App\Http\Livewire\Reports;

use App\Models\{File, HistoricNote, Note};
use App\Services\Notes\OvStatusHistoryService;
use Livewire\Component;

class Search extends Component
{
    public $search = '';

    public $selectedFiles = [];

    public $historico = null;

    public $openServiceId = null;

    public bool $hasProtestOverview = false;

    /** Nota/OV encontrada (id); o model vem de `getListsProperty()`. */
    public $noteId = null;

    /** Seções já carregadas: ['files' => true, 'production' => true, ...]. */
    public array $loaded = [];

    protected $queryString = [
        'search' => ['except' => '', 'as' => 's'],
    ];

    protected $listeners = [
        'update_list' => '$refresh',
        'setOpenService',
    ];

    public function setOpenService($serviceId)
    {
        $this->openServiceId = $serviceId;
    }

    /** Seções da ficha carregadas sob demanda, na ordem em que aparecem (uma requisição cada; o esqueleto cobre o que falta). */
    public const SECTIONS = ['files', 'production', 'viabilities', 'informes'];

    /** Nota/OV montada nesta requisição (memo); `lists` é calculada de `noteId` + `loaded`, nunca persistida. */
    private $noteMemo = false;

    /**
     * Acha a Nota/OV e carrega só o essencial (dados da nota, D5, ordens, protestos, cancelamentos).
     * O resto vem por `loadSection()`, uma seção por vez, enquanto a view mostra o esqueleto de cada uma.
     */
    public function findNote()
    {
        $term = trim($this->search);

        $this->noteMemo = false;
        $this->loaded   = [];
        $this->noteId   = Note::query()
            ->where(function ($q) use ($term) {
                $q->where('note', $term)
                  ->orWhereHas('Orders', fn ($qq) => $qq->where('ordem', $term))
                  ->orWhereHas('FiveNote', fn ($qq) => $qq->where('note_d5', $term))
                  ->orWhereHas('FiveNotes', fn ($qq) => $qq->where('note_d5', $term));
            })
            ->value('id');

        // reset de estados voláteis
        $this->hasProtestOverview = $this->noteId ? $this->lists->Protests->isNotEmpty() : false;
        $this->historico          = null;   // só carrega se clicarem
        $this->openServiceId      = null;
        $this->selectedFiles      = [];
    }

    /** Carrega uma seção da ficha (chamada pelo `wire:init` do esqueleto, em sequência). */
    public function loadSection(string $section): void
    {
        if (!$this->noteId || !in_array($section, self::SECTIONS, true) || ($this->loaded[$section] ?? false)) {
            return;
        }

        $this->loaded[$section] = true;
        $this->noteMemo         = false;
    }

    /** A Nota/OV com as seções já carregadas, cada relação com a sua restrição (montada uma vez por requisição). */
    public function getListsProperty(): ?Note
    {
        if ($this->noteMemo !== false) {
            return $this->noteMemo;
        }

        $note = $this->noteId ? Note::query()->with($this->relationsFor('base'))->find($this->noteId) : null;

        if ($note) {
            // Sem a seção carregada, `Files` fica vazia (nunca lazy-load): a view mostra o esqueleto no lugar.
            $note->setRelation('Files', collect());

            foreach (self::SECTIONS as $section) {
                if (!($this->loaded[$section] ?? false)) {
                    continue;
                }

                $section === 'files' ? $this->attachFiles($note) : $note->load($this->relationsFor($section));
            }
        }

        return $this->noteMemo = $note;
    }

    /** @return array<string, mixed> relações (com restrições) de cada seção. */
    private function relationsFor(string $section): array
    {
        return match ($section) {
            'base' => [
                // Região e Regional da nota (cards da ficha), pelo município
                'City:id,rdMunicipio,regiao,regional',
                // D5
                'FiveNote' => function ($q) {
                    $q->with([
                        'productions.Service:id,uuid,service',
                        'productions.User:id,name,email',
                    ])->select([
                        'id',
                        'note_id',
                        'note_d5',
                        'visible_partner',
                        'is_completed',
                        'is_payed',
                        'is_archived',
                        'is_supervisioned',
                        'completed_at',
                    ]);
                },
                'LegacyFiveNote' => function ($q) {
                    $q->with([
                        'productions.Service:id,uuid,service',
                        'productions.User:id,name,email',
                    ])->select([
                        'id',
                        'note_id',
                        'work_report_id',
                        'note_d5',
                        'visible_partner',
                        'is_completed',
                        'is_payed',
                        'is_archived',
                        'is_supervisioned',
                        'completed_at',
                    ]);
                },

                // Todas as D5 da Nota/OV, incluindo as vinculadas diretamente a informes.
                "FiveNotes" => function ($q) {
                    $q->with([
                        "productions.Service:id,uuid,service",
                        "productions.WorkReportFlowProductions" => fn ($flow) => $flow
                            ->where("is_current", true)
                            ->with("WorkReport:id,selected_final_scopes,current_status_label,current_status_class"),
                        "WorkReport:id,selected_final_scopes,current_status_label,current_status_class",
                    ])->select([
                        "id", "note_id", "work_report_id", "note_d5", "visible_partner",
                        "is_completed", "is_payed", "is_archived", "is_supervisioned", "completed_at",
                    ]);
                },

                // Ordens + Operações
                'Orders:id,note_id,ordem,statusSist',
                'Orders.Operations:id,order_id,operacao,descOperacao,status,cenTrab,inicioPlanejado,fimPlanejado,inicioReal,fimReal',

                // Protestos
                'Protests:id,nota,tipoNota',

                // Cancelamentos
                'CancellationRequests' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                    ])->select([
                        'id', 'note_id', 'scope', 'status', 'closed_at', 'created_at',
                    ]);
                },

            ],
            'production' => [
                // Projeto (Productions)
                'Productions' => function ($q) {
                    $q->where('rejected', false)
                      ->with([
                          'Service:id,uuid,service',
                          'User:id,name,email,avatar,deleted_at',
                          'Company:id,name',
                          'WorkReportFlowProductions:id,work_report_id,production_id,stage,final_scope,is_current',
                          'partialInforms:id',
                      ])
                      ->select([
                          'id', 'note_id', 'service_id', 'user_id', 'company_id',
                          'status', 'status_note', 'dispatch_at', 'att_at', 'completed_at',
                          'stopped', 'manual', 'confirmed', 'd5', 'dfive', 'partial',
                      ]);
                },

            ],
            'viabilities' => [
                // Contratação (Viabilities)
                'Viabilities' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Orders.Operations:id,order_id,operacao,status',
                        'User:id,name,email',
                        'Engineer:id,name,email',
                        'Company:id,name',
                        'Form:id,viability_id,user_id,reason,description,changes,responsible,rejected,approved,historic,created_at,updated_at',
                        'Form.User:id,name,email',
                        'Form.Files:id,file_name,original_name,path,disk,mime,size,sha256,noexists,ext,user_id,created_at,updated_at',
                        'Form.Files.User:id,name',
                        'Files:id,file_name,original_name,path,disk,mime,size,sha256,noexists,ext,user_id,created_at,updated_at',
                        'Files.User:id,name',
                    ])->select([
                        'id', 'note_id', 'user_id', 'engineer_id', 'company_id',
                        'hired', 'tacit', 'hired_at', 'sended_at', 'returned_at',
                        'approved', 'rejected', 'completed', 'canceled',
                        'engineer', 'engineer_at', 'completed_at', 'status',
                        'init_at', 'tacit_at', 'visible_partner', 'value',
                    ]);
                },

            ],
            'informes' => [
                // Informes (Work / Ramal / Parciais)
                'WorkForm' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        'FiveNote' => fn ($five) => $five->with([
                            'productions.Service:id,uuid,service',
                            'productions.User:id,name,email',
                        ])->select(['id', 'note_id', 'work_report_id', 'note_d5', 'visible_partner', 'is_completed', 'is_payed', 'is_archived', 'is_supervisioned', 'completed_at']),

                        // CORRETO: equipamentos referenciam work_report_id
                        'Equipment:id,work_report_id',

                        // CORRETO: devoluções também usam work_report_id
                        'Returnwork:id,work_report_id,created_at',
                        'Adsform:id,work_report_id,tacit,tacit_due_at,tacit_delivered_at,created_at',
                        'FlowProductions' => function ($query) {
                            $query->with([
                                'Production.Service:id,uuid,service',
                                'Production.User:id,name,email',
                                'Production.fiveNotes:id,note_d5,work_report_id,note_id,is_completed,is_supervisioned,is_archived,completed_at',
                                'LinkedBy:id,name,email',
                            ])
                                ->orderBy('stage')
                                ->orderByDesc('is_current')
                                ->orderBy('linked_at')
                                ->orderBy('id');
                        },
                    ])
                    ->select([
                        'id', 'note_id', 'company_id', 'user_id', 'team', 'responsible', 'date', 'created_at',
                        'changes', 'rejected', 'informed_at', 'canceled', 'canceled_at', 'canceled_by',
                        'acceptance_name', 'acceptance_accepted', 'acceptance_at', 'acceptance_meta',
                        'selected_final_scopes',
                    ]);
                },

                'WorkFormAny' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        'FiveNote' => fn ($five) => $five->with([
                            'productions.Service:id,uuid,service',
                            'productions.User:id,name,email',
                        ])->select(['id', 'note_id', 'work_report_id', 'note_d5', 'visible_partner', 'is_completed', 'is_payed', 'is_archived', 'is_supervisioned', 'completed_at']),
                        'Equipment:id,work_report_id',
                        'Returnwork:id,work_report_id,created_at',
                        'Adsform:id,work_report_id,tacit,tacit_due_at,tacit_delivered_at,created_at',
                        'FlowProductions' => function ($query) {
                            $query->with([
                                'Production.Service:id,uuid,service',
                                'Production.User:id,name,email',
                                'Production.fiveNotes:id,note_d5,work_report_id,note_id,is_completed,is_supervisioned,is_archived,completed_at',
                                'LinkedBy:id,name,email',
                            ])
                                ->orderBy('stage')
                                ->orderByDesc('is_current')
                                ->orderBy('linked_at')
                                ->orderBy('id');
                        },
                    ])
                    ->select([
                        'id', 'note_id', 'company_id', 'user_id', 'team', 'responsible', 'date', 'created_at',
                        'changes', 'rejected', 'informed_at', 'canceled', 'canceled_at', 'canceled_by',
                        'acceptance_name', 'acceptance_accepted', 'acceptance_at', 'acceptance_meta',
                        'selected_final_scopes',
                    ]);
                },

                'WorkForms' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        'FiveNote' => fn ($five) => $five->with([
                            'productions.Service:id,uuid,service',
                            'productions.User:id,name,email',
                        ])->select(['id', 'note_id', 'work_report_id', 'note_d5', 'visible_partner', 'is_completed', 'is_payed', 'is_archived', 'is_supervisioned', 'completed_at']),
                        'Equipment:id,work_report_id',
                        'Returnwork:id,work_report_id,created_at',
                        'Adsform:id,work_report_id,tacit,tacit_due_at,tacit_delivered_at,created_at',
                        'FlowProductions' => function ($query) {
                            $query->with([
                                'Production.Service:id,uuid,service',
                                'Production.User:id,name,email',
                                'Production.fiveNotes:id,note_d5,work_report_id,note_id,is_completed,is_supervisioned,is_archived,completed_at',
                                'LinkedBy:id,name,email',
                            ])
                                ->orderBy('stage')
                                ->orderByDesc('is_current')
                                ->orderBy('linked_at')
                                ->orderBy('id');
                        },
                    ])
                    ->select([
                        'id', 'note_id', 'company_id', 'user_id', 'team', 'responsible', 'date', 'created_at',
                        'changes', 'rejected', 'informed_at', 'canceled', 'canceled_at', 'canceled_by',
                        'acceptance_name', 'acceptance_accepted', 'acceptance_at', 'acceptance_meta',
                        'selected_final_scopes',
                    ])
                    ->orderBy('created_at')
                    ->orderBy('id');
                },

                'WorkFormsAny' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        'FiveNote' => fn ($five) => $five->with([
                            'productions.Service:id,uuid,service',
                            'productions.User:id,name,email',
                        ])->select(['id', 'note_id', 'work_report_id', 'note_d5', 'visible_partner', 'is_completed', 'is_payed', 'is_archived', 'is_supervisioned', 'completed_at']),
                        'Equipment:id,work_report_id',
                        'Returnwork:id,work_report_id,created_at',
                        'Adsform:id,work_report_id,tacit,tacit_due_at,tacit_delivered_at,created_at',
                        'FlowProductions' => function ($query) {
                            $query->with([
                                'Production.Service:id,uuid,service',
                                'Production.User:id,name,email',
                                'Production.fiveNotes:id,note_d5,work_report_id,note_id,is_completed,is_supervisioned,is_archived,completed_at',
                                'LinkedBy:id,name,email',
                            ])
                                ->orderBy('stage')
                                ->orderByDesc('is_current')
                                ->orderBy('linked_at')
                                ->orderBy('id');
                        },
                    ])
                    ->select([
                        'id', 'note_id', 'company_id', 'user_id', 'team', 'responsible', 'date', 'created_at',
                        'changes', 'rejected', 'informed_at', 'canceled', 'canceled_at', 'canceled_by',
                        'acceptance_name', 'acceptance_accepted', 'acceptance_at', 'acceptance_meta',
                        'selected_final_scopes',
                    ])
                    ->orderBy('created_at')
                    ->orderBy('id');
                },

                'RamalForm' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        'User:id,name',

                        // usual em RamalReport:
                        'BtzeroEquipment:id,ramal_report_id',

                        'ReturnRamal:id,ramal_report_id,created_at',
                    ])->select([
                        'id', 'note_id', 'company_id', 'user_id', 'created_at', 'rejected',
                    ]);
                },

                'Partials' => function ($q) {
                    $q->with([
                        'Orders:id,ordem',
                        'Company:id,name',
                        // Quem fez cada etapa (dica da linha do tempo <x-engineers.partial-steps>).
                        'user:id,name', 'engineer:id,name', 'supervisor:id,name', 'payer:id,name',
                    ])->select([
                        'id', 'note_id', 'scope', 'company_id', 'responsible', 'deny', 'allow', 'supervision', 'payment', 'complete', 'created_at', 'decision_at', 'supervision_at', 'payment_at',
                        'user_id', 'engineer_id', 'supervision_id', 'payment_id',
                    ]);
                },
            ],
            default => [],
        };
    }

    /**
     * HISTÓRICO (outro banco) — sob demanda
     */
    public function loadHistorico()
    {
        if (!$this->lists) {
            return;
        }

        $read = fn () => HistoricNote::where('note_id', $this->lists->id)
            ->orderByDesc('dt_stats')
            ->orderByDesc('id_num')
            ->get();

        $this->historico = $read();

        // Sem registro local: puxa da origem, grava e relê.
        if ($this->historico->isEmpty() && (int) $this->lists->type_note === 2) {
            app(OvStatusHistoryService::class)->syncForOvs([$this->lists->note]);
            $this->historico = $read();
        }
    }

    /**
     * Checkbox do cabeçalho (selecionar/deselecionar grupo inteiro)
     */
    public function toggleGroup(string $slug)
    {
        if (!$this->lists) {
            return;
        }

        $files = $this->lists->Files->filter(function ($f) use ($slug) {
            $service = $f->Service->service ?? 'Outros';

            return \Illuminate\Support\Str::slug($service) === $slug;
        });

        $allSelected = collect($this->selectedFiles)->intersect($files->pluck('id'))->count() === $files->count();

        if ($allSelected) {
            $this->selectedFiles = array_values(array_diff($this->selectedFiles, $files->pluck('id')->all()));
        } else {
            $this->selectedFiles = array_values(array_unique(array_merge($this->selectedFiles, $files->pluck('id')->all())));
        }
    }

    /**
     * Download único via HTTP (evita gargalos Livewire)
     */
    public function downloadFile(File $file)
    {
        if (!$file) {
            return;
        }

        return redirect()->route('files.download', ['file' => $file->id]);
    }

    public function updatedSelectedFiles($value)
    {
        if (!$this->lists) {
            $this->selectedFiles = [];

            return;
        }

        $ids = collect(is_array($value) ? $value : $this->selectedFiles)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            $this->selectedFiles = [];

            return;
        }

        $validIds = $this->lists->Files
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->intersect($ids)
            ->values()
            ->all();

        $this->selectedFiles = $validIds;
    }

    /**
     * Download ZIP via HTTP
     */
    public function zipFiles()
    {
        if (!$this->lists || !count($this->selectedFiles)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'NENHUM ARQUIVO SELECIONADO',
                'timer'    => 5000,
            ]);

            return;
        }

        $selectedIds = collect($this->selectedFiles)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($selectedIds->isEmpty()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'SELEÇÃO INVÁLIDA OU EXPIRADA',
                'text'     => 'Atualize a lista de arquivos e selecione novamente.',
                'timer'    => 5000,
            ]);

            return;
        }

        $selectedIds = $this->lists->Files
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->intersect($selectedIds)
            ->values()
            ->all();

        $this->selectedFiles = $selectedIds;

        if (empty($selectedIds)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'SELEÇÃO INVÁLIDA OU EXPIRADA',
                'text'     => 'Atualize a lista de arquivos e selecione novamente.',
                'timer'    => 5000,
            ]);

            return;
        }

        return redirect()->route('files.zip', [
            'ids'     => implode(',', $selectedIds),
            'note'    => $this->lists->note,
            'note_id' => (int) $this->lists->id,
        ]);
    }

    private function attachFiles(Note $noteModel): void
    {
        $term = trim($this->search);
        $note = trim((string) $noteModel->note);

        $files = File::query()
            ->with(['Service:id,service', 'User:id,name'])
            ->where(function ($q) use ($term, $note, $noteModel) {
                $q->where('note_id', (int) $noteModel->id);

                foreach (array_unique(array_filter([$term, $note])) as $value) {
                    $q->orWhere('file_name', 'like', '%' . $value . '%')
                        ->orWhere('original_name', 'like', '%' . $value . '%');
                }
            })
            ->orderBy('file_name')
            ->get([
                'id',
                'note_id',
                'service_id',
                'user_id',
                'file_name',
                'original_name',
                'ext',
                'path',
                'disk',
                'mime',
                'size',
                'sha256',
                'noexists',
                'created_at',
                'updated_at',
            ]);

        $noteModel->setRelation('Files', $files);
    }

    public function render()
    {
        return view('livewire.reports.search', [
            'lists' => $this->lists,
        ]);
    }
}
