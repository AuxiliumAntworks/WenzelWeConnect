<?php
declare(strict_types=1);
// Synthetic in-memory page only; never loads production configuration or sends to a provider.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) return false;
require_once dirname(__DIR__, 2).'/app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $freightImportErrors = \App\Services\OfferFreightImportValidation::errors($_POST, $_FILES);
    if (!$freightImportErrors) {
        header('Content-Type: text/html; charset=utf-8');
        unset($_POST['_csrf']);
        echo '<h1>Isolierter Importempfang</h1><pre>'.htmlspecialchars(json_encode($_POST, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT), ENT_QUOTES, 'UTF-8').'</pre>';
        return;
    }
    http_response_code(422);
    $freightImportDraft = \App\Services\OfferFreightImportValidation::draft($_POST);
}
$_GET['state'] = 'no-matrix';
require __DIR__.'/offer_freight_texts_page.php';
