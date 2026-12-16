<?php

namespace App\Support\Conclusions;

use App\Support\SicodeRules;

/**
 * Listas de conclusão de cada atividade, como nasceram (antes eram fixas nas views e no SelectOptions). Serve para semear o
 * cadastro (Categorias e motivos → Conclusões), como reserva se a lista não estiver no banco, e para dizer quais valores o
 * código usa numa regra. Quem lê as opções usa `Conclusions`, nunca esta classe. docs/admin/CATALOGOS.md.
 *
 * Item: valor gravado em `analises.conclusion` => texto mostrado.
 */
final class ConclusionDefaults
{
    private const STUDY = 'Opções do tipo de estudo no Fluxo reverso.';

    /** Regras ligadas ao VALOR gravado (o texto pode mudar): aparecem no cadastro e impedem a exclusão. */
    private const RULES = [
        'desenho' => [
            'RETORNADO LEVANTAMENTO'          => 'Encerra direto, sem Análise de projetos.',
            'ARQUIVADO'                       => 'Encerra direto, sem Análise de projetos e sem liberação de órgão externo.',
            'LIBERACAO AUTOCAD ORGAO EXTERNO' => 'Encerra direto, sem Análise de projetos, e não pergunta do órgão externo.',
        ],
        'publicacao_projeto' => ['RETORNADO LEVANTAMENTO' => 'Dispensa postes, EO, iProject e AutoCad.', 'ARQUIVADO' => 'Dispensa postes, EO, iProject e AutoCad.'],
        'analises_inc'       => ['RETORNADO LEVANTAMENTO' => 'Dispensa postes, EO, iProject e AutoCad.', 'ARQUIVADO' => 'Dispensa postes, EO, iProject e AutoCad.'],
        'cadastro'           => ['OV ARQUIVADA' => 'Libera o encerramento sem esperar o tempo mínimo.'],
        'analises'           => ['ENVIADO AO DESENHO' => 'Conta como entrada do Desenho no telão.'],
        'analises_pre'       => ['ENVIADO AO DESENHO/ORÇAMENTO' => 'Conta como entrada do Desenho no telão.'],
        'levantamento'       => ['ENVIADO AO DESENHO/ORÇAMENTO' => 'Conta como entrada do Desenho no telão.'],
        'oexterno'           => ['ENVIADO PARA ORÇAMENTO' => 'Conta como entrada da próxima etapa no telão.'],
        'fiscalizacao'       => [
            'FISCALIZADO SEM PENDENCIAS' => 'Segue para a medição.',
            'FISCALIZADO COM PENDENCIAS' => 'Só aparece quando uma D5 é solicitada.',
            'OBRA NAO EXECUTADA'         => 'Devolve o informe da obra.',
        ],
        'fiscalizacao_d5'      => ['RESOLVIDO' => 'Encerra a D5.', 'NAO RESOLVIDO' => 'Devolve a D5 para a empreiteira.'],
        'fiscalizacao_parcial' => ['FISCALIZADO SEM PENDENCIAS' => 'Segue para a medição.', 'reject' => 'Devolve o informe parcial.'],
    ];

    /** Listas em que o próprio sistema grava o valor: não dá para desativar as opções delas. */
    private const REQUIRED = ['fiscalizacao', 'fiscalizacao_d5', 'fiscalizacao_parcial'];

    /** Decisões de "sim ou não" do fluxo: só o texto e a ordem mudam. */
    private const CLOSED = ['fiscalizacao_d5', 'fiscalizacao_parcial'];

    /** @return array<string, array{name: string, description: string, options: array<string, string>}> na ordem do fluxo */
    public static function all(): array
    {
        return [
            'analises'     => ['name' => 'Análise', 'description' => 'Encerramento da Análise.', 'options' => SicodeRules::analysisConclusionDefaults()],
            'analises_pre' => ['name' => 'Pré-análise', 'description' => 'Encerramento da Pré-análise.', 'options' => SicodeRules::preAnalysisConclusionDefaults()],
            'analises_inc' => ['name' => 'Análise (inc)', 'description' => 'Encerramento da análise de incorporação.', 'options' => [
                'EM CONTATO COM CLIENTE'          => '10 - EM CONTATO COM CLIENTE',
                'DEPENDE DE ORGAO EXTERNO'        => '20 - DEPENDE DE ORGÃO EXTERNO',
                'RETORNADO LEVANTAMENTO'          => '27 - RETORNADO LEVANTAMENTO',
                'EXECUCAO DE OBRAS DA EMPRESA'    => '47 - EXECUÇÃO DE OBRAS DA EMPRESA',
                'EXECUCAO DE OBRAS CUSTO EMPRESA' => '50 - EXECUÇÃO DE OBRAS CUSTO EMPRESA',
                'ORÇAMENTO ESTIMADO'              => '68 - ORÇAMENTO ESTIMADO',
                'ORÇAMENTO PRÉVIO'                => '70 - ORÇAMENTO PRÉVIO',
                'ARQUIVADO'                       => '99 - ARQUIVADO',
            ]],
            'cadastro' => ['name' => 'Cadastro', 'description' => 'Encerramento do Cadastro de ruas.', 'options' => [
                'RUA CADASTRADA'     => 'RUA CADASTRADA',
                'RUA NAO CADASTRADA' => 'RUA NAO CADASTRADA',
                'OV ARQUIVADA'       => 'OV ARQUIVADA',
            ]],
            'fluxo_reverso_detalhado' => ['name' => 'Fluxo reverso · Estudo detalhado', 'description' => self::STUDY, 'options' => [
                'NE - ALIMENTADOR'   => 'NE - Alimentador',
                'NE - TRANSFORMADOR' => 'NE - Transformador',
            ]],
            'fluxo_reverso_simples' => ['name' => 'Fluxo reverso · Estudo simples', 'description' => self::STUDY, 'options' => [
                'ISR'    => 'ISR',
                'DSR'    => 'DSR',
                'LIGAGD' => 'LigaGD',
            ]],
            'fluxo_reverso_sem_estudo' => ['name' => 'Fluxo reverso · Sem estudo', 'description' => self::STUDY, 'options' => [
                'NE - OUTROS MOTIVOS' => 'NE - Outros Motivos',
                'FAST TRACK'          => 'Fast Track',
                'GRID ZERO'           => 'Grid Zero',
                'PG'                  => 'PG',
            ]],
            'levantamento' => ['name' => 'Levantamento', 'description' => 'Encerramento do Levantamento (normal e da Qualidade).', 'options' => [
                'EM CONTATO COM CLIENTE'          => '10 - EM CONTATO COM CLIENTE',
                'DEPENDE DE ORGAO EXTERNO'        => '20 - DEPENDE DE ORGÃO EXTERNO',
                'RETORNADO ANALISE'               => '21 - RETORNADO PARA ANÁLISE',
                'ENVIADO AO DESENHO/ORÇAMENTO'    => '28 - ENVIADO AO DESENHO/ORÇAMENTO',
                'EXECUCAO DE OBRAS CUSTO EMPRESA' => '50 - EXECUÇÃO DE OBRAS CUSTO EMPRESA',
                'ORÇAMENTO PRÉVIO'                => '70 - ORÇAMENTO PRÉVIO',
            ]],
            'desenho' => ['name' => 'Desenho', 'description' => 'Encerramento normal do Desenho.', 'options' => [
                'EM CONTATO COM CLIENTE'          => '10 - EM CONTATO COM CLIENTE',
                'LIBERACAO AUTOCAD ORGAO EXTERNO' => '11 - LIBERAÇÃO AUTOCAD ORGAO EXTERNO',
                'PROCESSO PARA MEDICAO'           => '22 - PROCESSO PARA MEDIÇÃO',
                'RETORNADO LEVANTAMENTO'          => '27 - RETORNADO LEVANTAMENTO',
                'EXECUCAO DE OBRAS DA EMPRESA'    => '47 - EXECUÇÃO DE OBRAS DA EMPRESA',
                'EXECUCAO DE OBRAS CUSTO EMPRESA' => '50 - EXECUÇÃO DE OBRAS CUSTO EMPRESA',
                'ORÇAMENTO ESTIMADO'              => '68 - ORÇAMENTO ESTIMADO',
                'ORÇAMENTO PRÉVIO'                => '70 - ORÇAMENTO PRÉVIO',
                'ARQUIVADO'                       => '99 - ARQUIVADO',
            ]],
            'retorno_interno' => ['name' => 'Retorno interno (RI)', 'description' => 'Conclusão de quem resolve um RI no Desenho ou na Publicação.', 'options' => [
                'ANEXAR PDF'       => '(RI) ANEXAR PDF AO PROJETO',
                'LIBERAR EO'       => '(RI) LIBERAR PROJETO NO EO',
                'ANEXAR E LIBERAR' => '(RI) ANEXAR PDF E LIBERAR PROJETO NO EO',
                'ALTERAR PROJETO'  => '(RI) ALTERAÇÃO NO PROJETO',
            ]],
            'oexterno' => ['name' => 'Entidade externa', 'description' => 'Encerramento do Órgão externo.', 'options' => [
                'CANCELAMENTO'           => '10 - CANCELAMENTO',
                'AGUARDANDO LIBERAÇÃO'   => '11 - AGUARDANDO LIBERAÇAO',
                'ENVIADO PARA ORÇAMENTO' => '28 - ENVIADO PARA ORÇAMENTO',
            ]],
            'comissionamento' => ['name' => 'Comissionamento', 'description' => 'Resultado da inspeção.', 'options' => [
                'INSPECAO REJEITADA' => '(58) Inspeção Rejeitada',
                'INSPECAO APROVADA'  => '(61) Inspeção Aprovada',
            ]],
            'publicacao' => ['name' => 'Publicação', 'description' => 'Resultado da publicação da obra.', 'options' => [
                'LIBERADO PARA LIGAÇÃO'        => 'LIBERAR PARA LIGAÇÃO',
                'OBRA CANCELADA'               => 'OBRA CANCELADA',
                'OBRA INFORMADA INDEVIDAMENTE' => 'OBRA INFORMADA INDEVIDAMENTE',
                'OBRA PUBLICADA (SOLICITACAO)' => 'OBRA PUBLICADA (SOLICITACAO)',
            ]],
            'publicacao_projeto' => ['name' => 'Publicação · projeto', 'description' => 'Formulário de projeto aberto pelo controle da Publicação.', 'options' => [
                'EM CONTATO COM CLIENTE'          => '10 - EM CONTATO COM CLIENTE',
                'DEPENDE DE ORGAO EXTERNO'        => '20 - DEPENDE DE ORGÃO EXTERNO',
                'RETORNADO LEVANTAMENTO'          => '27 - RETORNADO LEVANTAMENTO',
                'EXECUCAO DE OBRAS DA EMPRESA'    => '47 - EXECUÇÃO DE OBRAS DA EMPRESA',
                'EXECUCAO DE OBRAS CUSTO EMPRESA' => '50 - EXECUÇÃO DE OBRAS CUSTO EMPRESA',
                'ORÇAMENTO ESTIMADO'              => '68 - ORÇAMENTO ESTIMADO',
                'ORÇAMENTO PRÉVIO'                => '70 - ORÇAMENTO PRÉVIO',
                'ARQUIVADO'                       => '99 - ARQUIVADO',
            ]],
            'fiscalizacao' => ['name' => 'Fiscalização', 'description' => 'Encerramento normal da Fiscalização.', 'options' => [
                'FISCALIZADO SEM PENDENCIAS' => 'Fiscalizado Sem Pendências',
                'FISCALIZADO COM PENDENCIAS' => 'Fiscalizado Com Pendências',
                'OBRA NAO EXECUTADA'         => 'Obra Não Executada',
            ]],
            'fiscalizacao_d5' => ['name' => 'Fiscalização · retorno de D5', 'description' => 'Decisão sobre a D5 devolvida pela empreiteira.', 'options' => [
                'RESOLVIDO'     => 'Resolvido',
                'NAO RESOLVIDO' => 'Não Resolvido',
            ]],
            'fiscalizacao_parcial' => ['name' => 'Fiscalização · informe parcial', 'description' => 'Decisão sobre o informe parcial.', 'options' => [
                'FISCALIZADO SEM PENDENCIAS' => 'Fiscalizado de Acordo',
                'reject'                     => 'Rejeitar Informe',
            ]],
            'pagamento' => ['name' => 'Medição/Pagamento', 'description' => 'Resultado da medição.', 'options' => [
                'LIBERACAO DE CARTA'           => 'LIBERAÇÃO DE CARTA',
                'PAGAMENTO PARCIAL'            => 'PAGAMENTO PARCIAL',
                'PAGAMENTO TOTAL COM RETENCAO' => 'PAGAMENTO TOTAL COM RETENCAO DE CARTA',
                'PAGAMENTO TOTAL'              => 'PAGAMENTO TOTAL',
            ]],
        ];
    }

    /** O que o sistema faz quando esta conclusão é gravada, ou null se ela é só informativa. */
    public static function rule(string $list, string $value): ?string
    {
        return self::RULES[$list][$value] ?? null;
    }

    /** O sistema grava ou exige este valor: a opção não pode ser desativada. */
    public static function isRequired(string $list, string $value): bool
    {
        return in_array($list, self::REQUIRED, true) && self::rule($list, $value) !== null;
    }

    public static function isClosed(string $list): bool
    {
        return in_array($list, self::CLOSED, true);
    }
}
