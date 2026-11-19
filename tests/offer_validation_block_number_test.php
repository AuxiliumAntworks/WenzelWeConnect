<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Bausteinnummer in der Angebotsprüfung (alle Mandanten, alle Prüfpunkte mit Bausteinbezug).
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockNumberingService;

$fail = static function (string $message): never { fwrite(STDERR, $message."\n"); exit(1); };

// 1) Jeder Prüfpunkt mit Bausteinlink trägt die Baustein-ID für die Nummernanzeige.
$source = (string)file_get_contents(__DIR__.'/../app/Services/OfferValidationService.php');
$linked = 0;
foreach (explode("\n", $source) as $line) {
    if (!str_contains($line, '/system/offers/block-edit/')) { continue; }
    $linked++;
    if (!str_contains($line, "'block_id'=>")) { $fail('Prüfpunkt mit Bausteinlink ohne block_id: '.trim($line)); }
}
if ($linked < 10) { $fail('Unerwartet wenige Prüfpunkte mit Bausteinbezug: '.$linked); }

// 2) Nummer wie Spalte „Nr.“ in offers/show.php: Logistik-Unterbaustein, Hauptpunkt, unnummeriert.
$blocks = [
    ['id'=>1,'block_code'=>'wenzel.cover','code'=>'wenzel.cover','display_number'=>'','is_enabled'=>1],
    ['id'=>2,'block_code'=>'logistics.services','code'=>'logistics.services','display_number'=>'2','is_enabled'=>1],
    ['id'=>3,'block_code'=>'wenzel.freight_matrix','code'=>'wenzel.freight_matrix','block_type'=>'freight_matrix','display_number'=>'3','is_enabled'=>1],
    ['id'=>4,'block_code'=>'wenzel.terms','code'=>'wenzel.terms','display_number'=>'4','is_enabled'=>1],
];
$numbers = OfferBlockNumberingService::overviewNumbers($blocks);
if ($numbers !== [1=>'', 2=>'2', 3=>'2.1', 4=>'4']) { $fail('Unerwartete Bausteinnummern: '.var_export($numbers, true)); }

// Gleichheit mit der Übersichtslogik aus offers/show.php (dort „—“ für leer).
$logistics = OfferBlockNumberingService::logisticsGroupNumberMap($blocks);
$contact = OfferBlockNumberingService::contactGroupNumberMap($blocks);
foreach ($blocks as $b) {
    $id = (int)$b['id'];
    $show = OfferBlockNumberingService::isUnnumbered($b) ? '—' : (string)($b['display_number'] ?: '—');
    if (isset($logistics[$id])) { $show = (string)$logistics[$id]['number']; }
    elseif (isset($contact[$id])) { $show = (string)$contact[$id]['number']; }
    if (($show === '—' ? '' : $show) !== $numbers[$id]) { $fail('Abweichung zur Übersicht bei Baustein '.$id); }
}
$showSource = (string)file_get_contents(__DIR__.'/../app/Views/offers/show.php');
foreach (['logisticsGroupNumberMap($blockInstances)', 'contactGroupNumberMap($blockInstances)', "isUnnumbered(\$b) ? '—' : (string)(\$b['display_number'] ?: '—')"] as $needle) {
    if (!str_contains($showSource, $needle)) { $fail('Übersichtslogik in show.php geändert, Prüfnummer abgleichen: '.$needle); }
}

// 3) Gerenderte Teilansicht: Nummer vor dem Titel, ohne Nummer unverändert.
$html = (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/offer_validation_panel_page.php').' block-numbers edit');
foreach (['>2.1 · Reguläre Frachtkosten falsch eingeordnet<', '>4 · Reguläre Frachtkosten falsch eingeordnet<', '>Pflichtbaustein nicht abgeschlossen: Deckblatt<', '>Kunden-Ansprechpartner fehlt<'] as $needle) {
    if (!str_contains($html, $needle)) { $fail('Titel fehlt im Prüfpanel: '.$needle); }
}
$html = (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/offer_validation_panel_page.php').' many edit');
if (str_contains($html, ' · Pflichtbaustein fehlt') || !str_contains($html, '>Pflichtbaustein fehlt: Frachtkosten<')) { $fail('Prüfpunkte ohne Bausteinbezug verändert.'); }

echo "offer validation block number test passed\n";
