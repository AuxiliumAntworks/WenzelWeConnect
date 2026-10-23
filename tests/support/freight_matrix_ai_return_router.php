<?php
declare(strict_types=1);
// Isolated synthetic browser fixture: no production configuration, provider or database writes.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) return false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    session_start();
    $_SESSION['freight_import_draft_1_120'] = array_filter($_POST, 'is_string');
    $_GET['error'] = str_contains((string)($_POST['excel_matrix_data'] ?? ''), 'Fehler') ? '1' : '';
    require __DIR__.'/freight_matrix_ai_page.php';
    echo '<script src="/assets/admin/offer-pane.js"></script>';
    return;
}
require __DIR__.'/offer_freight_texts_page.php';
echo '<script src="/assets/admin/offer-pane.js"></script>';
