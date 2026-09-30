<?php
declare(strict_types=1);
ob_start(); $argv[1] = '/system/settings/ai'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
$settings = App\Services\AiSettingsService::defaults() + ['revision'=>'fixture','key_configured'=>true,'key_error'=>'','configuration_source'=>'env','env_key_present'=>true];
unset($settings['api_key_encrypted']);
$settings['enabled'] = true;
$effectiveInstructions = App\Services\ContactSignatureAiService::instructions($settings);
$settings['recognitions'] = App\Services\AiRecognitionCatalog::profiles($settings);
$versionDraft = array_replace($settings['recognitions']['contact_signature'], ['additional_instructions'=>'FIKTIVE VERSION: Titel ausschreiben.', 'infer_salutation'=>false]);
$settings = App\Services\AiInstructionVersionService::create($settings, 'contact_signature', $versionDraft, 'Signatur-Testversion')['settings'];
$recognitionCatalog = App\Services\AiRecognitionCatalog::all();
$recognitionInstructions = App\Services\AiRecognitionCatalog::instructions($settings['recognitions']);
$available = true; $error = '';
$credit = ['status'=>'ok', 'initial_credit'=>'20.000000000000', 'total_cost'=>'0.000685600000', 'remaining_credit'=>'19.999314400000', 'currency'=>'USD', 'last_updated'=>1790676000, 'start_time'=>1790640000];
ob_start(); require __DIR__.'/../../app/Views/settings/ai.php'; $html = ob_get_clean();
echo str_replace('</body>', '<script src="/vendor/uikit/uikit-icons.min.js"></script></body>', $html);
