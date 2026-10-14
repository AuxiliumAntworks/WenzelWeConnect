<?php
declare(strict_types=1);

namespace App\Services {
    function redirect(string $url): never { throw new \FreightFeedbackRedirect($url); }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    final class FreightFeedbackRedirect extends RuntimeException {}
    function feedbackCheck(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }
    session_start();
    $_SESSION = [];
    $pdo = new PDO('sqlite::memory:');
    $input = "AT\tZone 1\nPLZ\t80-85\n";
    for ($i = 1; $i <= 120; $i++) { $input .= $i." EUP\tungültig\n"; }
    $validation = App\Services\FreightMatrixImportSelection::validate($input, 'PP');
    $expected = implode(' ', $validation['errors']);
    feedbackCheck(strlen(rawurlencode($expected)) > 12000, 'Fixture must reproduce an oversized Location header.');
    $_POST = ['action' => 'import_offer_excel_matrix', 'excel_matrix_data' => $input, 'matrix_import_price_basis' => 'PP'];
    try {
        (new App\Services\OfferFreightSaveService())->handle($pdo, 1, 22, 0);
    } catch (FreightFeedbackRedirect $redirect) {
        $url = $redirect->getMessage();
    }
    feedbackCheck(isset($url) && strlen($url) < 256, 'Import redirect exceeds bounded header size.');
    feedbackCheck(!str_contains($url, 'ung%C3%BCltig'), 'Import values leaked into URL.');
    feedbackCheck(str_ends_with($url, '#freight-excel-import'), 'Return anchor changed.');
    feedbackCheck($_SESSION['freight_import_draft_1_22']['excel_matrix_data'] === $input, 'Draft was lost.');
    feedbackCheck(!$pdo->inTransaction() && (int)$pdo->query('SELECT total_changes()')->fetchColumn() === 0, 'Invalid import changed data.');
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    $ref = $query['excel_import_error'];
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(2, 22, $ref) !== $expected, 'Message crossed offers.');
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 23, $ref) !== $expected, 'Message crossed blocks.');
    $session = $_SESSION;
    $_SESSION = [];
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $ref) !== $expected, 'Message crossed sessions.');
    $_SESSION = $session;
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $ref) === $expected, 'Validation details were truncated or lost.');
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $ref) !== $expected, 'Message was not consumed.');
    $first = App\Services\OfferFreightImportFeedback::remember(1, 22, 'Tab A');
    $second = App\Services\OfferFreightImportFeedback::remember(1, 22, 'Tab B');
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $first) === 'Tab A', 'Parallel tab overwritten.');
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $second) === 'Tab B', 'Parallel tab overwritten.');
    feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, 'Legacy error') === 'Legacy error', 'Old redirects broken.');
    foreach ([[], 'session:invalid', 'session:'.str_repeat('0', 32)] as $invalid) {
        feedbackCheck(App\Services\OfferFreightImportFeedback::resolve(1, 22, $invalid) !== '', 'Missing fallback.');
    }
    for ($i = 0; $i < 15; $i++) { App\Services\OfferFreightImportFeedback::remember(1, 22, 'Abandoned response'); }
    feedbackCheck(count($_SESSION['offer_freight_import_errors']) === 10, 'Abandoned errors accumulate.');

    // Exercise the actual existing notification renderer with hostile cell text.
    $message = "Preis </script><script>alert('cell')</script> & ü konnte nicht gelesen werden.";
    $offerId = 1; $blockInstanceId = 22;
    $_GET = ['excel_import_error' => App\Services\OfferFreightImportFeedback::remember(1, 22, $message)];
    $view = file_get_contents(__DIR__.'/../app/Views/offers/freight.php');
    $start = strpos($view, "    if (!empty(\$_GET['excel_import_error']))");
    $end = strpos($view, "    if (isset(\$_GET['excel_imported']))", $start);
    ob_start(); eval(substr($view, $start, $end - $start)); $html = ob_get_clean();
    feedbackCheck(substr_count($html, '</script>') === 1, 'Cell text escapes the notification script.');
    feedbackCheck(str_contains($html, 'UIkit.notification') && str_contains($html, 'timeout:7000'), 'Existing notification changed.');
    feedbackCheck(str_contains($html, '\\u003C/script\\u003E'), 'Fallback text is not safely encoded.');
    session_write_close();
    feedbackCheck(strlen(App\Services\OfferFreightImportFeedback::remember(1, 22, $expected)) < 128, 'No-session fallback too long.');
    echo 'Freight import feedback: 120 errors, short redirect, complete draft/details, isolation, parallel tabs, legacy links and safe rendering passed'.PHP_EOL;
}
