<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$service = (string) file_get_contents($root.'/app/Services/MonthlyVatCheckActionService.php');
$legacy = (string) file_get_contents($root.'/public/index.php');
foreach ([
    "->post('/admin/settings/monthly-vat-check/run', [MonthlyVatCheckActionController::class, 'run'], Router::SUPERADMIN)" => $routes,
    "->post('/admin/settings/monthly-vat-check/process', [MonthlyVatCheckActionController::class, 'process'], Router::SUPERADMIN)" => $routes,
    'MonthlyVatCheckService::startManualRun' => $service,
    'MonthlyVatCheckService::processBatch' => $service,
    'MonthlyVatCheckService::resendReport' => $service,
    'MonthlyVatCheckService::correctAddress' => $service,
    'monthly_vat_check.address.corrected' => $service,
    'MonthlyVatCheckService::csvForRun' => $service,
    'Cache-Control: private, no-store' => $service,
    'customer_hmrc_vat_check' => $service,
    'hmrc.vat_connection.tested' => $service,
    'csrf_check()' => $service,
    'session_write_close()' => $service,
    'Cache-Control: no-store' => $service,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing monthly VAT action invariant: {$needle}\n");
        exit(1);
    }
}
foreach (['run', 'process'] as $action) {
    if (str_contains($legacy, "if (\$path === '/admin/settings/monthly-vat-check/{$action}')")) {
        fwrite(STDERR, "Legacy monthly VAT action remains: {$action}\n");
        exit(1);
    }
}
if (str_contains($legacy, "'/admin/settings/monthly-vat-check/resend', '/admin/vat-checks/resend'")) {
    fwrite(STDERR, "Legacy monthly VAT resend action remains.\n");
    exit(1);
}
if (str_contains($legacy, "if (\$path === '/admin/vat-checks/address-correct')")) {
    fwrite(STDERR, "Legacy monthly VAT address correction remains.\n");
    exit(1);
}
if (str_contains($legacy, "'/admin/settings/monthly-vat-check/report.csv', '/admin/vat-checks/report.csv'")) {
    fwrite(STDERR, "Legacy monthly VAT CSV action remains.\n");
    exit(1);
}
if (str_contains($legacy, "if (\$path === '/admin/settings/monthly-vat-check/hmrc-test')")) {
    fwrite(STDERR, "Legacy HMRC test action remains.\n");
    exit(1);
}
echo "monthly_vat_check_actions_new_structure_test: ok\n";
