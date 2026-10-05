<?php
declare(strict_types=1);

require __DIR__.'/../app/Services/OfferTextVariableService.php';

use App\Services\OfferTextVariableService;

function e(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'); }
function checked(bool $value): string { return $value ? ' checked' : ''; }
function csrf_field(): string { return ''; }
function page_start(...$args): void {}
function page_end(): void {}
function alert_saved(): void {}

$systemVariables = OfferTextVariableService::systemVariableCatalog();
$expected = ['name','address','phone','website','url','logo_url','extra','uid','register','court','legal_notes','certifications'];
$tenantVariables = array_values(array_filter($systemVariables, static fn(array $row): bool => str_starts_with($row['key'], 'company.')));
if (count($tenantVariables) !== count($expected)) {
    throw new RuntimeException('Incomplete or duplicate tenant variable catalog.');
}
$mailSource = file_get_contents(__DIR__.'/../app/Services/OfferMailTemplateDataService.php');
foreach ($expected as $key) {
    $matches = array_values(array_filter($tenantVariables, static fn(array $row): bool => $row['key'] === 'company.'.$key));
    if (count($matches) !== 1 || $matches[0]['display'] !== '{company.'.$key.'}'
        || $matches[0]['category'] !== 'Mandant – Angebots-Mail'
        || $matches[0]['description'] === '' || $matches[0]['example'] === ''
        || !str_contains($mailSource, "'{company.".$key."}' =>")) {
        throw new RuntimeException('Catalog must describe a supported mail variable: '.$key);
    }
}
$keys = array_column($systemVariables, 'key');
foreach (['customer_briefanrede','offer.number','mandant_innendienst_name','pdf_pagebreak'] as $key) {
    if (!in_array($key, $keys, true)) { throw new RuntimeException('Existing variable missing: '.$key); }
}
$edit = null;
$form = ['id'=>0,'variable_key'=>'','label'=>'','variable_value'=>'','description'=>'','is_active'=>1,'sort_order'=>100];
$rows = [['id'=>1,'variable_key'=>'custom.example','label'=>'Eigene Testvariable','variable_value'=>'<script>alert(1)</script>','is_active'=>1]];
$_GET = [];
ob_start();
require __DIR__.'/../app/Views/settings/global-variables.php';
$html = ob_get_clean();
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
$xpath = new DOMXPath($dom);
foreach ($tenantVariables as $variable) {
    $cells = $xpath->query('//table//code[text()="'.$variable['display'].'"]');
    if ($cells->length !== 1) { throw new RuntimeException('Variable missing or duplicated in view: '.$variable['key']); }
}
if ($xpath->query('//a[@href="/system/settings/tenant-company-contact"]')->length !== 1
    || !str_contains($html, 'Angebotsmandanten') || !str_contains($html, 'Alias: {company}')
    || !str_contains($html, '{custom.example}') || str_contains($html, '<script>alert(1)</script>')) {
    throw new RuntimeException('Tenant scope, maintenance link, alias or safe custom-variable rendering missing.');
}
echo "global_variables_tenant_catalog_test: OK\n";
