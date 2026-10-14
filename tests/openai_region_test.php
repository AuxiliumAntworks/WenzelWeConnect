<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\AiRequestLogService;
use App\Services\AiSettingsService;
use App\Services\ContactSignatureAiService;
use App\Services\MailOfferAiService;
use App\Services\OfferLoadingImportAiService;
use App\Services\OpenAiEndpoint;

function regionCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function regionFails(callable $call): string { try { $call(); } catch (RuntimeException $e) { return $e->getMessage(); } throw new LogicException('Expected failure'); }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_type TEXT, label TEXT, description TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$_ENV['APP_KEY'] = str_repeat('test-key-material-', 3);
$_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '1';
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY'] = 'sk-synthetic-env-secret-123456789';
$global = 'https://api.openai.com/v1/responses';
$eu = 'https://eu.api.openai.com/v1/responses';
$service = new AiSettingsService($pdo);

// Unchanged default: environment-only installations and existing stored settings stay global.
regionCheck($service->data()['api_region'] === 'global' && $service->runtime('mail_offer')['responses_url'] === $global, 'Default region changed');
$legacy = ['revision'=>$service->data()['revision'], 'enabled'=>'1', 'model'=>'gpt-4.1-mini', 'infer_salutation'=>'1', 'normalize_phone'=>'1', 'additional_instructions'=>'', 'key_action'=>'keep'];
$service->save($legacy);
regionCheck($service->runtime()['responses_url'] === $global, 'Saving without region changed the endpoint');

// Explicit EU selection applies to all three recognitions.
$service->save(array_replace($legacy, ['revision'=>$service->data()['revision'], 'api_region'=>'eu']));
foreach (['contact_signature','offer_loading','mail_offer'] as $id) {
    $runtime = $service->runtime($id);
    regionCheck($runtime['api_region'] === 'eu' && $runtime['responses_url'] === $eu, 'EU region not applied to '.$id);
}
// A form opened before the field existed must not reset the region.
$service->save(array_replace($legacy, ['revision'=>$service->data()['revision']]));
regionCheck($service->runtime()['responses_url'] === $eu, 'Old form reset the region');

// Invalid submissions are rejected without changing the stored value.
$rawBefore = $pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
foreach (['', 'us', 'EU', 'https://example.test', ['eu']] as $bad) {
    regionFails(fn()=>$service->save(array_replace($legacy, ['revision'=>$service->data()['revision'], 'api_region'=>$bad])));
}
regionCheck($pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn() === $rawBefore, 'Invalid region changed settings');
$restored = AiSettingsService::formValues($service->data(), ['api_region'=>'global']);
regionCheck($restored['api_region'] === 'global', 'Valid region not restored after validation error');
regionCheck(AiSettingsService::formValues($service->data(), ['api_region'=>'evil'])['api_region'] === 'eu', 'Invalid region restored into form');

// Real service calls: the transport receives the selected endpoint.
$urls = [];
$transport = static function (array $payload, string $key, ?string $url = null) use (&$urls): array { $urls[] = $url; return ['status'=>'failed']; };
$logs = [];
$log = new AiRequestLogService(static function (array $row) use (&$logs): void { $logs[] = $row; });
regionFails(fn()=>(new ContactSignatureAiService($transport, $service->runtime('contact_signature'), $log))->extract('Max Muster, Beispiel GmbH'));
regionFails(fn()=>(new OfferLoadingImportAiService($transport, $service->runtime('offer_loading'), $log))->extract('2 Paletten 120x80x100 cm, 300 kg', [], []));
regionFails(fn()=>(new MailOfferAiService($transport, $service->runtime('mail_offer'), $log))->analyse('Bitte Angebot für 2 Paletten.', '', [['id'=>1,'name'=>'Fracht','code'=>'freight','description'=>'','editor'=>'']], []));
regionCheck($urls === [$eu, $eu, $eu], 'Services did not use the EU endpoint: '.json_encode($urls));
regionCheck(!str_contains(json_encode($logs), 'eu.api.openai.com'), 'Endpoint must not be written to the content-free log');

// Injected legacy configuration without region keeps the previous global behaviour.
$urls = [];
$legacyConfig = $service->runtime('contact_signature');
unset($legacyConfig['api_region'], $legacyConfig['responses_url']);
regionFails(fn()=>(new ContactSignatureAiService($transport, $legacyConfig, $log))->extract('Max Muster'));
regionCheck($urls === [$global], 'Configuration without region is no longer global');

// A damaged stored region fails closed: no request, no fallback to another region, no provider log entry.
$data = json_decode((string)$pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn(), true);
$data['api_region'] = 'us';
$pdo->prepare('UPDATE offer_settings SET setting_value=?')->execute([json_encode($data)]);
regionFails(fn()=>$service->runtime('mail_offer'));
regionCheck(!ContactSignatureAiService::configured() && !OfferLoadingImportAiService::configured(), 'Invalid region reported as configured');
$urls = []; $logs = [];
$badConfig = ['api_region'=>'us'] + $legacyConfig;
regionFails(fn()=>(new ContactSignatureAiService($transport, $badConfig, $log))->extract('Max Muster'));
regionCheck($urls === [] && $logs === [], 'Invalid region reached the transport or provider log');
regionCheck($service->data()['key_error'] !== '', 'Invalid region not visible in settings');

// Settings page: both options, current selection, global default.
function page_start(...$args): void {}
function page_end(): void {}
$render = static function (array $settings): DOMXPath {
    $recognitionCatalog = App\Services\AiRecognitionCatalog::all();
    $recognitionInstructions = App\Services\AiRecognitionCatalog::instructions($settings['recognitions']);
    $available = true; $error = ''; $credit = ['status'=>'error'];
    ob_start(); require __DIR__.'/../app/Views/settings/ai.php'; $html = ob_get_clean();
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    return new DOMXPath($dom);
};
$data['api_region'] = 'eu';
$pdo->prepare('UPDATE offer_settings SET setting_value=?')->execute([json_encode($data)]);
$xpath = $render($service->data());
regionCheck($xpath->query('//details[@id="ai-access"]//input[@type="radio" and @name="api_region"]')->length === 2, 'Region options missing');
regionCheck($xpath->query('//input[@name="api_region" and @value="eu" and @checked]')->length === 1 && $xpath->query('//input[@name="api_region" and @value="global" and @checked]')->length === 0, 'EU selection not shown');
regionCheck($xpath->query('//label[contains(@class,"wc-radio")]/input[@name="api_region" and contains(@class,"wc-radio__control")]')->length === 2, 'Design-system radio pattern not used');
$defaults = AiSettingsService::defaults() + ['revision'=>'x','key_configured'=>true,'key_error'=>'','configuration_source'=>'env','env_key_present'=>true];
$defaults['recognitions'] = App\Services\AiRecognitionCatalog::profiles($defaults);
regionCheck($render($defaults)->query('//input[@name="api_region" and @value="global" and @checked]')->length === 1, 'Global default not preselected');
regionCheck(array_keys(OpenAiEndpoint::regions()) === ['global','eu'], 'Unexpected region catalogue');

echo "OpenAI region: unchanged global default, EU selection for all recognitions, old forms, validation, fail-closed storage, no logging of endpoint, page selection passed.\n";
