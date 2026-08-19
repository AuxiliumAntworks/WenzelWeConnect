<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Services\SpreadsheetWorkbookService;

if (!class_exists(ZipArchive::class)) {
    echo "spreadsheet workbook service test skipped (ZipArchive fehlt)\n";
    exit(0);
}

$temp = tempnam(sys_get_temp_dir(), 'wc-xlsx-');
$target = $temp.'-result.xlsx';
$zip = new ZipArchive();
$zip->open($temp, ZipArchive::OVERWRITE);
$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
$zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"/>');
$zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:B2"/><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Unternehmen</t></is></c><c r="B1" t="inlineStr"><is><t>Ort</t></is></c></row><row r="2"><c r="A2" t="inlineStr"><is><t>Test GmbH</t></is></c><c r="B2" t="inlineStr"><is><t>Wien</t></is></c></row></sheetData></worksheet>');
$zip->close();

$service = new SpreadsheetWorkbookService();
$inspection = $service->inspect($temp);
if ($inspection['header_row'] !== 1 || ($inspection['rows'][2][1] ?? '') !== 'Test GmbH') {
    throw new RuntimeException('Excel-Daten wurden nicht korrekt gelesen.');
}
$service->appendResults($temp, $target, 1, [2 => ['Ja','Bestätigt','K1','Test GmbH','100 %','Name','Messe','']]);
$resultZip = new ZipArchive();
$resultZip->open($target);
$sheet = (string)$resultZip->getFromName('xl/worksheets/sheet1.xml');
$resultZip->close();
$sheetDom = new DOMDocument();
$sheetDom->loadXML($sheet);
if (!str_contains($sheetDom->textContent, 'In WeConnect') || !str_contains($sheetDom->textContent, 'Bestätigt') || !str_contains($sheet, 'J2')) {
    throw new RuntimeException('Ergebnisspalten wurden nicht korrekt ergänzt.');
}
@unlink($temp);
@unlink($target);
echo "spreadsheet workbook service test passed\n";
