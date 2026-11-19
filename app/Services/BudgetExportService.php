<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Export in the layout of the template sheet „Importdatei“: header row 1 (Kostenstelle, Konto, Buchungsart,
 * Notiz = position label, Jän … Dez), one row per position with the department's cost centre. Signs as in the
 * template (revenues negative, expenses positive); expenses are entered as positive numbers since 18.11.2026,
 * so only revenues are inverted. Area notes are not exported. Empty months count as 0.
 */
final class BudgetExportService
{
    public const HEADERS = ['Kostenstelle','Konto','Buchungsart','Notiz','Jän','Feb','Mrz','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];

    /** Rows for one department: totals() of its plan (or null without plan → zeros). */
    public static function rows(string $costCenter,?array $totals): array
    {
        $rows=[];
        foreach (BudgetPositionCatalog::exportRows() as $code=>$position) {
            $series=BudgetPositionCatalog::isRevenue($code)?($totals['regions'][$code]??null):($totals['costs'][$code]??null);
            $row=[self::code($costCenter),self::code($position['account']),self::code(BudgetPositionCatalog::BOOKING_TYPE),$position['label']];
            // Vorzeichen wie die Vorlage (Detailwert × -1): Erlöse negativ; Aufwendungen werden positiv erfasst und bleiben positiv.
            $sign=BudgetPositionCatalog::isRevenue($code)?-1:1;
            for ($m=1;$m<=12;$m++) { $v=$sign*(float)($series[$m]??0); $row[]=round($v==0.0?0.0:$v,2); }
            $rows[]=$row;
        }
        return $rows;
    }

    /** Writes an .xlsx file and returns its temporary path (caller streams and deletes it). */
    public static function xlsx(string $sheetName,array $rows): string
    {
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('Der Excel-Export benötigt die PHP-Erweiterung ZipArchive.');
        $path=tempnam(sys_get_temp_dir(),'wenzel_budget_');
        if ($path===false) throw new RuntimeException('Temporäre Excel-Datei konnte nicht angelegt werden.');
        $sheet='<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="3" width="13" customWidth="1"/><col min="4" max="4" width="42" customWidth="1"/><col min="5" max="16" width="13" customWidth="1"/></cols><sheetData>';
        $sheet.=self::row(1,self::HEADERS,true);
        foreach (array_values($rows) as $i=>$row) $sheet.=self::row($i+2,$row,false);
        $sheet.='</sheetData>';
        $zip=new ZipArchive();
        try {
            if ($zip->open($path,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Excel-Datei konnte nicht geöffnet werden.');
            $files=[
                '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml'=>'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::xml(mb_substr($sheetName,0,31)).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml'=>'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
                'xl/worksheets/sheet1.xml'=>'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$sheet.'</worksheet>',
            ];
            foreach ($files as $name=>$xml) if (!$zip->addFromString($name,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)) throw new RuntimeException('Excel-Inhalt konnte nicht geschrieben werden.');
            if (!$zip->close()) throw new RuntimeException('Excel-Datei konnte nicht abgeschlossen werden.');
            return $path;
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
    }

    /** Numeric codes (2004, 4000, 1001) stay numbers as in the template; other codes stay text. */
    private static function code(string $value): int|string
    {
        return preg_match('/^[1-9]\d{0,8}$/D',$value)?(int)$value:$value;
    }

    private static function row(int $number,array $values,bool $header): string
    {
        $xml='<row r="'.$number.'">';
        foreach (array_values($values) as $i=>$value) {
            $ref=self::column($i+1).$number;
            if (is_int($value)) $xml.='<c r="'.$ref.'"'.($header?' s="1"':'').'><v>'.$value.'</v></c>';
            elseif (is_float($value)) $xml.='<c r="'.$ref.'" s="2"><v>'.number_format($value,2,'.','').'</v></c>';
            // Text is always an inline string, never a formula.
            else $xml.='<c r="'.$ref.'" t="inlineStr"'.($header?' s="1"':'').'><is><t xml:space="preserve">'.self::xml((string)$value).'</t></is></c>';
        }
        return $xml.'</row>';
    }

    private static function column(int $index): string
    {
        $name='';
        while ($index>0) { --$index; $name=chr(65+$index%26).$name; $index=intdiv($index,26); }
        return $name;
    }

    private static function xml(string $text): string
    {
        $text=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$text) ?? '';
        return htmlspecialchars($text,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
}
