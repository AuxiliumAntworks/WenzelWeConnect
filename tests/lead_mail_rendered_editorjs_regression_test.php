<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

$frontController = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($frontController)) {
    throw new RuntimeException('Front Controller nicht verfügbar.');
}

$start = strpos($frontController, 'function wenzel_mail_template_value_for_editor_block');
$end = strpos($frontController, 'function wenzel_mail_font_size_pt', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Editor.js-Mailfunktionen konnten nicht geladen werden.');
}

// Use the real Editor.js helpers and OfferTextVariableService brace aliases.
eval(substr($frontController, $start, $end - $start));

$template = json_encode([
    'time' => 1783484788347,
    'blocks' => [
        ['type'=>'paragraph', 'data'=>['text'=>'Hallo {responsible.name},']],
        ['type'=>'paragraph', 'data'=>['text'=>'Kunde: <br><b>{customer.name}</b>']],
        ['type'=>'paragraph', 'data'=>['text'=>'Lead: <br><b>{lead.subject}</b>']],
        ['type'=>'paragraph', 'data'=>['text'=>'Änderung: <br><b>{lead.change}</b>']],
        ['type'=>'paragraph', 'data'=>['text'=>'Lead im System: <br><b>{lead.url}</b>']],
    ],
    'version' => '2.31.6',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$mapped = wenzel_editorjs_apply_template_map((string)$template, [
    '{responsible.name}' => 'Werner Moritz',
    '{customer.name}' => 'AL-KO Production Austria GmbH',
    '{lead.subject}' => 'Kennenlernen',
    '{lead.change}' => 'Neuer Verlaufseintrag: Lagerung Akkus möglich',
    '{lead.url}' => 'https://weconnect.wenzel-logistics.com/admin/leads/show?id=480',
]);
if (!editorjs_is_json($mapped)) {
    throw new RuntimeException('Die strukturelle Lead-Platzhalterersetzung hat das Editor.js-JSON beschädigt.');
}

$html = wenzel_editorjs_to_html_mail($mapped);
foreach (['Werner Moritz', 'AL-KO Production Austria GmbH', 'Kennenlernen', 'Lagerung Akkus möglich', 'https://weconnect.wenzel-logistics.com/admin/leads/show?id=480'] as $needle) {
    if (!str_contains($html, $needle)) { throw new RuntimeException('Gerenderter Lead-Mailinhalt fehlt: '.$needle); }
}
foreach (['"blocks"', '"version"', '{"time"'] as $jsonFragment) {
    if (str_contains($html, $jsonFragment)) { throw new RuntimeException('Editor.js-JSON wird in der Lead-Mail sichtbar ausgegeben: '.$jsonFragment); }
}

echo "lead mail rendered Editor.js regression test passed\n";
