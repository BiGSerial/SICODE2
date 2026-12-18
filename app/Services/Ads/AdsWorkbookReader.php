<?php

namespace App\Services\Ads;

use App\Support\Errors\ErrorCode;
use XMLReader;
use ZipArchive;

/**
 * Lê a aba "ADS" de uma planilha de ADS (.xlsx/.xlsm) direto do XML do pacote, sem PhpSpreadsheet: só as abas "ADS" e
 * "Check-list" são abertas (as fotos e as outras 12 abas nem são descompactadas) e o valor usado é o que o Excel salvou
 * calculado. As colunas são achadas pelo nome do cabeçalho (em qualquer ordem, com sinônimos, procurado nas primeiras linhas),
 * então a planilha do fiscal pode ter colunas a mais ou em outra posição.
 *
 * Linha válida: código de material preenchido (vazio e #N/A ficam de fora). Adicional e Devolvido vêm com sinal
 * (Aplicado − Planejado e o inverso); a parte positiva de cada um é a quantidade adicionada/removida.
 */
class AdsWorkbookReader
{
    public const SHEET = 'ADS';

    public const CHECKLIST = 'Check-list';

    /**
     * Valem as colunas visíveis da aba ADS, de "Oper." a "Valor". Coluna oculta só entra quando o campo não existe em nenhuma
     * visível (no modelo de SP a "Valor" vem oculta): o nome tem de bater com o campo, e a visível sempre ganha. Ordem e
     * OrdemOper. não são campos e nunca são lidas (a ordem vem do Check-list).
     *
     * Nomes aceitos por campo, já normalizados (sem acento, pontuação nem maiúscula; ver normalize()): a coluna pode estar em
     * qualquer posição e com qualquer um desses nomes. Nome igual em duas colunas visíveis: vale a primeira.
     */
    private const HEADERS = [
        'operation'             => ['oper', 'operacao', 'op', 'cod operacao', 'codigo operacao', 'codigo da operacao'],
        'operation_description' => ['descricao da operacao', 'descricao operacao', 'desc operacao', 'desc da operacao', 'operacao descricao'],
        'material'              => ['codigo', 'cod', 'codigo material', 'cod material', 'codigo do material', 'cod do material', 'material', 'cod sap', 'codigo sap'],
        'material_description'  => ['descricao', 'descricao material', 'descricao do material', 'desc material', 'desc do material', 'texto breve'],
        'unit'                  => ['unid', 'unidade', 'un', 'und', 'um', 'unid medida', 'unidade de medida'],
        'planned'               => ['planejado', 'qtd planejada', 'qtde planejada', 'quantidade planejada', 'previsto', 'qtd prevista', 'qtde prevista'],
        'applied'               => ['aplicado', 'qtd aplicada', 'qtde aplicada', 'quantidade aplicada', 'executado', 'realizado', 'qtd executada'],
        'added'                 => ['adicional', 'adicionado', 'acrescimo', 'acrescido', 'qtd adicional'],
        'removed'               => ['devolvido', 'devolucao', 'retirado', 'removido', 'qtd devolvida'],
        'total_material'        => ['valor', 'valor total', 'total', 'vlr total', 'vlr', 'valor r'],
        // Preço unitário (no modelo da EDP, ocultas): só para calcular o total quando a "Valor" vem com erro.
        'unit_price_material' => ['valor material', 'valor unitario', 'vlr unitario', 'preco unitario', 'valor unit material'],
        'unit_price_service'  => ['valor servico', 'valor unit servico', 'preco servico'],
    ];

    /** Nome do campo na mensagem de erro (cabeçalho do modelo da EDP). */
    private const LABELS = [
        'operation' => 'Oper.', 'material' => 'Código', 'planned' => 'Planejado', 'applied' => 'Aplicado', 'total_material' => 'Valor',
    ];

    /** O cabeçalho é procurado nas primeiras linhas da aba (a planilha pode ter título acima). */
    private const HEADER_SCAN_ROWS = 15;

    /**
     * Check-list: G4 = Nota / OV, G9 = Nº Projeto, G11 = Ordem/Diagrama. A ordem da ADS é a do Check-list (G11): as colunas
     * "Ordem" e "OrdemOper." da aba ADS ficam ocultas e vêm copiadas do modelo de outra obra, por isso não são lidas.
     */
    private const CHECKLIST_CELLS = ['G4', 'G9', 'G11'];

    /**
     * @return array{rows: list<array<string, mixed>>, checklist: array<string, string>}
     */
    public function read(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAdsWorkbook, 'O arquivo não é uma planilha do Excel (.xlsx).');
        }

        try {
            $sheets  = $this->sheetPaths($zip);
            $strings = $this->sharedStrings($zip);

            $adsSheet       = $this->findSheet($sheets, ['ads'], '/^ads( \\d+)?$/');
            $checklistSheet = $this->findSheet($sheets, ['check list', 'checklist'], null);

            if ($adsSheet === null) {
                throw AdsComponentsException::of(ErrorCode::AdsNotAdsWorkbook, 'A planilha não tem a aba "ADS".');
            }

            $hidden = [];
            $rows   = $this->rows($zip, $adsSheet, $strings, null, $hidden);

            $checklist = [];

            if ($checklistSheet !== null) {
                foreach ($this->rows($zip, $checklistSheet, $strings, 12) as $cells) {
                    foreach (self::CHECKLIST_CELLS as $coord) {
                        [$col, $line] = [preg_replace('/\d+/', '', $coord), (int) preg_replace('/\D+/', '', $coord)];

                        if ($cells['#'] === $line && isset($cells[$col])) {
                            $checklist[$coord] = trim((string) $cells[$col]);
                        }
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return ['rows' => $this->items($rows, $hidden), 'checklist' => $checklist];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, true>        $hidden colunas ocultas da aba (letra => true)
     */
    private function items(array $rows, array $hidden = []): array
    {
        // Linha do cabeçalho: entre as primeiras, a que reconhece mais colunas (tem de ter as obrigatórias).
        $best = ['index' => null, 'map' => []];

        foreach (array_slice($rows, 0, self::HEADER_SCAN_ROWS, true) as $index => $cells) {
            $visible = array_diff_key($cells, $hidden);
            $map     = $this->headerMap($visible);
            // Campo que nenhuma coluna visível trouxe: aceita a oculta de mesmo nome (visível sempre ganha).
            $map += array_filter($this->headerMap(array_intersect_key($cells, $hidden) + ['#' => $cells['#']]), fn ($key) => !in_array($key, $map, true));

            if (count($map) > count($best['map'])) {
                $best = ['index' => $index, 'map' => $map];
            }
        }

        $map     = $best['map'];
        $missing = array_diff(array_keys(self::LABELS), $map);

        if ($best['index'] === null || $missing) {
            throw AdsComponentsException::of(
                ErrorCode::AdsNotAdsWorkbook,
                'A aba "ADS" não tem o cabeçalho esperado (falta: ' . implode(', ', array_map(fn ($k) => self::LABELS[$k], $missing)) . ').',
            );
        }

        $rows = array_slice($rows, $best['index'] + 1);

        // Operações escritas limpas (4 dígitos) nesta aba: resolvem as compostas ("180-2000", "2000-0180").
        $operationCol = array_search('operation', $map, true);
        $known        = [];

        foreach ($rows as $cells) {
            $raw = $this->code($cells[$operationCol] ?? null);

            if ($raw !== null && preg_match('/^\d{4}$/', $raw)) {
                $known[$raw] = true;
            }
        }

        $items = [];

        foreach ($rows as $cells) {
            $row = ['row_number' => (int) $cells['#']];

            foreach ($map as $col => $key) {
                $row[$key] = $cells[$col] ?? null;
            }

            $totalCol   = array_search('total_material', $map, true);
            $totalError = $totalCol !== false && isset($cells['!'][$totalCol]);

            $material = $this->code($row['material']);

            if ($material === null) {
                continue;
            }

            $planned = $this->number($row['planned']);
            $applied = $this->number($row['applied']);
            $added   = max(0.0, $this->number($row['added'] ?? null));
            $removed = max(0.0, $this->number($row['removed'] ?? null));

            if (!array_key_exists('added', $row) && !array_key_exists('removed', $row)) {
                $added   = max(0.0, $applied - $planned);
                $removed = max(0.0, $planned - $applied);
            }

            // "Valor" com erro na planilha: calcula por Aplicado × preço unitário (material ou serviço), se houver; senão fica sem valor.
            $total   = $totalError ? $this->totalFromUnitPrice($row, $applied) : round($this->number($row['total_material']), 2);
            $divisor = round($planned + $added - $removed, 6);

            $items[] = [
                'row_number'            => $row['row_number'],
                'operation'             => $this->operation($row['operation'], $known),
                'operation_description' => $this->text($row['operation_description'] ?? null, 255),
                'material'              => $material,
                'material_description'  => $this->text($row['material_description'] ?? null, 255),
                'unit'                  => $this->text($row['unit'] ?? null, 20),
                'order'                 => null, // vem do Check-list (G11), no AdsExtractionService
                'planned'               => $planned,
                'applied'               => $applied,
                'added'                 => $added,
                'removed'               => $removed,
                'total_material'        => $total,
                'unit_cost'             => $total !== null && abs($divisor) > 0.0000001 ? round($total / $divisor, 6) : null,
            ];
        }

        return $items;
    }

    /** @return array<string, string> nome da aba => caminho no pacote */
    private function sheetPaths(ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels     = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $rels === false) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAdsWorkbook, 'O arquivo não é uma planilha do Excel (.xlsx).');
        }

        $targets = [];
        preg_match_all('/<Relationship\b[^>]*>/', $rels, $m);

        foreach ($m[0] as $tag) {
            if (preg_match('/\bId="([^"]+)"/', $tag, $id) && preg_match('/\bTarget="([^"]+)"/', $tag, $target)) {
                $path            = ltrim($target[1], '/');
                $targets[$id[1]] = str_starts_with($path, 'xl/') ? $path : 'xl/' . $path;
            }
        }

        $sheets = [];
        preg_match_all('/<sheet\b[^>]*>/', $workbook, $m);

        foreach ($m[0] as $tag) {
            if (preg_match('/\bname="([^"]+)"/', $tag, $name) && preg_match('/\br:id="([^"]+)"/', $tag, $rid) && isset($targets[$rid[1]])) {
                $sheets[trim(html_entity_decode($name[1], ENT_QUOTES | ENT_XML1, 'UTF-8'))] = $targets[$rid[1]];
            }
        }

        return $sheets;
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $reader = new XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $strings = [];

        // Vai à primeira <si> e segue de irmã em irmã (next() já pula o conteúdo de cada uma).
        while ($reader->read() && $reader->localName !== 'si') {
        }

        while ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
            $strings[] = $this->siText($reader->readOuterXml());

            if (!$reader->next('si')) {
                break;
            }
        }

        $reader->close();

        return $strings;
    }

    private function siText(string $xml): string
    {
        $xml = preg_replace('/<rPh\b.*?<\/rPh>/s', '', $xml); // leitura fonética (japonês) não é texto da célula
        preg_match_all('/<t\b[^>]*>(.*?)<\/t>/s', $xml, $m);

        return html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * @param  list<string>  $strings
     * @return list<array<string, mixed>> uma entrada por linha: coluna => valor, mais '#' => número da linha
     */
    /** @param array<string, true>|null $hidden recebe as colunas ocultas da aba (<col hidden="1">), letra => true */
    private function rows(ZipArchive $zip, string $sheetPath, array $strings, ?int $maxRow = null, ?array &$hidden = null): array
    {
        $xml = $zip->getFromName($sheetPath);

        if ($xml === false) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAdsWorkbook, 'A aba "ADS" está vazia ou danificada.');
        }

        $reader = new XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);

        $rows   = [];
        $row    = null;
        $col    = null;
        $type   = null;
        $hidden = [];

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'col':
                        if (in_array($reader->getAttribute('hidden'), ['1', 'true'], true)) {
                            foreach (range((int) $reader->getAttribute('min'), (int) $reader->getAttribute('max')) as $index) {
                                $hidden[$this->columnLetters($index)] = true;
                            }
                        }

                        break;
                    case 'row':
                        $number = (int) $reader->getAttribute('r');

                        if ($maxRow !== null && $number > $maxRow) {
                            break 2;
                        }
                        $row = ['#' => $number];

                        if ($reader->isEmptyElement) {
                            $row = null;
                        }

                        break;
                    case 'c':
                        $col  = preg_replace('/\d+/', '', (string) $reader->getAttribute('r'));
                        $type = $reader->getAttribute('t');

                        break;
                    case 'v':
                        if ($row !== null && $col !== null) {
                            $value     = $reader->readString();
                            $row[$col] = match ($type) {
                                's'     => $strings[(int) $value] ?? null,
                                'e'     => null, // #N/A, #VALUE!… (marcada em '!' para distinguir de célula vazia)
                                default => $value,
                            };

                            if ($type === 'e') {
                                $row['!'][$col] = true;
                            }
                        }

                        break;
                    case 'is':
                        if ($row !== null && $col !== null) {
                            $row[$col] = $this->siText($reader->readOuterXml());
                        }

                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row' && $row !== null) {
                $rows[] = $row;
                $row    = null;
            }
        }

        $reader->close();

        return $rows;
    }

    /** Cabeçalho comparável: sem acento, sem pontuação, minúsculo e com espaços simples ("Descrição da Operação" → "descricao da operacao"). */
    private function normalize(string $label): string
    {
        $label = mb_strtolower($label);
        $label = strtr($label, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ì' => 'i',
            'ó'                     => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'º' => 'o', 'ª' => 'a']);
        $label = preg_replace('/[^a-z0-9]+/', ' ', $label);

        return trim(preg_replace('/\s+/', ' ', $label));
    }

    /** @return array<string, string> coluna => campo, para uma linha candidata a cabeçalho */
    private function headerMap(array $cells): array
    {
        $map = [];

        foreach ($cells as $col => $label) {
            if ($col === '#' || $col === '!' || !is_scalar($label) || is_numeric($label)) {
                continue;
            }
            $name = $this->normalize((string) $label);

            foreach (self::HEADERS as $key => $names) {
                if (in_array($name, $names, true) && !in_array($key, $map, true)) {
                    $map[$col] = $key;

                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Aba pelo nome, sem ligar para maiúscula, acento, espaço ou pontuação ("ADS ", "ads", "ADS (2)"; "Check-list", "CHECKLIST").
     *
     * @param array<string, string> $sheets
     */
    private function findSheet(array $sheets, array $names, ?string $pattern): ?string
    {
        $normalized = [];

        foreach ($sheets as $name => $path) {
            $normalized[$this->normalize($name)] ??= $path;
        }

        foreach ($names as $name) {
            if (isset($normalized[$name])) {
                return $normalized[$name];
            }
        }

        foreach ($normalized as $name => $path) {
            if ($pattern !== null && preg_match($pattern, $name)) {
                return $path;
            }
        }

        return null;
    }

    /** Total pelo preço unitário da planilha (material ou serviço, o que tiver valor); sem preço: null (valor desconhecido). */
    private function totalFromUnitPrice(array $row, float $applied): ?float
    {
        foreach (['unit_price_material', 'unit_price_service'] as $key) {
            $price = $this->number($row[$key] ?? null);

            if ($price > 0) {
                return round($applied * $price, 2);
            }
        }

        return null;
    }

    /**
     * Operação: o código de 4 dígitos do SAP (2000, 2010…). A parceira às vezes junta o item ou a ordem ("180-2000", "190-2000",
     * "2000-180", "2000-0180", "OP 2000"): o resto é descartado. Entre os grupos de 4 dígitos vence o já conhecido na própria
     * planilha (operação escrita limpa em outra linha); sem conhecido, o que não começa com 0 ("0180" é o Item). 3 dígitos nunca
     * é operação. Sem grupo de 4 dígitos, fica o que veio.
     *
     * @param array<string, true> $known operações limpas (só 4 dígitos) da mesma aba
     */
    private function operation(mixed $value, array $known = []): string
    {
        $code = $this->code($value);

        if ($code === null) {
            return '—';
        }

        if (preg_match('/^\d{4}$/', $code)) {
            return $code;
        }

        preg_match_all('/\d+/', $code, $m);
        $candidates = array_values(array_filter($m[0], fn ($g) => strlen($g) === 4));

        if ($candidates === []) {
            return $code;
        }

        foreach ($candidates as $candidate) {
            if (isset($known[$candidate])) {
                return $candidate;
            }
        }

        foreach ($candidates as $candidate) {
            if ($candidate[0] !== '0') {
                return $candidate;
            }
        }

        return end($candidates);
    }

    private function code(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || str_starts_with($value, '#')) {
            return null;
        }

        // Número salvo como 1.0057221E7 ou 10057221.0 volta a ser código.
        if (is_numeric($value) && (str_contains($value, 'E') || str_contains($value, 'e') || str_ends_with($value, '.0'))) {
            $value = number_format((float) $value, 0, '', '');
        }

        return mb_substr($value, 0, 30);
    }

    private function number(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        $value = str_replace(['R$', ' '], '', (string) $value);

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function text(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** 1 → A, 27 → AA. */
    private function columnLetters(int $index): string
    {
        $letters = '';

        while ($index > 0) {
            $index--;
            $letters = chr(65 + $index % 26) . $letters;
            $index   = intdiv($index, 26);
        }

        return $letters;
    }
}
