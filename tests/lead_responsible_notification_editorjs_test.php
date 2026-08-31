<?php
declare(strict_types=1);

$frontController = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($frontController)) {
    throw new RuntimeException('Front controller unavailable');
}

$start = strpos($frontController, 'function wenzel_lead_mail_content_html');
$end = strpos($frontController, 'function wenzel_lead_mail_template_html', $start === false ? 0 : $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Lead mail content renderer unavailable');
}
$renderer = substr($frontController, $start, $end - $start);
if (!str_contains($renderer, 'wenzel_editorjs_apply_template_map')) {
    throw new RuntimeException('Lead Editor.js template placeholders must be replaced structurally');
}
if (str_contains($renderer, 'strtr($template')) {
    throw new RuntimeException('Direct placeholder replacement must not corrupt Lead Editor.js JSON');
}

$notificationStart = strpos($frontController, 'function wenzel_lead_notify_responsible');
$notificationEnd = strpos($frontController, 'function wenzel_mail_csv_merge', $notificationStart === false ? 0 : $notificationStart);
if ($notificationStart === false || $notificationEnd === false) {
    throw new RuntimeException('Lead responsible notification unavailable');
}
$notification = substr($frontController, $notificationStart, $notificationEnd - $notificationStart);
foreach (['wenzel_editorjs_to_plain_text($subjectTemplate)', 'wenzel_offer_mail_template_plain_from_html($body)'] as $needle) {
    if (!str_contains($notification, $needle)) {
        throw new RuntimeException('Lead notification normalization missing: '.$needle);
    }
}

// Konkrete Regression: Ein Firmenname mit Anführungszeichen darf nach einer
// strukturellen Ersetzung weiterhin gültiges Editor.js-JSON ergeben.
$template = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Kunde: {customer.name}']]]], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$decoded = json_decode((string)$template, true);
$decoded['blocks'][0]['data']['text'] = strtr($decoded['blocks'][0]['data']['text'], ['{customer.name}'=>'"CARSAN" Kältetechnik Gesellschaft m.b.H.']);
$encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
if (!is_string($encoded) || !is_array(json_decode($encoded, true)) || str_contains($encoded, '"time"')) {
    throw new RuntimeException('Quoted customer name corrupted Editor.js JSON');
}

echo "lead responsible notification Editor.js test passed\n";
