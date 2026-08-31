<?php
declare(strict_types=1);

$frontController = file_get_contents(dirname(__DIR__).'/public/index.php');
if (!is_string($frontController)) {
    throw new RuntimeException('Front Controller nicht verfügbar.');
}

$start = strpos($frontController, 'function wenzel_mail_template_value_for_editor_block');
$end = strpos($frontController, 'function wenzel_mail_font_size_pt', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Editor.js-Mailfunktionen konnten nicht geladen werden.');
}

if (!function_exists('offer_placeholder_map_with_brace_aliases')) {
    function offer_placeholder_map_with_brace_aliases(array $map): array { return $map; }
}
if (!function_exists('editorjs_is_json')) {
    function editorjs_is_json(?string $value): bool {
        $data = json_decode(trim((string)$value), true);
        return is_array($data) && isset($data['blocks']) && is_array($data['blocks']);
    }
}
if (!function_exists('e')) {
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('editorjs_html')) {
    function editorjs_html(?string $value, array $options = []): string {
        $data = json_decode((string)$value, true);
        if (!is_array($data)) { return ''; }
        $html = '';
        foreach ((array)($data['blocks'] ?? []) as $block) {
            $text = (string)($block['data']['text'] ?? '');
            if ($text !== '') { $html .= '<p>'.$text.'</p>'; }
        }
        return $html;
    }
}
if (!function_exists('editorjs_plain_text')) {
    function editorjs_plain_text(?string $value): string {
        $data = json_decode((string)$value, true);
        if (!is_array($data)) { return (string)$value; }
        return implode("\n", array_map(
            static fn(array $block): string => strip_tags((string)($block['data']['text'] ?? '')),
            (array)($data['blocks'] ?? [])
        ));
    }
}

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
