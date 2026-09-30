<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\SpotPriceRequestRenderer as R;

function checkMailFormat(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$pdo = new PDO('sqlite::memory:');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$request = ['id'=>18, 'request_type'=>'ftl', 'customer_name'=>'voestalpine Turnout Technology Zeltweg GmbH'];
$days = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag'];
$sender = ['name'=>$request['customer_name'], 'street'=>'Alpinestraße 1', 'zip'=>'8740', 'city'=>'Zeltweg', 'country'=>'AT',
    'loading_schedule_hint'=>implode("\n", array_map(static fn($day) => $day.': 06:00–13:00 Uhr', $days))];
$recipient = ['country'=>'AT', 'zip'=>'8605', 'city'=>'Kapfenberg'];
$payload = ['type'=>'ftl', 'requested_price_mode'=>'total', 'loading_date_from'=>'2026-10-02',
    'relations'=>[['sender_stops'=>[$sender], 'recipient_stops'=>[$recipient]]]];
$templates = [
    "Hallo,\n\nbitte um eine Preisantwort.\n\n{price_request.summary}\n\nPreisantwort abgeben:\n{price_request.url}\n\nAblehnen:\n{price_request.reject_url}\n\nFreundliche Grüße\n{user.name}",
    json_encode(['blocks'=>[
        ['type'=>'paragraph', 'data'=>['text'=>'Hallo, bitte um eine Preisantwort.']],
        ['type'=>'paragraph', 'data'=>['text'=>'{price_request.summary}']],
        ['type'=>'paragraph', 'data'=>['text'=>'Preisantwort abgeben:<br>{price_request.url}<br>Ablehnen:<br>{price_request.reject_url}']],
        ['type'=>'paragraph', 'data'=>['text'=>'Freundliche Grüße<br>{user.name}']],
    ]], JSON_UNESCAPED_UNICODE),
    '<p>Hallo, bitte um eine Preisantwort.</p><p>{price_request.summary}</p><p><a href="{price_request.url}">Preisantwort abgeben</a> · <a href="{price_request.reject_url}">Ablehnen</a></p><p>Freundliche Grüße<br>{user.name}</p>',
];
foreach ($templates as $template) {
    $html = R::mailTemplateHtml($template, $request, $payload, ['name'=>'Test Disposition']);
    checkMailFormat(str_contains($html, 'Anfrageübersicht') && str_contains($html, 'Relation 1'), 'Missing summary headings');
    checkMailFormat(str_contains($html, '<strong>Gewünschte Preisart:</strong> Gesamtpreis'), 'Missing requested price mode');
    checkMailFormat(str_contains($html, 'noch nicht zugeordnet'), 'Missing unassigned offer');
    checkMailFormat(substr_count($html, 'Alpinestraße 1') === 1, 'Address duplicated in route and schedule');
    checkMailFormat(str_contains($html, '8740 Zeltweg') && str_contains($html, '8605 Kapfenberg'), 'Missing route endpoints');
    checkMailFormat(substr_count($html, 'Österreich') === 2, 'Country names missing');
    foreach ($days as $day) { checkMailFormat(str_contains($html, '<strong>'.$day.':</strong> 06:00–13:00 Uhr<br>'), 'Missing day '.$day); }
    checkMailFormat(!str_contains($html, '<strong>Entladezeiten</strong>'), 'Unknown hours must not be invented');
    foreach (['Hallo', 'Freundliche Grüße', 'Test Disposition', '/system/offers/price-requests/show?id=18', '/system/offers/price-requests/reject?id=18'] as $text) {
        checkMailFormat(str_contains($html, $text), 'Template content lost: '.$text);
    }
    checkMailFormat(!str_contains($html, 'WCPRMAIL') && !str_contains($html, '{price_request.'), 'Unresolved marker');
}
$preview = R::mailTemplateHtml($templates[2], $request, $payload, ['name'=>'Test Disposition']);
foreach (['ltl', 'piecegut', 'ftl'] as $type) {
    $multiple = $payload;
    $multiple['type'] = $type;
    $multiple['relations'][0]['sender_stops'][] = ['name'=>'Lager <West> & Süd', 'street'=>'Weg 2', 'country'=>'DE', 'city'=>'Berlin', 'loading_schedule_hint'=>"Samstag: 08:00–12:00, 13:00–16:00 Uhr\nTor <3> & Anmeldung\n<script>alert(1)</script>"];
    $multiple['relations'][0]['recipient_stops'][0]['loading_schedule_hint'] = 'Sonntag: nach Vereinbarung';
    $multiple['relations'][] = ['sender_country'=>'AT', 'sender_zip'=>'4020', 'recipient_country'=>'DE', 'recipient_zip'=>'80331'];
    foreach ($templates as $template) {
        $html = R::mailTemplateHtml($template, array_replace($request, ['request_type'=>$type]), $multiple, ['name'=>'<img src=x onerror=alert(1)>']);
        foreach (['Abholstelle 2', 'Relation 2', 'Entladezeiten', 'Sonntag', 'nach Vereinbarung', '08:00–12:00, 13:00–16:00 Uhr', 'Lager &lt;West&gt; &amp; Süd', 'Tor &lt;3&gt; &amp; Anmeldung', '&lt;script&gt;'] as $text) {
            checkMailFormat(str_contains($html, $text), 'Multi-stop content lost: '.$text);
        }
        checkMailFormat(!str_contains($html, '<script>') && !str_contains($html, '<img '), 'Unescaped user content');
    }
}
$custom = R::mailTemplateHtml('Eigener Text für {customer.name}.', $request, $payload, []);
checkMailFormat(!str_contains($custom, 'Anfrageübersicht') && str_contains($custom, 'Eigener Text für voestalpine'), 'Template without summary changed');
if (($argv[1] ?? '') === '--preview') {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:20px"><main style="max-width:720px;margin:auto">'.$preview.'</main></body></html>';
} else {
    echo "price request mail format tests passed\n";
}
