<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Local XLSX table writer, following the application's ZipArchive export convention. */
final class TabularXlsxExportService
{
    public static function create(string $sheetName, string $title, array $notes, array $headers, array $widths, iterable $rows, ?array $totals = null): string
    {
        if (!class_exists(ZipArchive::class)) { throw new RuntimeException('Der Excel-Export benötigt die PHP-Erweiterung ZipArchive.'); }
        $path = tempnam(sys_get_temp_dir(), 'wenzel_xlsx_');
        $xmlPath = tempnam(sys_get_temp_dir(), 'wenzel_sheet_');
        if ($path === false || $xmlPath === false) {
            if ($path !== false) { unlink($path); }
            if ($xmlPath !== false) { unlink($xmlPath); }
            throw new RuntimeException('Temporäre Excel-Datei konnte nicht angelegt werden.');
        }
        $zip = new ZipArchive();
        $opened = false;
        $stream = null;
        try {
            $stream = fopen($xmlPath, 'wb');
            if ($stream === false) { throw new RuntimeException('Excel-Tabellenblatt konnte nicht angelegt werden.'); }
            $write = static function(string $text) use ($stream): void {
                if (fwrite($stream, $text) !== strlen($text)) { throw new RuntimeException('Excel-Tabellenblatt konnte nicht geschrieben werden.'); }
            };
            $lastColumn = self::column(count($headers));
            $headerRow = count($notes) + 2;
            $firstDataRow = $headerRow + 1;
            $write('<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$headerRow.'" topLeftCell="A'.$firstDataRow.'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
            foreach ($widths as $i=>$width) { $column=$i+1; $write('<col min="'.$column.'" max="'.$column.'" width="'.(float)$width.'" customWidth="1"/>'); }
            $write('</cols><sheetData>'.self::row(1, [$title], 1, 30, [array_sum($widths)]));
            foreach ($notes as $i=>$note) { $write(self::row($i+2, [$note], 0, 38, [array_sum($widths)])); }
            $write(self::row($headerRow, $headers, 1, 34, $widths));
            $rowNumber = $headerRow;
            foreach ($rows as $row) {
                if (++$rowNumber > 1048576 - (int)($totals !== null)) { throw new RuntimeException('Zu viele Treffer für ein Excel-Blatt. Bitte die Filter eingrenzen.'); }
                $write(self::row($rowNumber, $row, 0, 30, $widths));
            }
            $lastDataRow = $rowNumber;
            if ($totals !== null) {
                $write('<row r="'.(++$rowNumber).'" ht="26" customHeight="1">');
                foreach ($totals as $i=>$value) {
                    $ref = self::column($i+1).$rowNumber;
                    if (is_int($value) && $lastDataRow >= $firstDataRow) {
                        $column = self::column($i+1);
                        $write('<c r="'.$ref.'" s="4"><f>SUM('.$column.$firstDataRow.':'.$column.$lastDataRow.')</f><v>'.$value.'</v></c>');
                    } else { $write(self::cell($ref, $value, 4)); }
                }
                $write('</row>');
            }
            $write('</sheetData><autoFilter ref="A'.$headerRow.':'.$lastColumn.$lastDataRow.'"/><mergeCells count="'.($headerRow-1).'">');
            for ($i=1;$i<$headerRow;++$i) { $write('<mergeCell ref="A'.$i.':'.$lastColumn.$i.'"/>'); }
            $write('</mergeCells></worksheet>');
            fclose($stream); $stream = null;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) { throw new RuntimeException('Excel-Datei konnte nicht geöffnet werden.'); }
            $opened = true;
            $files = [
                '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml'=>'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::xml($sheetName).'" sheetId="1" r:id="rId1"/></sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
                'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml'=>self::styles(),
            ];
            foreach ($files as $name=>$xml) {
                if (!$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)) { throw new RuntimeException('Excel-Inhalt konnte nicht geschrieben werden.'); }
            }
            if (!$zip->addFile($xmlPath, 'xl/worksheets/sheet1.xml') || !$zip->close()) { throw new RuntimeException('Excel-Datei konnte nicht abgeschlossen werden.'); }
            $opened = false;
            return $path;
        } catch (Throwable $error) {
            if ($opened) { $zip->close(); }
            unlink($path);
            throw $error;
        } finally {
            if (is_resource($stream)) { fclose($stream); }
            unlink($xmlPath);
        }
    }

    private static function row(int $number, array $values, int $style, int $height, array $widths): string
    {
        foreach ($values as $i=>$value) {
            if (!is_string($value)) { continue; }
            $lines = 0;
            foreach (explode("\n", $value) as $line) { $lines += max(1, (int)ceil(mb_strlen($line) / max(1, ($widths[$i] ?? 20) - 3))); }
            $height = max($height, min(409, $lines * 15 + 8));
        }
        $xml = '<row r="'.$number.'" ht="'.$height.'" customHeight="1">';
        foreach ($values as $i=>$value) { $xml .= self::cell(self::column($i+1).$number, $value, $style); }
        return $xml.'</row>';
    }

    private static function cell(string $ref, mixed $value, int $style): string
    {
        if ($value instanceof DateTimeInterface) {
            $date = new DateTimeImmutable($value->format('Y-m-d'), new DateTimeZone('UTC'));
            $serial = (int)(new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC')))->diff($date)->format('%r%a');
            return '<c r="'.$ref.'" s="3"><v>'.$serial.'</v></c>';
        }
        if (is_int($value)) { return '<c r="'.$ref.'" s="'.($style === 4 ? 4 : 2).'"><v>'.$value.'</v></c>'; }
        // Data is always text, never formulas: preserves leading zeros and neutralizes formula injection.
        return '<c r="'.$ref.'" t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.self::xml((string)$value).'</t></is></c>';
    }

    private static function xml(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
        return htmlspecialchars(mb_substr($text, 0, 32767), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function column(int $index): string
    {
        $name='';
        while ($index > 0) { --$index; $name=chr(65+$index%26).$name; $index=intdiv($index,26); }
        return $name;
    }

    private static function styles(): string
    {
        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF26334A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"><alignment vertical="top"/></xf><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"><alignment vertical="top"/></xf><xf numFmtId="3" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
