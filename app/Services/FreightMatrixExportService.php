<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

final class FreightMatrixExportService
{
    public static function xmlValue(string $value): string {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    public static function columnName(int $index): string {
        $index++;
        $name = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod) . $name;
            $index = (int)(($index - $mod - 1) / 26);
        }
        return $name;
    }

    public static function sheetXml(array $rows): string {
        $maxColumns = 1;
        foreach ($rows as $row) { $maxColumns = max($maxColumns, count((array)$row)); }
        $lastColumn = self::columnName($maxColumns - 1);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols><col min="1" max="1" width="10" customWidth="1"/><col min="2" max="2" width="22" customWidth="1"/><col min="3" max="3" width="34" customWidth="1"/><col min="4" max="5" width="14" customWidth="1"/><col min="6" max="8" width="18" customWidth="1"/></cols>'
            .'<sheetData>';
        foreach ($rows as $rIndex => $row) {
            $excelRow = $rIndex + 1;
            $sheet .= '<row r="'.$excelRow.'">';
            foreach (array_values($row) as $cIndex => $value) {
                $ref = self::columnName($cIndex).$excelRow;
                $sheet .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.self::xmlValue((string)$value).'</t></is></c>';
            }
            $sheet .= '</row>';
        }
        return $sheet.'</sheetData><autoFilter ref="A1:'.$lastColumn.max(1, count($rows)).'"/></worksheet>';
    }

    public static function download(string $filename, array $rows): void {
        if (!class_exists('ZipArchive')) {
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="'.str_replace('"', '', preg_replace('/\.xlsx$/i', '.xls', $filename)).'"');
            header('X-Content-Type-Options: nosniff');
            echo "\xEF\xBB\xBF";
            foreach ($rows as $row) {
                echo implode("\t", array_map(static fn($v) => str_replace(["\t","\r","\n"], ' ', (string)$v), $row))."\r\n";
            }
            exit;
        }
    
        $tmp = tempnam(sys_get_temp_dir(), 'wz_zm_xlsx_');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Excel-Datei konnte nicht erzeugt werden.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Zonenmodelle" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($rows));
        $zip->close();
    
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Length: '.filesize($tmp));
        header('Content-Disposition: attachment; filename="'.str_replace('"', '', $filename).'"');
        header('X-Content-Type-Options: nosniff');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    public static function zoneModelRows(PDO $pdo, string $countryFilter = '', string $q = '', int $modelId = 0): array {
        $rows = [['Land','Absendeort','Zonenmodell','Paketversand','Zone','Zonenname','PLZ von','PLZ bis','Bezeichnung']];
        $where = [];
        $params = [];
        if ($modelId > 0) { $where[] = 'zm.id = :model_id'; $params[':model_id'] = $modelId; }
        if ($countryFilter !== '') { $where[] = 'zm.country_code = :country'; $params[':country'] = $countryFilter; }
        if ($q !== '') { $where[] = '(zm.name LIKE :q OR zm.sender_location_label LIKE :q OR zm.description LIKE :q)'; $params[':q'] = '%'.$q.'%'; }
        $whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';
        $sql = 'SELECT zm.country_code, zm.name AS model_name, zm.sender_location_label, zm.is_parcel_shipping, z.zone_number, z.zone_name, r.plz_from, r.plz_to, r.label
            FROM freight_zone_models zm
            LEFT JOIN freight_zone_model_zones z ON z.zone_model_id=zm.id
            LEFT JOIN freight_zone_model_plz_ranges r ON r.zone_id=z.id
            '.$whereSql.'
            ORDER BY zm.country_code, zm.sender_location_label, zm.name, CAST(z.zone_number AS UNSIGNED), z.sort_order, r.sort_order, r.plz_from, r.plz_to';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                (string)($row['country_code'] ?? ''),
                (string)($row['sender_location_label'] ?? ''),
                (string)($row['model_name'] ?? ''),
                !empty($row['is_parcel_shipping']) ? 'Ja' : 'Nein',
                (string)($row['zone_number'] ?? ''),
                (string)($row['zone_name'] ?? ''),
                (string)($row['plz_from'] ?? ''),
                (string)($row['plz_to'] ?? ''),
                (string)($row['label'] ?? ''),
            ];
        }
        return $rows;
    }

}
