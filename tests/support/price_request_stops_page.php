<?php
declare(strict_types=1);
ob_start(); $argv[1]='/system/offers/price-requests/show'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
$pdo = new PDO('sqlite::memory:');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$schedule = implode("\n", array_map(static fn($day) => $day.': 06:00–13:00 Uhr', ['Montag','Dienstag','Mittwoch','Donnerstag','Freitag']));
$sender = ['name'=>'voestalpine Turnout Technology Zeltweg GmbH','street'=>'Alpinestraße 1','country'=>'AT','zip'=>'8740','city'=>'Zeltweg','loading_schedule_hint'=>$schedule];
$recipient = ['name'=>'Empfangslager','street'=>'Lagerstraße 2','country'=>'DE','zip'=>'80331','city'=>'München','loading_schedule_hint'=>"Montag: 08:00–12:00, 13:00–16:00 Uhr\nAnmeldung bei Tor 2 erforderlich."];
$payload = ['type'=>'ftl','relations'=>[['sender_stops'=>[$sender], 'recipient_stops'=>[$recipient], 'quantity'=>'1']]];
page_start('Preisanfrage #18');
echo '<div class="uk-grid-large uk-margin-top" uk-grid><div class="uk-width-2-3@m">';
echo App\Services\SpotPriceRequestRenderer::detailTransportHtml($payload);
echo '</div><aside class="uk-width-1-3@m"><div class="w-pr-panel">Antworten / Kontext</div></aside></div>';
page_end();
