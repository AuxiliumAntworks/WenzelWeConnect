<?php
declare(strict_types=1);

$frontController = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($frontController)) {
    throw new RuntimeException('Front controller unavailable');
}

$renderer = file_get_contents(dirname(__DIR__).'/app/Services/LeadMailTemplateService.php');
if (!str_contains($renderer, '\App\Services\MailEditorService::applyMap')) {
    throw new RuntimeException('Lead Editor.js template placeholders must be replaced structurally');
}
if (str_contains($renderer, 'strtr($template')) {
    throw new RuntimeException('Direct placeholder replacement must not corrupt Lead Editor.js JSON');
}

$notificationStart = strpos($frontController, 'function wenzel_lead_notify_responsible');
$notificationEnd = strpos($frontController, "\nfunction ", $notificationStart === false ? 0 : $notificationStart + 9);
if ($notificationStart === false || $notificationEnd === false) {
    throw new RuntimeException('Lead responsible notification unavailable');
}
$notification = substr($frontController, $notificationStart, $notificationEnd - $notificationStart);
foreach (['\App\Services\MailEditorService::plain($subjectTemplate)', '\App\Services\MailEditorService::plainFromHtml($body)'] as $needle) {
    if (!str_contains($notification, $needle)) {
        throw new RuntimeException('Lead notification normalization missing: '.$needle);
    }
}

// Konkrete Regression: Ein Firmenname mit Anführungszeichen darf nach einer
// strukturellen Ersetzung weiterhin gültiges Editor.js-JSON ergeben.
$template = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Kunde: {customer.name}']]]], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
require_once dirname(__DIR__).'/app/bootstrap.php';
$encoded = \App\Services\MailEditorService::applyMap((string)$template, ['{customer.name}'=>'"CARSAN" Kältetechnik Gesellschaft m.b.H.']);
if (!is_string($encoded) || !is_array(json_decode($encoded, true)) || str_contains($encoded, '"time"')) {
    throw new RuntimeException('Quoted customer name corrupted Editor.js JSON');
}

echo "lead responsible notification Editor.js test passed\n";
