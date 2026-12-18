<?php

namespace Tests\Support;

use ZipArchive;

/**
 * Monta uma ADS mínima (.xlsx) no formato da planilha real: aba "Check-list" com a Nota em G4/G9 e a Ordem/Diagrama em G11 e aba "ADS" com o
 * cabeçalho da linha 1 (A–Q). Linhas: [oper, desc oper, código, desc, unid, planejado, aplicado, valor, ordem|null, tipo do código].
 * Adicional/Devolvido saem com sinal, como as fórmulas da planilha (J = I − H, K = H − I). Dados fictícios.
 */
final class AdsWorkbookFactory
{
    public static function make(array $rows, string $noteInChecklist = '999', array $extraHeaders = [], ?string $checklistOrder = null): string
    {
        // Ordem/Diagrama do Check-list (G11): por padrão, as ordens das linhas (que também vão nas colunas ocultas da aba ADS).
        $checklistOrder ??= implode(' ', array_unique(array_filter(array_map(fn ($r) => $r[8] ?? null, $rows))));

        $esc  = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);
        $str  = fn ($ref, $v) => '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc($v) . '</t></is></c>';
        $num  = fn ($ref, $v) => '<c r="' . $ref . '"><v>' . $v . '</v></c>';
        $fstr = fn ($ref, $v) => '<c r="' . $ref . '" t="str"><f>X</f><v>' . $esc($v) . '</v></c>';

        $headers = ['A' => 'ID', 'B' => 'Item', 'C' => 'Oper.', 'D' => 'Descrição da Operação', 'E' => 'Código', 'F' => 'Descrição', 'G' => 'Unid.',
            'H'         => 'Planejado', 'I' => 'Aplicado', 'J' => 'Adicional', 'K' => 'Devolvido ', 'L' => 'Valor', 'M' => 'Valor Serviço',
            'N'         => 'OrdemOper.', 'O' => 'Planejado', 'P' => 'Ordem', 'Q' => 'Valor Material'];
        $headers = array_replace($headers, $extraHeaders);

        $xml = '<row r="1">' . implode('', array_map(fn ($c, $h) => $str($c . '1', $h), array_keys($headers), $headers)) . '</row>';

        foreach ($rows as $i => $r) {
            $n                                                                      = $i + 2;
            [$op, $opDesc, $code, $desc, $unit, $planned, $applied, $total, $order] = $r;
            $codeCell                                                               = ($r[9] ?? null) === 'error' ? '<c r="E' . $n . '" t="e"><v>#N/A</v></c>' : $num('E' . $n, $code);
            $xml .= '<row r="' . $n . '">' . $num('A' . $n, $n) . $num('C' . $n, $op) . $fstr('D' . $n, $opDesc) . $codeCell . $fstr('F' . $n, $desc) . $fstr('G' . $n, $unit)
                . ($planned === null ? '' : $num('H' . $n, $planned)) . $num('I' . $n, $applied) . $num('J' . $n, $applied - (float) $planned) . $num('K' . $n, (float) $planned - $applied)
                . $num('L' . $n, $total) . $fstr('M' . $n, '0') . ($order ? $str('N' . $n, $order . $op) . $num('P' . $n, $order) : '') . '</row>';
        }

        $sheet = fn ($data, $cols = '') => '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $cols . '<sheetData>' . $data . '</sheetData></worksheet>';
        // Como na planilha real: Item (B) e de Valor Serviço a Valor Material (M a Q) ficam ocultas.
        $hiddenCols = '<cols><col min="2" max="2" hidden="1"/><col min="13" max="17" hidden="1"/></cols>';

        $checklistXml = '<row r="4">' . $str('C4', 'Nota / OV :') . $num('G4', $noteInChecklist) . '</row><row r="9">' . $str('G9', 'D/1 ' . $noteInChecklist . '-CIDADE') . '</row><row r="11">' . $str('C11', 'Ordem/Diagrama :') . ($checklistOrder !== '' ? $num('G11', $checklistOrder) : '') . '</row>';

        return self::pack($sheet($checklistXml), $sheet($xml, $hiddenCols));

    }

    /**
     * Planilha livre para testar a leitura tolerante: cabeçalho na linha `$headerRow`, colunas e nomes à escolha.
     *
     * @param array<string, string>             $headers   coluna => nome do cabeçalho
     * @param list<array<string, string|float>> $rows      coluna => valor (número ou texto)
     * @param list<string>                      $hidden    colunas ocultas
     */
    public static function custom(array $headers, array $rows, string $order, int $headerRow = 1, string $adsSheetName = 'ADS', array $hidden = []): string
    {
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);
        // "#VALUE!", "#N/A"…: célula de erro, como o Excel salva (t="e").
        $cell = fn ($ref, $v) => match (true) {
            is_numeric($v)                                                        => '<c r="' . $ref . '"><v>' . $v . '</v></c>',
            in_array($v, ['#VALUE!', '#N/A', '#REF!', '#DIV/0!', '#NAME?'], true) => '<c r="' . $ref . '" t="e"><v>' . $esc($v) . '</v></c>',
            default                                                               => '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc($v) . '</t></is></c>',
        };
        $line = fn (int $n, array $cells) => '<row r="' . $n . '">' . implode('', array_map(fn ($c, $v) => $cell($c . $n, $v), array_keys($cells), $cells)) . '</row>';

        $xml = ($headerRow > 1 ? $line(1, ['A' => 'ANÁLISE DE DIFERENÇA DE SERVIÇO']) : '') . $line($headerRow, $headers);

        foreach ($rows as $i => $r) {
            $xml .= $line($headerRow + 1 + $i, $r);
        }

        $cols  = $hidden === [] ? '' : '<cols>' . implode('', array_map(fn ($c) => '<col min="' . (ord($c) - 64) . '" max="' . (ord($c) - 64) . '" hidden="1"/>', $hidden)) . '</cols>';
        $sheet = fn ($data, $c = '') => '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $c . '<sheetData>' . $data . '</sheetData></worksheet>';

        return self::pack($sheet($line(11, ['C' => 'Ordem/Diagrama :', 'G' => $order])), $sheet($xml, $cols), $adsSheetName);
    }

    private static function pack(string $checklist, string $ads, string $adsSheetName = 'ADS'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ads-test-') . '.xlsx';
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . '<sheet name="Check-list" sheetId="1" r:id="rId1"/><sheet name="' . htmlspecialchars($adsSheetName, ENT_XML1) . '" sheetId="3" r:id="rId3"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId3" Type="worksheet" Target="worksheets/sheet3.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $checklist);
        $zip->addFromString('xl/worksheets/sheet3.xml', $ads);
        $zip->close();

        return $path;
    }
}
