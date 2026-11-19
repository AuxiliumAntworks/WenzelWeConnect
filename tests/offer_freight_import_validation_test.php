<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferFreightImportValidation as Validation;

function importCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$post = [
    'action'=>'import_offer_excel_matrix','freight_type'=>'piece_goods',
    'matrix_import_price_basis'=>'VP','freight_sender_country'=>'AT','freight_destination_country'=>'DE',
    'freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort',
    'freight_load_unit_code'=>'IBC','excel_matrix_data'=>"AT\tZone 1\n1 IBC\t25,00",
    'freight_weight_to'=>'1000',
];
importCheck(Validation::applies($post), 'Direct import not checked');
importCheck(Validation::errors($post) === [], 'Complete direct input rejected');
$legacy=$post;unset($legacy['freight_destination_country']);importCheck(Validation::errors($legacy)===[]&&!array_key_exists('freight_destination_country',Validation::draft($legacy)),'Old form contract changed');
importCheck(isset(Validation::errors(array_replace($post,['freight_destination_country'=>'DEXX']))['freight_destination_country']),'Invalid destination accepted');
foreach (array_keys(Validation::messages()) as $field) {
    if ($field === 'matrix_import_zone_kind') continue; // nur „Mit KI erkennen“ im neuen Importablauf, siehe unten
    foreach (['', '  ', ['invalid']] as $empty) {
        $invalid = array_replace($post, [$field=>$empty]);
        importCheck(isset(Validation::errors($invalid)[$field]), 'Missing field accepted: '.$field);
    }
}
importCheck(count(Validation::errors([])) === 5, 'All missing fields must be returned together');
// Nutzerentscheidung 12.11.2026: Absender-PLZ/-Ort ausgeblendet und freiwillig, Werte bleiben im Entwurf.
$noSender = array_replace($post, ['freight_sender_zip'=>'', 'freight_sender_city'=>'']);
importCheck(Validation::errors($noSender) === [], 'Empty sender zip/city must be accepted');
importCheck(Validation::draft($post)['freight_sender_zip'] === '8502' && Validation::draft($post)['freight_sender_city'] === 'Synthetischer Ort', 'Hidden sender zip/city lost in draft');
// Konzept Frachtmatrix-Vereinheitlichung, Schritt 4: Zonenangaben nur im neuen Ablauf und nur für „Mit KI erkennen“.
importCheck(!isset(Validation::errors($post)['matrix_import_zone_kind']) && !array_key_exists('matrix_import_zone_kind', Validation::draft($post)), 'Form without zone kind changed');
importCheck(!isset(Validation::errors($post + ['matrix_import_zone_kind'=>''])['matrix_import_zone_kind']), 'Direct import must not require zone kind');
foreach (['', 'plz', ['postal']] as $invalidKind) {
    importCheck(isset(Validation::errors($post + ['matrix_import_zone_kind'=>$invalidKind, 'freight_ai_action'=>'recognize'])['matrix_import_zone_kind']), 'Missing zone kind accepted for AI recognition');
}
foreach (['postal', 'text', 'none'] as $kind) {
    importCheck(!isset(Validation::errors($post + ['matrix_import_zone_kind'=>$kind, 'freight_ai_action'=>'recognize'])['matrix_import_zone_kind']), 'Valid zone kind rejected: '.$kind);
}
importCheck((Validation::draft($post + ['matrix_import_zone_kind'=>'text'])['matrix_import_zone_kind'] ?? null) === 'text', 'Zone kind not kept in draft');
$ai = $post + ['freight_ai_action'=>'recognize'];
$ai['excel_matrix_data'] = '';
foreach (['matrix.csv','screenshot.png'] as $name) {
    importCheck(Validation::errors($ai, ['freight_ai_file'=>['error'=>UPLOAD_ERR_OK,'name'=>$name]]) === [], 'File must replace text for recognition');
}
importCheck(isset(Validation::errors($ai, ['freight_ai_file'=>['error'=>UPLOAD_ERR_NO_FILE]])['excel_matrix_data']), 'No source accepted');
importCheck(isset(Validation::errors(array_replace($post, ['excel_matrix_data'=>'']), ['freight_ai_file'=>['error'=>UPLOAD_ERR_OK]])['excel_matrix_data']), 'Direct import accepted file instead of text');
foreach (['save_offer_matrix','finish_offer_matrix_and_next','delete_offer_matrix'] as $action) {
    importCheck(!Validation::applies(['action'=>$action]), 'Unrelated save action affected');
}
importCheck(!Validation::applies($post + ['freight_ai_action'=>'confirm']), 'Preview confirmation intercepted');
$draft = Validation::draft($post + ['_csrf'=>'secret','freight_ai_token'=>'secret','unrelated'=>'discard']);
importCheck(!isset($draft['_csrf'], $draft['freight_ai_token'], $draft['unrelated']), 'Draft includes credentials');
importCheck($draft['excel_matrix_data'] === $post['excel_matrix_data'] && $draft['freight_weight_to'] === '1000', 'Input changed');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/preview';
$_FILES = [];
$_POST = array_replace($post, ['freight_sender_zip'=>'', 'freight_sender_country'=>'', 'freight_load_unit_code'=>'', 'freight_sender_city'=>'<script>keine Ausführung</script>']);
ob_start();
require __DIR__.'/support/offer_freight_import_validation_router.php';
$html = ob_get_clean();
importCheck(http_response_code() === 422, 'Invalid server input did not return 422');
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);
importCheck($xpath->query('//details[@id="freight-excel-import"][@open]')->length === 1, 'Import form closed after server error');
importCheck($xpath->query('//*[@data-freight-field-error="freight_load_unit_code"][not(@hidden)]')->length === 1, 'Server error not next to field');
importCheck($xpath->query('//select[@name="freight_load_unit_code"][@aria-invalid="true"]')->length === 1, 'Server error border state missing');
importCheck($xpath->query('//input[@type="hidden"][@name="freight_sender_zip"]')->length === 1 && $xpath->query('//input[@type="hidden"][@name="freight_sender_city"]')->length === 1 && !str_contains($html, '>Absender-PLZ<') && !str_contains($html, '>Absenderort<'), 'Sender zip/city must be hidden');
importCheck($xpath->query('//input[@id="freight_sender_country_search"][@aria-invalid="true"]')->length === 1, 'Visible country error state missing');
importCheck($xpath->query('//input[@name="freight_sender_country"]')->item(0)->getAttribute('value') === '', 'Empty country silently replaced');
importCheck($xpath->query('//form[@data-freight-ai-import]//select[@name="freight_load_unit_code"]/option[@selected][@value!=""]')->length === 0, 'Empty load unit silently replaced');
importCheck($xpath->query('//input[@name="freight_sender_city"]')->item(0)->getAttribute('value') === $_POST['freight_sender_city'], 'Submitted city lost');
importCheck($xpath->query('//textarea[@name="excel_matrix_data"]')->item(0)->textContent === $post['excel_matrix_data'], 'Pasted table lost');
importCheck(!str_contains($html, '<script>keine Ausführung</script>'), 'Submitted text not escaped');
importCheck($xpath->query('//script[contains(@src,"offer-freight-import-validation.js?v=")]')->length === 1, 'Content version missing');
importCheck($xpath->query('//header//a[contains(@class,"wc-page-header__back")]')->length === 1, 'Header return changed');
echo "PASS import preflight: all required fields, whitespace/arrays, file versus text, action scope and input preservation; no I/O.\n";
echo "PASS server error rendering: 422, open original form, field error, preserved table/city, HTML escaping and content version.\n";
