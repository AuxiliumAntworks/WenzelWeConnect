<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
function page_start(...$args): void {}
function page_end(): void {}
$settings = App\Services\AiSettingsService::defaults() + ['revision'=>'fixture','key_configured'=>true,'key_error'=>'','configuration_source'=>'env','env_key_present'=>true];
unset($settings['api_key_encrypted']);
$settings['additional_instructions'] = '</textarea><script>alert(1)</script>';
$effectiveInstructions = App\Services\ContactSignatureAiService::instructions($settings);
$settings['recognitions'] = App\Services\AiRecognitionCatalog::profiles($settings);
$settings = App\Services\AiInstructionVersionService::create($settings, 'contact_signature', $settings['recognitions']['contact_signature'], '"><img src=x onerror=alert(1)>')['settings'];
$recognitionCatalog = App\Services\AiRecognitionCatalog::all();
$recognitionInstructions = App\Services\AiRecognitionCatalog::instructions($settings['recognitions']);
$available = true; $error = '';
$credit = ['status'=>'ok', 'initial_credit'=>'20.000000000000', 'total_cost'=>'0.000685600000', 'remaining_credit'=>'19.999314400000', 'currency'=>'USD', 'last_updated'=>1790676000, 'start_time'=>1790640000];
ob_start(); require __DIR__.'/../app/Views/settings/ai.php'; $html=ob_get_clean();
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html); $xpath = new DOMXPath($dom);
function aiPageCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
aiPageCheck($xpath->query('//form[@method="post" and @action="/system/settings/ai"]//input[@name="_csrf"]')->length===1, 'CSRF form missing');
aiPageCheck($xpath->query('//input[@name="api_key" and @type="password" and not(@value)]')->length===1, 'Secret input not empty');
aiPageCheck($xpath->query('//script[not(@src)]')->length===0 && $xpath->query('//img')->length===0, 'Rules/version name injected HTML');
aiPageCheck($xpath->query('//a[@href="https://platform.openai.com/settings/organization/billing/overview" and @target="_blank" and @rel="noopener noreferrer"]')->length===1, 'Billing link missing');
aiPageCheck(str_contains($html, '$ 19.9993') && str_contains($html, '$ 0.0007') && str_contains($html, '$ 20.0000'), 'Precise credit display missing');
aiPageCheck(str_contains($html, 'rechnerisch') && str_contains($html, 'Letzte Aktualisierung'), 'Balance context missing');
aiPageCheck(!str_contains($html, 'name="credit_usd"') && !str_contains($html, 'OPENAI_ADMIN_API_KEY'), 'Credit must be server configured');
foreach (['contact_signature'=>['enabled','model','instructions','additional_instructions','infer_salutation','normalize_phone'], 'mail_offer'=>['enabled','model','instructions','additional_instructions'], 'offer_loading'=>['enabled','model','instructions','additional_instructions','use_customer_addresses']] as $id=>$fields) {
    foreach ($fields as $field) aiPageCheck($xpath->query('//*[@name="recognitions['.$id.']['.$field.']"]')->length===1, 'Recognition field missing');
}
aiPageCheck($xpath->query('//*[@name="enabled"]')->length===1, 'Master switch missing');
aiPageCheck($xpath->query('//textarea[@data-ai-editable-instructions and not(@readonly)]')->length===count(App\Services\AiRecognitionCatalog::all()), 'Full instruction editor must be writable');
aiPageCheck($xpath->query('//textarea[@data-ai-version-preview and @readonly]')->length===1, 'Saved snapshots must remain read-only');
aiPageCheck($xpath->query('//nav[@data-ai-recognition-nav]//a')->length===count(App\Services\AiRecognitionCatalog::all()), 'Recognition navigation missing');
aiPageCheck($xpath->query('//textarea[@data-ai-editable-instructions]/ancestor::details')->length===0, 'Primary instruction must be directly visible');
aiPageCheck($xpath->query('//details[@data-ai-version-history and @open]')->length===0, 'Version history must start collapsed');
aiPageCheck($xpath->query('//details[@data-ai-options and @open]')->length===0, 'Secondary options must start collapsed');
foreach ($xpath->query('//details') as $details) {
    aiPageCheck(str_contains($details->getAttribute('class'), 'wc-accordion'), 'Global accordion missing');
    foreach (['summary','icon','title','chevron','body'] as $part) aiPageCheck($xpath->query(($part === 'summary' || $part === 'body' ? './*' : './summary/*').'[contains(@class,"wc-accordion__'.$part.'")]', $details)->length===1, 'Accordion part missing');
}
aiPageCheck($xpath->query('//*[@data-holiday-source]')->length===256, 'All country source slots missing');
aiPageCheck($xpath->query('//input[@name="holiday_sources_present"]')->length===1, 'Source form marker missing');
aiPageCheck($xpath->query('//input|//textarea|//select')->length<1000, 'Form exceeds default PHP max_input_vars');
aiPageCheck(str_contains($html, 'Nager.Date'), 'Fixed countercheck provider missing');
$router = require __DIR__.'/../app/Http/routes.php';
$routes = (new ReflectionProperty($router, 'routes'))->getValue($router);
foreach (['GET','POST'] as $method) aiPageCheck($routes[$method]['/system/settings/ai']['access']===App\Http\Router::SUPERADMIN && $routes[$method]['/system/settings/ai']['handler']===[App\Http\Controller\AiSettingsController::class,'index'], 'AI settings permission missing');
aiPageCheck(str_contains(App\Admin\SettingsNavigation::backButton('/system/settings/ai'), 'Zurück zu den Einstellungen'), 'Settings back link missing');
$credit = ['status'=>'unavailable', 'configuration_missing'=>true];
ob_start(); require __DIR__.'/../app/Views/settings/ai.php'; $unavailableHtml=ob_get_clean();
aiPageCheck(str_contains($unavailableHtml, 'Guthaben derzeit nicht verfügbar') && !str_contains($unavailableHtml, '$ 19.9993'), 'Failure must not display stale credit');
aiPageCheck(str_contains($unavailableHtml, 'KI-Einstellungen speichern'), 'Costs failure must preserve settings');
$_GET = ['recognition'=>'contact_signature','instruction_action'=>'create','version'=>'2'];
ob_start(); require __DIR__.'/../app/Views/settings/ai.php'; $draftHtml=ob_get_clean();
$draftDom = new DOMDocument(); @$draftDom->loadHTML('<?xml encoding="UTF-8">'.$draftHtml); $draftXpath = new DOMXPath($draftDom);
aiPageCheck($draftXpath->query('//section[@data-ai-recognition="contact_signature"]//details[@data-ai-version-history and @open]')->length===1, 'New draft must remain discoverable after redirect');
$_GET = ['recognition'=>'offer_loading','instruction_action'=>'activate','version'=>'5'];
ob_start(); require __DIR__.'/../app/Views/settings/ai.php'; $activeHtml=ob_get_clean();
aiPageCheck(str_contains($activeHtml, 'name="ui_recognition" value="offer_loading"'), 'Requested recognition must survive redirect');
// The management select reflects the persisted source after an ordinary reload.
foreach(['env'=>'env','stored'=>'keep','none'=>'remove'] as $source=>$selected){
 $settings['key_source']=$source;unset($settings['key_action']);
 ob_start();require __DIR__.'/../app/Views/settings/ai.php';$stateHtml=ob_get_clean();
 $stateDom=new DOMDocument();@$stateDom->loadHTML('<?xml encoding="UTF-8">'.$stateHtml);$stateXpath=new DOMXPath($stateDom);
 aiPageCheck($stateXpath->query('//select[@name="key_action"]/option[@selected and @value="'.$selected.'"]')->length===1,'Persisted key source not selected');
 aiPageCheck($stateXpath->query('//input[@name="api_key" and not(@value)]')->length===1,'Secret populated after reload');
}
$settings=App\Services\AiSettingsService::formValues($settings,['key_action'=>'env','api_key'=>'DO-NOT-RENDER']);
aiPageCheck($settings['key_action']==='env'&&!str_contains(json_encode($settings),'DO-NOT-RENDER'),'Error state lost source or retained key');
echo "AI settings page: credit/failure display, form, escaping, billing link, accordion and route permissions passed.\n";
