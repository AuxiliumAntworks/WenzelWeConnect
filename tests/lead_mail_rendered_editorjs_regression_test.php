<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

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

$mapped = \App\Services\MailEditorService::applyMap((string)$template, [
    '{responsible.name}' => 'Werner Moritz',
    '{customer.name}' => 'AL-KO Production Austria GmbH',
    '{lead.subject}' => 'Kennenlernen',
    '{lead.change}' => 'Neuer Verlaufseintrag: Lagerung Akkus möglich',
    '{lead.url}' => 'https://weconnect.wenzel-logistics.com/system/leads/show?id=480',
]);
if (!editorjs_is_json($mapped)) {
    throw new RuntimeException('Die strukturelle Lead-Platzhalterersetzung hat das Editor.js-JSON beschädigt.');
}

$html = \App\Services\MailEditorService::html($mapped);
foreach (['Werner Moritz', 'AL-KO Production Austria GmbH', 'Kennenlernen', 'Lagerung Akkus möglich', 'https://weconnect.wenzel-logistics.com/system/leads/show?id=480'] as $needle) {
    if (!str_contains($html, $needle)) { throw new RuntimeException('Gerenderter Lead-Mailinhalt fehlt: '.$needle); }
}
foreach (['"blocks"', '"version"', '{"time"'] as $jsonFragment) {
    if (str_contains($html, $jsonFragment)) { throw new RuntimeException('Editor.js-JSON wird in der Lead-Mail sichtbar ausgegeben: '.$jsonFragment); }
}

echo "lead mail rendered Editor.js regression test passed\n";
