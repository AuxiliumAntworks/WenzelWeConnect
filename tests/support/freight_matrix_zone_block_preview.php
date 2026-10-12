<?php
declare(strict_types=1);
ob_start();
require dirname(__DIR__).'/freight_matrix_zone_block_import_test.php';
ob_end_clean();
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="synthetic">'; }
function page_start(string $title, string $subtitle): void {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><body class="wc-design-system"><main style="padding:20px;max-width:1400px;margin:auto">';
}
function page_end(): void { echo '</main></body></html>'; }
require dirname(__DIR__,2).'/app/Helpers/admin.php';
$preview = App\Services\FreightMatrixParser::validate(blockInput());
$preview['country_code'] = 'AT';
// Compare the normalized result against the unchanged, established view contract.
if (($argv[1] ?? '') === 'reference') {
    $parts = ["Zonen\tAT\t1\t2\t3\t4\t5\t6\t7\t8"];
    foreach ([1,2,33] as $count) {
        $prices = $count === 1 ? range(85,92) : array_fill(0,8,$count === 2 ? 96 : 1450);
        $parts[] = implode("\t", [$count,'VP',...$prices]);
    }
    $reference = App\Services\FreightMatrixParser::validate(implode("\n", $parts));
    foreach ($preview['rows'] as $index => &$row) { $row['prices'] = $reference['rows'][$index]['prices']; }
    unset($row);
}
$setId = 1;
$importSenderLocation = 'Synthetic origin';
$zoneModelPayload = App\Services\ZoneModelService::payloadFromValidation($preview, $importSenderLocation);
$senderForPreview = $importSenderLocation;
$matchedZoneModel = null;
$suggestedZoneModelName = 'Synthetic origin – 8 Zonen';
$_POST = ['matrix_import_replace'=>1, 'matrix_import_create_zones'=>1];
require dirname(__DIR__,2).'/app/Views/settings/tariff-matrix-preview.php';
