<?php

namespace App\Support\Search;

/**
 * O vocabulário da busca de telas (docs/BUSCA_DE_TELAS.md): palavras que não dizem nada e palavras que o pessoal usa para a mesma coisa.
 * Sem acento e no singular; quem normaliza o que foi digitado é o resources/js/search/rank.js.
 */
final class SearchVocabulary
{
    public const STOPWORDS = [
        'a', 'o', 'as', 'os', 'um', 'uma', 'de', 'do', 'da', 'dos', 'das', 'em', 'no', 'na', 'nos', 'nas', 'para', 'pra', 'pro', 'por', 'pelo', 'pela', 'com', 'e', 'ou', 'que', 'se', 'ao', 'aos',
        'eu', 'me', 'meu', 'minha', 'meus', 'minhas', 'onde', 'aonde', 'como', 'qual', 'quais', 'quando', 'cade', 'fica', 'ficam', 'esta', 'estao', 'tem', 'acho', 'encontro', 'encontrar', 'achar', 'vejo', 'ver', 'faco', 'fazer', 'faz', 'posso',
        'quero', 'preciso', 'consigo', 'abro', 'tela', 'telas', 'menu', 'pagina', 'sistema', 'sicode', 'isso', 'esse', 'essa', 'aqui', 'la', 'ir', 'vou',
    ];

    /** Expressão => como ela é tratada na busca (vale para o que a pessoa digita e para os textos das telas). */
    public const PHRASES = [
        'retorno interno'  => 'ri', 'retornos internos' => 'ri', 'nota d5' => 'd5', 'notas d5' => 'd5', 'bt zero' => 'btzero', 'auto atribuicao' => 'autoatribuicao', 'auto atribuir' => 'assumir', 'pre analise' => 'preanalise',
        'sala de controle' => 'wall', 'orgao externo' => 'orgao', 'orgaos externos' => 'orgao', 'entidade externa' => 'orgao',
    ];

    /** Cada linha são palavras que valem uma pela outra. */
    public const SYNONYMS = [
        ['obra', 'nota', 'ov', 'ordem'],
        ['ri', 'devolver', 'devolucao', 'devolvido', 'devolvi', 'retorno'],
        ['medicao', 'pagamento', 'medir', 'pagar'],
        ['empreiteira', 'parceira', 'parceiro', 'empresa', 'contratada', 'fornecedor'],
        ['fila', 'lista', 'pilha', 'listagem'],
        ['buscar', 'busca', 'procurar', 'pesquisar', 'pesquisa', 'consulta', 'consultar', 'localizar'],
        ['painel', 'dashboard', 'indicador', 'grafico', 'numero'],
        ['historico', 'antigo', 'concluido', 'encerrado', 'feito', 'finalizado'],
        ['despacho', 'despachar', 'atribuir', 'atribuicao', 'distribuir'],
        ['reclamacao', 'cip', 'protesto', 'reclamar'],
        ['rejeitado', 'recusado', 'reprovado', 'rejeicao', 'recusa'],
        ['excel', 'planilha', 'exportar', 'relatorio'],
        ['desenho', 'projeto', 'projetar', 'desenhista'],
        ['fiscalizacao', 'fiscal', 'fiscalizar'],
        ['contratacao', 'contratar', 'contrato'],
        ['usuario', 'pessoa', 'colaborador', 'funcionario'],
        ['senha', 'password'],
        ['arquivo', 'anexo', 'documento', 'foto'],
        ['transferir', 'transferencia', 'passar'],
        ['motivo', 'categoria', 'subcategoria', 'catalogo'],
        ['prazo', 'vencimento', 'atrasado', 'vencido'],
        ['deposito', 'depositar'],
        ['cancelar', 'cancelamento', 'cancelado'],
        ['informe', 'informar', 'informado'],
        ['encerramento', 'encerrar'],
        ['configuracao', 'configurar', 'parametro'],
        ['juridico', 'processo', 'judicial', 'advogado'],
        ['wall', 'tv', 'telao'],
    ];

    /** @return array{stop: list<string>, phrases: array<string, string>, synonyms: list<list<string>>} */
    public static function toArray(): array
    {
        return ['stop' => self::STOPWORDS, 'phrases' => self::PHRASES, 'synonyms' => self::SYNONYMS];
    }
}
