<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\AiSettingsService;
use App\Services\AiSettingsSecret;
use App\Services\ContactSignatureAiService;

function aiCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function aiFails(callable $call): void { try { $call(); } catch (RuntimeException) { return; } throw new LogicException('Expected failure'); }
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, setting_type TEXT, label TEXT, description TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$_ENV['APP_KEY'] = str_repeat('test-key-material-', 3);
$_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '1';
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY'] = 'sk-synthetic-env-secret-123456789';
$_ENV['CONTACT_SIGNATURE_OPENAI_MODEL'] = 'gpt-4.1-mini';
$service = new AiSettingsService($pdo);
$data = $service->data();
aiCheck($data['configuration_source'] === 'env' && $data['key_configured'] && ContactSignatureAiService::configured(), 'Environment compatibility lost');
aiCheck(!str_contains(json_encode($data), 'synthetic-env-secret'), 'Environment secret leaked');
$input = ['revision'=>$data['revision'], 'enabled'=>'1', 'model'=>'gpt-4.1-mini', 'infer_salutation'=>'1', 'normalize_phone'=>'1', 'additional_instructions'=>'Abteilung ohne Präfix übernehmen.', 'key_action'=>'keep'];
$service->save($input);
aiCheck($service->runtime()['api_key'] === $_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY'], 'Blank form key overwrote environment key');
aiCheck($service->data()['configuration_source'] === 'settings', 'Settings not stored');
aiFails(fn()=>$service->save($input)); // stale form must not overwrite current settings
$input['revision'] = $service->data()['revision'];
$input['key_action'] = 'replace';
$input['api_key'] = 'sk-synthetic-stored-secret-123456789';
$service->save($input);
$raw = $pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn();
aiCheck(!str_contains($raw, $input['api_key']) && !str_contains($raw, $_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY']), 'Plaintext key stored');
aiCheck($service->runtime()['api_key'] === $input['api_key'], 'Stored key does not decrypt');
aiCheck(!isset($service->data()['api_key_encrypted']) && !str_contains(json_encode($service->data()), $input['api_key']), 'Key leaked into view data');
$input['revision'] = $service->data()['revision']; $input['key_action'] = 'keep'; $input['api_key'] = '';
$service->save($input);
aiCheck($service->runtime()['api_key'] === 'sk-synthetic-stored-secret-123456789', 'Empty key input cleared stored secret');
foreach (['model'=>"bad\nmodel", 'additional_instructions'=>str_repeat('x',6001), 'key_action'=>'bad', 'api_key'=>'unexpected-secret'] as $name=>$bad) {
    $badInput = array_replace($input, ['revision'=>$service->data()['revision'], $name=>$bad]);
    aiFails(fn()=>$service->save($badInput));
    aiCheck($pdo->query('SELECT setting_value FROM offer_settings')->fetchColumn() === $raw, 'Invalid input changed stored settings');
}
// Saving switches changes the actual API request, not only the settings display.
$input['revision'] = $service->data()['revision'];
unset($input['infer_salutation'], $input['normalize_phone']);
$service->save($input);
$extractor = new ContactSignatureAiService(static function(array $payload, string $key): array {
    aiCheck($key === 'sk-synthetic-stored-secret-123456789', 'Runtime used wrong key source');
    aiCheck(str_contains($payload['instructions'], 'nicht aus dem Namen ableiten') && !str_contains($payload['instructions'], 'Anna = frau'), 'Disabled inference still in prompt');
    aiCheck(str_contains($payload['instructions'], 'vorhandenen Schreibweise') && str_contains($payload['instructions'], 'Abteilung ohne Präfix'), 'Rules not passed to model');
    $fields = array_fill_keys(ContactSignatureAiService::FIELDS, ''); $fields['phone'] = '+43(0)3882-2552-0';
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($fields)]]]]];
});
aiCheck($extractor->extract('Synthetic signature')['phone'] === '+43(0)3882-2552-0', 'Disabled formatter still applied');
$input['revision'] = $service->data()['revision']; $input['key_action'] = 'remove';
$service->save($input);
aiCheck($service->runtime()['api_key'] === '' && !ContactSignatureAiService::configured(), 'Removed key fell back to env');
$input['revision'] = $service->data()['revision']; $input['key_action'] = 'env';
$service->save($input);
aiCheck($service->runtime()['api_key'] === $_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY'], 'Explicit environment fallback failed');
$input['revision'] = $service->data()['revision']; unset($input['enabled']); $service->save($input);
aiCheck(!ContactSignatureAiService::configured(), 'Saved disabled flag overridden by enabled environment');
$encrypted = AiSettingsSecret::encrypt('synthetic-key');
aiCheck(AiSettingsSecret::decrypt($encrypted) === 'synthetic-key', 'Encryption round-trip failed');
$_ENV['APP_KEY'] = str_repeat('different-key-', 4);
aiFails(fn()=>AiSettingsSecret::decrypt($encrypted));
aiFails(fn()=>AiSettingsSecret::decrypt('plaintext'));
$sanitize = new ReflectionMethod(App\Core\Audit::class, 'sanitizeAuditParams');
$sanitized = $sanitize->invoke(null, [':key'=>AiSettingsService::SETTING, ':value'=>'sensitive'], 'INSERT INTO offer_settings (setting_key,setting_value) VALUES (:key,:value)');
aiCheck($sanitized[':value'] === '[geschützt]', 'SQL audit does not protect AI configuration');
echo "AI settings: environment compatibility, encryption, validation, stale writes, runtime switches and audit protection passed.\n";
