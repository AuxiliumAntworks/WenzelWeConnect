<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Schreibt die leere Frachttabelle als .xlsx (Nutzerauftrag 25.11.2026, Excel-Aufbau freigegeben 25.11.2026).
 *
 * Blatt „Frachttabelle“: Angabenblock A1–A6 (Kennung, Preisart, Lademittel, Gewicht, Höhe, Notiz), Leerzeile,
 * ab Zeile 8 Zonenkopf, Zeilen für Zonenangaben, Preiszeilen, optional Hinweisspalte.
 * Bearbeitbar (gelb, nicht gesperrt): Zonenangaben, Preiszellen, Hinweisspalte, bei Mengen (FP/VP) auch die
 * Zeilenbezeichnungen in Spalte A (Nutzerentscheidung 26.11.2026). Blattschutz ohne Kennwort.
 */
final class FreightTableXlsxWriter
{
    public const SHEET_NAME = 'Frachttabelle';
    public const TABLE_START_ROW = 8;
    private const STYLE_DEFAULT = 0;
    private const STYLE_LABEL = 1;
    private const STYLE_MARKER = 2;
    private const STYLE_HEADER = 3;
    private const STYLE_ROW_LABEL = 4;
    private const STYLE_PRICE = 5;
    private const STYLE_TEXT_INPUT = 6;
    private const STYLE_NOTE = 7;

    /** @param array{info:list<array{0:string,1:string}>,zones:list<string>,zone_label:string,zone_rows:int,rows:list<string>,hint:bool} $structure */
    public static function binary(array $structure): string
    {
        if (!class_exists(\ZipArchive::class)) { throw new RuntimeException('ZipArchive fehlt.'); }
        $temporary = tempnam(sys_get_temp_dir(), 'wc-ft-');
        if ($temporary === false) { throw new RuntimeException('Temporäre Datei nicht verfügbar.'); }
        try {
            $zip = new \ZipArchive();
            if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) { throw new RuntimeException('Excel-Datei konnte nicht erstellt werden.'); }
            $zip->addFromString('[Content_Types].xml', self::contentTypes());
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets><sheet name="'.self::SHEET_NAME.'" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', self::styles());
            $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($structure));
            $zip->close();
            $binary = file_get_contents($temporary);
            if (!is_string($binary) || $binary === '') { throw new RuntimeException('Excel-Datei ist leer.'); }
            return $binary;
        } finally {
            @unlink($temporary);
        }
    }

    public static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) { $name = chr(65 + ($index - 1) % 26).$name; }
        return $name;
    }

    private static function sheet(array $structure): string
    {
        $zoneCount = count($structure['zones']);
        $lastColumn = $zoneCount + ($structure['hint'] ? 1 : 0);
        $rows = [];
        $rows[1] = [self::cell(0, 1, FreightTableGeneratorService::MARKER, self::STYLE_MARKER)];
        $line = 2;
        foreach ($structure['info'] as [$label, $value]) {
            $rows[$line] = [self::cell(0, $line, $label, self::STYLE_LABEL), self::cell(1, $line, $value, $label === 'Notiz' ? self::STYLE_NOTE : self::STYLE_DEFAULT)];
            $line++;
        }
        $noteRow = $line - 1;
        $row = self::TABLE_START_ROW;
        $header = [self::cell(0, $row, '', self::STYLE_HEADER)];
        foreach ($structure['zones'] as $index => $zone) { $header[] = self::cell($index + 1, $row, $zone, self::STYLE_HEADER); }
        if ($structure['hint']) { $header[] = self::cell($zoneCount + 1, $row, 'Hinweis', self::STYLE_HEADER); }
        $rows[$row] = $header;
        for ($i = 0; $i < (int)$structure['zone_rows']; $i++) {
            $row++;
            $cells = [self::cell(0, $row, (string)$structure['zone_label'], self::STYLE_ROW_LABEL)];
            for ($zone = 1; $zone <= $zoneCount; $zone++) { $cells[] = self::cell($zone, $row, null, self::STYLE_TEXT_INPUT); }
            $rows[$row] = $cells;
        }
        // Nutzerentscheidung 26.11.2026: Mengenbezeichnungen (FP/VP) bearbeitbar, Gewichtsstufen bleiben gesperrt.
        $labelStyle = !empty($structure['label_editable']) ? self::STYLE_TEXT_INPUT : self::STYLE_ROW_LABEL;
        foreach ($structure['rows'] as $label) {
            $row++;
            $cells = [self::cell(0, $row, $label, $labelStyle)];
            for ($zone = 1; $zone <= $zoneCount; $zone++) { $cells[] = self::cell($zone, $row, null, self::STYLE_PRICE); }
            if ($structure['hint']) { $cells[] = self::cell($zoneCount + 1, $row, null, self::STYLE_TEXT_INPUT); }
            $rows[$row] = $cells;
        }
        $noteLines = max(1, substr_count((string)$structure['info'][count($structure['info']) - 1][1], "\n") + 1);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $xml .= '<dimension ref="A1:'.self::column(max(1, $lastColumn)).$row.'"/>';
        $xml .= '<sheetViews><sheetView workbookViewId="0"><pane xSplit="1" ySplit="'.self::TABLE_START_ROW.'" topLeftCell="B'.(self::TABLE_START_ROW + 1).'" activePane="bottomRight" state="frozen"/><selection pane="bottomRight" activeCell="B'.(self::TABLE_START_ROW + 1).'" sqref="B'.(self::TABLE_START_ROW + 1).'"/></sheetView></sheetViews>';
        $xml .= '<sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="1" width="24" customWidth="1"/>';
        if ($zoneCount > 0) { $xml .= '<col min="2" max="'.($zoneCount + 1).'" width="14" customWidth="1"/>'; }
        if ($structure['hint']) { $xml .= '<col min="'.($zoneCount + 2).'" max="'.($zoneCount + 2).'" width="32" customWidth="1"/>'; }
        $xml .= '</cols><sheetData>';
        ksort($rows);
        foreach ($rows as $number => $cells) {
            $height = $number === $noteRow && $noteLines > 1 ? ' ht="'.min(409, 15 * $noteLines).'" customHeight="1"' : '';
            $xml .= '<row r="'.$number.'"'.$height.'>'.implode('', $cells).'</row>';
        }
        $xml .= '</sheetData>';
        $xml .= '<sheetProtection sheet="1" objects="1" scenarios="1"/>';
        if ($lastColumn >= 2) { $xml .= '<mergeCells count="1"><mergeCell ref="B'.$noteRow.':'.self::column($lastColumn).$noteRow.'"/></mergeCells>'; }
        $xml .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup orientation="landscape" paperSize="9" fitToHeight="0"/>';
        return $xml.'</worksheet>';
    }

    private static function cell(int $column, int $row, ?string $value, int $style): string
    {
        $reference = self::column($column).$row;
        if ($value === null || $value === '') { return '<c r="'.$reference.'" s="'.$style.'"/>'; }
        $text = htmlspecialchars(preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
    }

    private static function styles(): string
    {
        $locked = '<protection locked="1"/>';
        $open = '<protection locked="0"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE7EBF0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFBFC7D1"/></left><right style="thin"><color rgb="FFBFC7D1"/></right><top style="thin"><color rgb="FFBFC7D1"/></top><bottom style="thin"><color rgb="FFBFC7D1"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyProtection="1">'.$locked.'</xf>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1" applyProtection="1"><alignment vertical="top"/>'.$locked.'</xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyProtection="1">'.$locked.'</xf>'
            .'<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1" applyProtection="1"><alignment horizontal="center" vertical="center"/>'.$locked.'</xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1" applyProtection="1"><alignment vertical="center"/>'.$locked.'</xf>'
            .'<xf numFmtId="164" fontId="0" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyProtection="1">'.$open.'</xf>'
            .'<xf numFmtId="49" fontId="0" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1" applyProtection="1"><alignment vertical="top" wrapText="1"/>'.$open.'</xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1" applyProtection="1"><alignment vertical="top" wrapText="1"/>'.$locked.'</xf>'
            .'</cellXfs><cellStyles count="1"><cellStyle name="Standard" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    }
}
