<?php

namespace App\Http\Livewire\Services\Levantamento\Forms;

use App\Http\Livewire\Concerns\HasFinishSteps;
use App\Models\{Analise as ModelsAnalise, Note, Notetimeline, Production};
use App\Services\Closure\CloseSteps;
use App\Services\Survey\{NotExecutedException, NotExecutedRules, SurveyCloseSteps};
use App\Support\Finish\FinishStep;
use Carbon\Carbon;
use Livewire\Component;

class Analise extends Component
{
    use HasFinishSteps;

    /**
     * Etapas obrigatórias do SurveyCloseSteps (rótulo de lá => chave, texto e onde fica o campo no passo a passo).
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const FINISH_STEP_TEXT = [
        'Postes'                     => ['postes', 'Informar a quantidade de postes', 'Campo "Postes", em Resultado do Levantamento (0 é aceito).'],
        'Depende de órgão externo'   => ['orgao', 'Dizer se depende de órgão externo', 'Campo "Depende Órgão Externo", em Resultado do Levantamento.'],
        'Interferência em vegetação' => ['vegetacao', 'Dizer se há interferência em vegetação', 'Campo "Haverá Interferência em Vegetação", em Resultado do Levantamento.'],
        'Conclusão'                  => ['conclusao', 'Definir a conclusão', 'Campo "Conclusão", em Resultado do Levantamento.'],
        'Não executado (NE)'         => ['ne', 'Dizer se foi Não executado (NE)', 'Campo "Não Executado (NE)?", em Resultado do Levantamento.'],
        'Motivo do NE'               => ['ne_motivo', 'Escolher o motivo do NE', 'Campo "Motivo", ao lado do NE.'],
        'Causa do NE'                => ['ne_causa', 'Escolher a causa do motivo', 'Campo "Causa", ao lado do motivo.'],
        'Informações adicionais'     => ['info', 'Descrever o motivo do NE', 'Campo "Informações Adicionais", em Arquivos & Informações.'],
        'Postes do cadastro'         => ['postes_cadastro', 'Informar os postes do cadastro', 'Campo "Postes Cadastro", ao marcar "Cadastro".'],
    ];

    public $view_form = false; // Ou o valor inicial que desejar

    public $ninst;

    public $nmedidor;

    public $patrimonio;

    public $lat;

    public $lon;

    public $carga_ini;

    public $carga_fim;

    public $queda;

    public $queda_max;

    public $queda_cliente;

    public $vao;

    public $restriction;

    public $motivo;

    public $conclusion;

    public $info;

    public $carta;

    public $card;

    public $alimentador;

    public $comprador;

    public $matricula;

    public $area;

    public $endereco;

    public $documento;

    public $doe;

    public $count = 0;

    public $municipio;

    public $reserva;

    public $service_type;

    public $limit_pause = 50;

    public $production;

    public $note;

    public $analise;

    public $postes;

    public $postes_c;

    public $cadastro;

    public $hasFile = false;

    public $ma;

    /** Não executado (NE): 'SIM' | 'NAO' | ''. Motivo e causa vêm do catálogo `levantamento-ne`. */
    public $ne = '';

    public $ne_reason_id = '';

    public $ne_cause_id = '';

    protected $listeners = [
        'open_analise_lev' => 'openAnalise',
        'analise_clean'    => 'clean',
        'confirm_goFinish' => 'goFinish',
        'savedFiles'       => 'savedFiles',
        'hasFile',
        'continue' => 'toContinue',

    ];

    public function hasFile($value)
    {
        $this->hasFile = $value;
    }

    /** Etapas do "Próximo passo" (mesmas regras do Encerrar). */
    public function getCloseStepsProperty(): array
    {
        return app(SurveyCloseSteps::class)->build([
            'postes'       => $this->postes,
            'doe'          => $this->doe,
            'ma'           => $this->ma,
            'conclusion'   => $this->conclusion,
            'ne'           => $this->ne,
            'ne_reason_id' => $this->ne_reason_id,
            'ne_cause_id'  => $this->ne_cause_id,
            'info'         => $this->info,
            'cadastro'     => $this->cadastro,
            'postes_c'     => $this->postes_c,
            'has_files'    => (bool) $this->hasFile,
        ]);
    }

    public function getCloseStepSummaryProperty(): array
    {
        return CloseSteps::summary($this->closeSteps);
    }

    public function getCanCloseFinishProperty(): bool
    {
        return CloseSteps::canFinish($this->closeSteps);
    }

    /** Ordem da tela (docs/PADRAO_TELAS.md §9.1): Resultado do Levantamento (postes, órgão, vegetação, conclusão, NE, motivo, causa, cadastro); informações abaixo dos arquivos. */
    protected function finishScreenOrder(): array
    {
        return ['postes', 'orgao', 'vegetacao', 'conclusao', 'ne', 'ne_motivo', 'ne_causa', 'postes_cadastro', 'info'];
    }

    /**
     * "Para encerrar" (docs/PADRAO_TELAS.md §9.1): o to_finish barra primeiro pelas etapas obrigatórias do SurveyCloseSteps
     * (mesma fonte do "Próximo passo"), depois pela conclusão e pelo NE (NotExecutedRules), que as mesmas etapas já cobrem.
     */
    protected function finishSteps(): array
    {
        if (!$this->production) {
            return [];
        }

        $steps = [];

        foreach ($this->closeSteps as $step) {
            if (!($step['required'] ?? false) || $step['label'] === 'Encerrar') {
                continue;
            }

            [$key, $label, $hint] = self::FINISH_STEP_TEXT[$step['label']] ?? [str($step['label'])->slug('_')->value(), $step['label'], $step['message']];
            $ok                   = $step['state'] === 'done';

            if ($key === 'conclusao') {
                $ok = $ok && (bool) $this->conclusion; // o to_finish também recusa a conclusão "0"
            }

            $steps[] = FinishStep::check($key, $label, $ok, $hint);
        }

        $steps[] = FinishStep::final(
            'Clicar em "Encerrar" e confirmar no aviso',
            $this->production->d5 ? 'Ao confirmar, o RI é entregue e quem pediu é avisado para validar.' : 'Ao confirmar, a atividade é encerrada.',
        );

        return $steps;
    }

    public function updatedNe($value)
    {
        $this->ne_reason_id = '';
        $this->ne_cause_id  = '';
    }

    public function updatedNeReasonId($value)
    {
        $this->ne_cause_id = '';
    }

    public function updatedPostes($value)
    {
        if ($value > 500) {
            $this->postes = 500;
        }

        if ($value < 0) {
            $this->postes = 0;
        }
    }

    public function openAnalise($data)
    {
        $this->clean();
        $this->clean_form();

        $productionId = $data['productionId'];
        $noteId       = $data['noteId'];

        $this->production = Production::find($productionId);
        $this->note       = Note::find($noteId);

        // Verficando a existencia de uma analise ja atriobuida para esta produção
        $this->analise = ModelsAnalise::where('production_id', $productionId)->first();

        if ($this->analise) {
            // $this->ninst = $this->analise->ninst;
            // $this->nmedidor = $this->analise->nMedidor;
            // $this->patrimonio = $this->analise->patrimonio;
            // $this->lat = $this->analise->lat;
            // $this->lon = $this->analise->lon;
            // $this->carga_ini = $this->analise->carga_ini + 0.00;
            // $this->carga_fim = $this->analise->carga_fim + 0.00;
            // $this->queda = $this->analise->queda + 0.00;
            // $this->queda_max = $this->analise->queda_max + 0.00;
            // $this->queda_cliente = $this->analise->queda_cliente + 0.00;
            // $this->vao = $this->analise->vao;
            // $this->restriction = $this->analise->restricao;
            $this->motivo     = $this->analise->motivo;
            $this->conclusion = $this->analise->conclusion;
            $this->info       = $this->analise->info;
            $this->card       = $this->analise->card;
            // $this->alimentador = $this->analise->alimentador;
            // $this->comprador = $this->analise->comprador ? $this->analise->comprador : $this->note->client;
            // $this->matricula = $this->analise->matricula;
            // $this->area = $this->analise->area + 0.00;
            // $this->endereco = $this->analise->endereco;
            // $this->documento = $this->analise->documento;
            $this->postes   = (int) $this->analise->postes_u;
            $this->postes_c = $this->production->postes_c;
            $this->cadastro = (bool) $this->production->cadastro;
            $this->doe      = $this->analise->doe;
            $this->ma       = $this->analise->ma;
        } else {
            $this->clean_form();
            $this->production->Analise()->create();
            $this->analise  = ModelsAnalise::where('production_id', $productionId)->first();
            $this->postes_c = $this->production->postes_c;
            $this->cadastro = (bool) $this->production->cadastro;
        }

        // "Depende de órgão externo" abre em NÃO quando ainda não foi respondido (o usuário só muda se depender).
        $this->doe = in_array($this->analise?->doe, ['SIM', 'NAO', 'NAO SEI'], true) ? $this->analise->doe : 'NAO';

        $this->ne           = NotExecutedRules::choice($this->production);
        $this->ne_reason_id = (string) ($this->analise?->ne_reason_id ?? '');
        $this->ne_cause_id  = (string) ($this->analise?->ne_cause_id ?? '');

        if ($this->production && $this->note) {

            $time = 0;

            if ($this->production->status === 4) {
                $hist = Notetimeline::where('note_id', $this->production->note_id)->Where('service_id', $this->production->service_id)->where('status', 4)->orderBy('created_at', 'DESC')->first();

                if ($hist) {
                    $time = (int) (Carbon::parse($hist->created_at))->diffInSeconds(Carbon::now(), true);
                    $hist->update(['return_stop' => date('Y-m-d H:i:s')]);
                }

            }
            // Coloca nota em andamento
            $update = $this->production->update([
                'status'  => 3,
                'stopped' => $this->production->stopped + $time,
            ]);

            if ($update && $this->production->status !== 3) {
                // Registra Movimento Nota
                $user = Auth()->User()->name;

                Notetimeline::Create([
                    'note_id'       => $this->note->id,
                    'service_id'    => $this->production->service_id,
                    'user_id'       => Auth()->User()->id,
                    'info'          => "Usuário {$user} iniciou a Nota/OV.",
                    'status'        => 3,
                    'production_id' => $this->production->id,
                ]);
            }

            $this->view_form = true;
        }
    }

    //     public function updatedConclusion($value)
    //     {

    //         $this->save_info();

    //         $text = "";

    //         if ($this->service_type == "ER") {
    //             $text = "
    // __________________________________________________

    // Comprador: {$this->comprador};
    // Matrícula: {$this->matricula} - em conformidade com o INCRA apresentado;
    // Área total: {$this->area} ha;
    // Localização do imóvel: {$this->endereco} - em conformidade com a informada no pedido;

    // Documento Apresentado: {$this->documento}

    // *****
    // Documentação válida para dar continuidade ao levantamento de campo;
    // Necessário informar a universalização no croqui/SAP para definição do custo;
    // *****

    // Instalação vizinha: {$this->nmedidor}
    // Coordenada: Lat {$this->lat} / Lon {$this->lon}
    // Alim: {$this->alimentador}
    // Tel.:

    // __________________________________________________
    //         ";
    //         }

    //         if ($this->service_type == "RR") {
    //             $text = "
    // __________________________________________________

    // Comprador: {$this->comprador};
    // Segue para levantamento de campo;

    // ****
    // Providenciar:
    // Croqui, fotos, GPS, parecer técnico e análise de risco, se necessário.
    // ****

    // Documentação válida para dar continuidade ao levantamento de campo.
    // Necessário informar a universalização no croqui/SAP para definição do custo.

    // Instalação: {$this->ninst};
    // Coordenada: Lat {$this->lat} / Lon {$this->lon};
    // Alim: {$this->alimentador};
    // Tel.:
    // __________________________________________________
    // ";
    //         }

    //         $this->info = $text;

    //     }

    public function save_info()
    {
        $chk = $this->analise->update([

            // 'restricao' => $this->restriction,
            // 'motivo' => $this->motivo,
            'conclusion' => $this->conclusion,
            'info'       => $this->info,
            // 'card' => $this->card,
            // 'alimentador' => $this->alimentador,
            // 'comparador' => $this->comprador,
            // 'matricula' => $this->matricula,
            // 'area' => $this->area ? (float)$this->area : 0.00,
            // 'endereco' => $this->endereco,
            // 'documento' => $this->documento,
            'doe'    => $this->doe,
            'postes' => (int) $this->postes,
        ]);

        app(NotExecutedRules::class)->draft($this->production, $this->neData());
    }

    private function neData(): array
    {
        return ['ne' => $this->ne, 'ne_reason_id' => $this->ne_reason_id, 'ne_cause_id' => $this->ne_cause_id, 'info' => $this->info];
    }

    /** Valida o NE (obrigatório) e devolve o valor normalizado; em erro mostra o aviso e devolve null. */
    private function validatedNe(): ?array
    {
        try {
            return app(NotExecutedRules::class)->validate($this->neData());
        } catch (NotExecutedException $e) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'NÃO EXECUTADO (NE)',
                'html'     => e($e->getMessage()),
            ]);

            return null;
        }
    }

    public function to_pause()
    {
        $this->save_info();

        $this->count = Production::Where('status', 4)->Where('service_id', $this->production->service_id)->Where('user_id', Auth()->User()->id)->count();

        if ($this->count === $this->limit_pause) {

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'LIMITE ATINGIDO',
                'html'     => "Você atingiu o limite máximo de pausas. Não é possível interromper esta nota. \n
                    <p class='text-bg-light mt-2 p-2'>
                        É importante salientar que existe um limite para interromper notas. Uma vez atingido esse limite, essas notas deverão ter uma destinação
                        adequada.
                    </p>
                ",
            ]);

            return;
        }

        $this->emit('stop_note', ['productionId' => $this->production->id, 'noteId' => $this->production->note_id, 'limit' => $this->limit_pause]);

        // $this->dispatchBrowserEvent('showModal', [
        //     'id' => 'pause_note',
        // ]);
    }

    public function to_finish(Production $production)
    {
        $this->save_info();
        $this->production = $production;
        $this->note       = Note::find($this->production->note_id);

        // if (!trim($this->postes) && $this->postes !== (int)0) {
        //     $this->dispatchBrowserEvent('swal', [
        //         'position' => 'center',
        //         'icon' => 'warning',
        //         'title' => 'QUANTIDADE DE POSTES',
        //         'html' => "Você não informou a quantidade de postes levantados.
        //         "
        //     ]);

        //     return;
        // }

        if (!$this->canCloseFinish) {
            $summary = $this->closeStepSummary;

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => strtoupper($summary['label']),
                'html'     => e($summary['message']),
            ]);

            return;
        }

        if (!$this->conclusion) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'CONCLUSÃO NÃO DEFINIDA',
                'html'     => 'Você não definiu uma conclusão para a nota/ov em questão. Gentileza concluir a análise da mesma.
                ',
            ]);

            return;
        }

        if ($this->validatedNe() === null) {
            return;
        }

        if (!trim($this->postes)) {
            $this->dispatchBrowserEvent('alertar', [
                'title' => 'ENCERRAMENTO DE SERVIÇO SEM INFORMAÇÃO DE POSTE',
                'msg'   => "Você está prestes encerrar <strong>{$this->note->note}</strong> Sem POSTES.
                <div class='card text-bg-danger'>
                <div class='card-body'>
                   Você está prestes a encerrar sua produção com <strong>NENHUM</strong> poste envolvido.

                </div>
            </div>
                    <div class='card'>
                        <div class='card-body'>
                            Ao encerrar, entendemos que você seguiu todos os procedimentos em relação as transações no SAP.\n
                            Uma vez encerrado, essa operação nao poderá ser desfeita.
                            <h4 class='text-center'>DESEJA CONTINAR COM O ENCERRAMENTO DO SERVIÇO?</h4>
                        </div>
                    </div>
                ",
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Continue!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'confirm_goFinish',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Ação Cancelada.',

            ]);
        } else {
            $this->dispatchBrowserEvent('alertar', [
                'title' => 'ENCERRAMENTO DE SERVIÇO',
                'msg'   => "Você está prestes encerrar <strong>{$this->note->note}</strong>.
                    <div class='card'>
                        <div class='card-body'>
                            Ao encerrar, entendemos que você seguiu todos os procedimentos em relação as transações no SAP.\n
                            Uma vez encerrado, essa operação nao poderá ser desfeita.
                            <h4 class='text-center'>DESEJA CONTINAR COM O ENCERRAMENTO DO SERVIÇO?</h4>
                        </div>
                    </div>
                ",
                'icon'          => 'warning',
                'btnOktxt'      => 'Sim, Continue!',
                'btnCanceltxt'  => 'Não, Cancele',
                'action'        => 'confirm_goFinish',
                'cancel_titulo' => 'Cancelado!',
                'cancel_msg'    => 'Ação Cancelada.',

            ]);
        }
    }

    public function goFinish()
    {
        $ne = $this->validatedNe();

        if ($ne === null) {
            return;
        }

        app(NotExecutedRules::class)->persist($this->production, $ne);

        $chk = $this->production->update([
            'status'       => 5,
            'completed_at' => date('Y-m-d H:i:s'),
            'postes_u'     => (int) $this->postes,
            'cadastro'     => $this->cadastro ? true : false,
            'postes_c'     => $this->postes_c ? (int) $this->postes_c : 0,
            'ma'           => $this->ma ? true : false,
            'completed'    => true,
            'confirmed'    => false,
            'priority'     => false,

        ]);

        if ($chk) {
            $user = Auth()->User()->name;

            if (!$this->note->update(['doe' => $this->doe == 'SIM' ? true : false, 'ma' => $this->ma == 'SIM' ? true : false, 'postes' => (int) $this->postes])) {
                $this->dispatchBrowserEvent('torrada', [
                    'status'   => 'danger',
                    'menssage' => 'Não foi possível atualizar o DOE na Nota.',
                ]);
            } else {
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'success',
                    'title'    => 'ENCERRAMENTO LEVANTAMENTO',
                    'html'     => 'Nota/OV encerrada com sucesso.
                    ',
                ]);
            }

            Notetimeline::Create([
                'note_id'    => $this->note->id,
                'service_id' => $this->production->service_id,
                'user_id'    => Auth()->User()->id,
                'info'       => "Usuário {$user} encerrou a Nota/OV.",
                'status'     => 5,
            ]);

            // Produção de RI concluída = RI entregue à origem (módulo de Retorno Interno).
            app(\App\Services\InternalReturn\Contracts\InternalReturns::class)->deliverForProduction($this->production->id, auth()->user());

            $this->emitTo('files.manager.create-prod-files', 'saveFiles');

            // if ($this->hasFile) {
            //     $this->emitTo('files.manager.create-prod-files', 'saveFiles');
            // } else {
            //     $this->clean();
            //     $this->dispatchBrowserEvent('hideModal');
            //     $this->emit('refresh_accomany');
            // }
        }
    }

    public function toContinue()
    {
        $this->clean();
        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_accomany');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'ENCERRADO COM SUCESSO',
            'html'     => 'Nota/OV encerrada com sucesso.',
            'timer'    => 2500,
        ]);

    }

    public function savedFiles()
    {
        $this->clean();
        $this->emitTo('files.manager.create-prod-files', 'cleanFiles');
        $this->dispatchBrowserEvent('hideModal');
        $this->emit('refresh_accomany');
    }

    public function gerarCarta($res, $sub)
    {
        $carta['FUNAI']['FUNAI'] = "

        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        O endereço informado se encontra em TERRA INDÍGENA e, conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:\n
        “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:
        II - para pessoa física, apresentação de:
        VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
        Dessa forma, pedimos que nos apresente ofício autorizativo da FUNAI em nome do solicitante. De posse do documento citado, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

        Atenciosamente,";

        $carta['LOTEAMENTO']['VILLAGE'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        Conforme parecer técnico APAS nº003-2017 processo 72708697 – Assunto:
        Regularização do fornecimento de energia elétrica Loteamento Village do Sol, foi estabelecido pelo órgão ambiental estadual manifestação favorável as ligações de energia elétrica para as moradias já existentes até 02/10/2015 e não se estende às novas ocupações.
        Por este motivo, sua solicitação encontra-se embargada pelo IEMA (Instituto Estadual de Meio Ambiente e Recursos Hídricos) através do parecer técnico acima mencionado.
        Atenciosamente,';

        $carta['LOTEAMENTO']['BANANAL'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        O endereço informado se encontra em ÁREA RESTRITA (LOTEAMENTO IRREGULAR).
        Conforme ofício nº 0167/19 SEMAMA, para a continuidade do atendimento da ligação de energia, torna-se necessário V.Sa obter  autorização prévia junto à Secretaria  Municipal de Agricultura e Meio Ambiente, razão pela qual pedimos dirigir-se à citada Secretaria e obter o Requerimento específico.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

        Atenciosamente,';

        $carta['LOTEAMENTO']['SERRA'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        O endereço informado se encontra em ÁREA RESTRITA (LOTEAMENTO IRREGULAR).
        Para a continuidade do atendimento da ligação, torna-se necessário V.Sa obter  autorização prévia junto à Secretaria  de Desenvolvimento Urbano da Prefeitura Municipal da Serra.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

        Atenciosamente,';

        $carta['LOTEAMENTO']['DM'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        O endereço informado se encontra em ÁREA RESTRITA (LOTEAMENTO IRREGULAR).
        Para a continuidade do atendimento da ligação, torna-se necessário V.Sa obter  autorização prévia junto à Secretaria  de Meio Ambiente da Prefeitura Municipal de Domingos Martins
        Dessa forma, pedimos dirigir-se à citada Secretaria munido dos seguintes documentos: Certidão atualizada do imóvel, documentos pessoais do requisitante, cadastro ambiental rural (CAR), alvará de obras emitido pela SECPDE e croqui ou planta do imóvel georreferenciado com memorial descritivo e ART do responsável técnico, com identificação dos recursos hídricos mais próximos.De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

        Atenciosamente,';

        $carta['SEMMA']['DM'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado.
        O endereço informado se encontra em Zona de Proteção Ambiental/Unidade de Conservação e, para o serviço solicitado, torna-se necessário que V.Sa. obtenha a autorização prévia junto à Secretaria de Meio Ambiente da Prefeitura Municipal de Domingos Martins
        Conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:
        “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:
        II - para pessoa física, apresentação de:
        VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
        Dessa forma, pedimos dirigir-se à citada Secretaria munido dos seguintes documentos: Certidão atualizada do imóvel, documentos pessoais do requisitante, cadastro ambiental rural (CAR), alvará de obras emitido pela SECPDE e croqui ou planta do imóvel georreferenciado com memorial descritivo e ART do responsável técnico, com identificação dos recursos hídricos mais próximos.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).
        Atenciosamente,';

        $carta['SEMMA']['SERRA'] = '
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado.
        O endereço informado se encontra em Zona de Proteção Ambiental/Unidade de Conservação e, para o serviço solicitado, torna-se necessário que V.Sa. obtenha a autorização prévia junto à Secretaria de Meio Ambiente da Prefeitura Municipal da Serra.
        Conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:
        “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:
        II - para pessoa física, apresentação de:
        VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
        Dessa forma, pedimos dirigir-se à citada Secretaria munido do documento de identidade e o número de inscrição imobiliária do imóvel, ou carnê do IPTU.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).
        Atenciosamente,';

        $municipio = $this->note->lexp ? $this->note->lexp : $this->municipio;

        $carta['LOTEAMENTO']['OUTROS'] = "
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
        O endereço informado se encontra em ÁREA RESTRITA (LOTEAMENTO IRREGULAR).

        Para a continuidade do atendimento da ligação de energia, torna-se necessário V.Sa obter  autorização prévia junto à Prefeitura Municipal de {$municipio}, por meio da respectiva Secretaria  responsável pela regularização fundiária.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).
            ";

        $carta['SEMMA']['OUTROS'] = "
        Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado.
        O endereço informado se encontra em Zona de Proteção Ambiental/Unidade de Conservação e, para o serviço solicitado, torna-se necessário que V.Sa. obtenha a autorização prévia junto à Secretaria de Meio Ambiente da Prefeitura Municipal de {$municipio}.
        Conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:
        “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:
        II - para pessoa física, apresentação de:
        VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
        Dessa forma, pedimos dirigir-se à citada Secretaria munido do documento de identidade e o número de inscrição imobiliária do imóvel, ou carnê do IPTU.
        De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
        Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).
        Atenciosamente,";

        $carta['AMBIENTE']['IEMA'] = "

            Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
            O endereço informado se encontra em Unidade de Conservação/Zona de Amortecimento Estadual {$this->reserva}, conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:
            “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:

            II - para pessoa física, apresentação de:
            VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
            Dessa forma, para o serviço solicitado, é indispensável que V.Sa. obtenha autorização prévia junto ao IEMA, por isso, pedimos que acesse o site https://acessocidadao.es.gov.br/Conta/Entrar/E-DOCS/NOVO/ENCAMINHAMENTO e registe a sua solicitação juntamente com a documentação listada abaixo, além desta carta.
            Documentos a serem apresentados:
            1.       Carta EDP;
            2.       Documento de identificação do requerente com foto e CPF/CNPJ;
            3.       Documento de comprovação de vínculo do requerente com a titularidade ou posse da área/imóvel (proprietário, locatário, comodatário, arrendatário, etc) e tamanho da área/imóvel;
            4.       Cadastro no CAR (no caso de imóvel rural);
            5.       Alvará de construção ou '''habite-se''' ou certidão emitida pela prefeitura municipal que ateste a regularidade urbanística e ambiental do imóvel, (no caso de imóvel urbano);
            6.       Informar telefone de contato e endereço de correspondência do (s) beneficiário (s) a que serão atendidos pela instalação.
            Descrição da instalação da rede/ infraestrutura pretendida = {$this->note->group1}
            Coordenadas UTM de localização/extensão da instalação = {$this->lat} m {$this->lon} m
            De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
            Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

            Atenciosamente,";

        $carta['AMBIENTE']['ICMBIO'] = "

            Em atenção à solicitação de V.Sª., informamos que não foi possível dar sequência no protocolo solicitado, pelo seguinte motivo:
            O endereço informado se encontra em Unidade de Conservação/Zona de Amortecimento Federal {$this->reserva} e, conforme Resolução Normativa ANEEL n° 1000/2021, em seu artigo 67:
            “O consumidor e demais usuários devem fornecer as seguintes informações para a elaboração do orçamento prévio, no formulário disponibilizado pela distribuidora:
            II - para pessoa física, apresentação de:
            VIII - apresentação de licença ou declaração emitida pelo órgão competente se as instalações ou a extensão de rede de responsabilidade do consumidor e demais usuários ocuparem áreas protegidas pela legislação, tais como unidades de conservação, reservas legais, áreas de preservação permanente, territórios indígenas e quilombolas, entre outras;
            Dessa forma, para o serviço solicitado, é indispensável que, V.Sa. obtenha autorização prévia junto ao ICMBio (Instituto Chico Mendes de Conservação da Biodiversidade). O protocolo no órgão deverá ser realizado eletronicamente, juntamente com esta carta, através do endereço: https://www.gov.br/pt-br/servicos/protocolar-documentos-junto-ao-instituto-chico-mendes-de-conservacao-da-biodiversidade-icmbio.
            Descrição da instalação da rede/ infraestrutura pretendida = {$this->note->group1}
            Coordenadas UTM de localização/extensão da instalação = {$this->lat} m {$this->lon} m
            De posse da autorização, pedimos retornar a uma das Agências de Atendimento ao Cliente da EDP ES, para formalizar nova solicitação.
            Esclarecimentos adicionais poderão ser obtidos pelos telefones 0800 721 0707 (Atendimento Clientes Baixa Tensão) ou 0800 721 5671 (Atendimento Poder Público e Grandes Clientes).

            Atenciosamente,
            ";

        $this->card = "Prezado(a) Senhor(a) {$this->note->client}, \n" . $carta[$res][$sub];

    }

    public function clean()
    {
        $this->production   = null;
        $this->note         = null;
        $this->motivo       = null;
        $this->info         = null;
        $this->restriction  = null;
        $this->card         = null;
        $this->view_form    = false;
        $this->postes       = '';
        $this->postes_c     = '';
        $this->cadastro     = false;
        $this->ne           = '';
        $this->ne_reason_id = '';
        $this->ne_cause_id  = '';

    }

    public function clean_form()
    {
        $this->ninst         = '';
        $this->nmedidor      = '';
        $this->patrimonio    = '';
        $this->lat           = '';
        $this->lon           = '';
        $this->carga_ini     = '';
        $this->carga_fim     = '';
        $this->queda         = '';
        $this->queda_max     = '';
        $this->queda_cliente = '';
        $this->vao           = '';
        $this->restriction   = '';
        $this->motivo        = '';
        $this->conclusion    = '';
        $this->info          = '';
        $this->card          = '';
        $this->alimentador   = '';
        $this->comprador     = '';
        $this->matricula     = '';
        $this->area          = '';
        $this->endereco      = '';
        $this->postes        = '';
        $this->postes_c      = '';
        $this->cadastro      = false;
        $this->ma            = false;
        $this->ne            = '';
        $this->ne_reason_id  = '';
        $this->ne_cause_id   = '';

    }

    public function render()
    {
        $rules = app(NotExecutedRules::class);

        return view('livewire.services.levantamento.forms.analise', [
            'neReasons' => $this->view_form && $this->ne === NotExecutedRules::YES ? $rules->options() : collect(),
        ]);
    }
}
