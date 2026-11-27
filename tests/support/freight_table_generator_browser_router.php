<?php
declare(strict_types=1);
/*
 * Router für tests/freight_table_generator_browser_test.cjs (keine Datenbank, keine Schreibzugriffe):
 * /generator            Testseite „Frachttabelle erzeugen“
 * …/freight-table/preview  Vorschau über FreightTableGeneratorService (wie der Controller)
 * …/freight-table/generate Excel über FreightTableXlsxWriter (wie der Controller, Notiz mit Testbenutzer)
 * /import               bestehende Testseite des Frachtmatrix-Imports (echte View offers/freight.php)
 * /system/offers/freight/  POST: gibt die gesendeten Importfelder als JSON zurück
 */
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__, 2);
if ($path === '/generator') { require __DIR__.'/freight_table_generator_page.php'; return; }
if (in_array($path, ['/system/offers/price-requests/freight-table/preview', '/system/offers/price-requests/freight-table/generate'], true)) {
    require $root.'/app/bootstrap.php';
    require_once $root.'/app/Helpers/helpers.php';
    $units = ['C40' => ['code' => 'C40', 'name' => "Container 40' HC", 'short_label' => "40' HC"], 'EUR' => ['code' => 'EUR', 'name' => 'Europalette', 'short_label' => 'EUP'], 'IBC' => ['code' => 'IBC', 'name' => 'IBC Container', 'short_label' => 'IBC']];
    $result = App\Services\FreightTableGeneratorService::normalize($_POST, $units);
    if (str_ends_with($path, '/preview')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result['errors'] ? ['ok' => false, 'errors' => $result['errors']] : ['ok' => true, 'structure' => App\Services\FreightTableGeneratorService::structure($result['settings'], $units[$result['settings']['load_unit_code']])], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($result['errors']) { http_response_code(422); echo json_encode($result['errors'], JSON_UNESCAPED_UNICODE); return; }
    $note = App\Http\Controller\FreightTableGeneratorController::noteText((string)($_POST['note'] ?? ''), ['name' => 'Testbenutzer', 'email' => 'test@example.invalid']);
    $binary = App\Services\FreightTableXlsxWriter::binary(App\Services\FreightTableGeneratorService::structure($result['settings'], $units[$result['settings']['load_unit_code']], $note));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="Frachttabelle-Test.xlsx"');
    echo $binary;
    return;
}
if ($path === '/import') { require __DIR__.'/freight_matrix_ai_import_page.php'; return; }
if ($path === '/system/offers/freight/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['source' => $_POST['excel_matrix_data'] ?? null, 'basis' => $_POST['matrix_import_price_basis'] ?? null, 'unit' => $_POST['freight_load_unit_code'] ?? null,
        'weight_from' => $_POST['freight_weight_from'] ?? null, 'weight_to' => $_POST['freight_weight_to'] ?? null, 'height' => $_POST['freight_height_cm'] ?? null], JSON_UNESCAPED_UNICODE);
    return;
}
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) {
    $file = realpath($root.'/public'.$path);
    if ($file && str_starts_with($file, realpath($root.'/public').'/') && is_file($file)) {
        header('Content-Type: '.match (pathinfo($file, PATHINFO_EXTENSION)) { 'css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', default => 'application/octet-stream' });
        readfile($file);
        return;
    }
}
http_response_code(404);
echo 'Not found';
