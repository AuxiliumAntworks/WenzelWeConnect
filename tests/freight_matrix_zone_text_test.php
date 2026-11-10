<?php
declare(strict_types=1);
// Nutzerentscheidung 09.11.2026: Zonenangaben, die nicht eindeutig als PLZ erkennbar
// sind, gelten in allen Zonen-Importformaten als Freitext; gemischt → alle Zonen Text;
// mehrzeilige Zonenbezeichnungen mit Komma; „Eup“ gilt wie „Pal.“.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixParser as Parser;
use App\Services\FreightMatrixZoneText as ZoneText;
use App\Services\ZoneModelService;

function zoneTextAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

// Clear PLZ notations from the user decision, plus lists; everything else is text.
foreach (['9xxx', '9000', '90', 'PLZ 90', '80-90', '80xx–81xx', 'Plz. 80-85', '2, 3', '70-75; 88-94', '10/12', '12345', '123'] as $postal) {
    zoneTextAssert(ZoneText::isPostal($postal), 'Clear PLZ not recognised: '.$postal);
}
foreach (['', 'PLZ', 'Spar Wels', 'Billa 2355 Wr.Neudorf', '8010 Graz', '80-8059', '8-85', '123456', 'x80', '70-75- 88-94', 'PLZ PLZ 80', '80 xx'] as $text) {
    zoneTextAssert(!ZoneText::isPostal($text), 'Free text taken as PLZ: '.$text);
}
zoneTextAssert(ZoneText::hasDescendingRange('90-80') && !ZoneText::hasDescendingRange('80-90') && !ZoneText::hasDescendingRange('80xx-81xx'), 'Descending range check.');
$errors = [];
zoneTextAssert(ZoneText::labels([['80-85', '86']], [1, 2], $errors) === null && $errors === [], 'Pure PLZ rows became text.');
zoneTextAssert(ZoneText::labels([['80-85', 'Wels'], ['', 'Linz']], [1, 2], $errors) === [1=>'80-85', 2=>'Wels, Linz'] && $errors === [], 'Mixed rows not text.');
ZoneText::labels([['Wels', '']], [1, 2], $errors);
zoneTextAssert(count($errors) === 1 && str_contains($errors[0], 'Zone 2'), 'Missing text zone name accepted.');

// Original user table: text zones, a second label line and „bis 33 Eup“.
$user = "\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\n\tBilla 2355 Wr.Neudorf\tBilla 4694 Ohlsdorf\tSpar 4600 Wels\tSpar 3100 St.Pölten\tSpar Ebergassing\n\t\t\tSpar 4614 Marchtrenk\t\t\nbis 33 Eup\t€ 545,00\t€ 685,00\t€ 685,00\t€ 595,00\t€ 545,00\n";
foreach ([null, 'VP'] as $basis) {
    $r = Selection::validate($user, $basis);
    zoneTextAssert($r['ok'] && $r['schema'] === 'pallet_tier_text_zones' && $r['metadata']['zone_labels'][3] === 'Spar 4600 Wels, Spar 4614 Marchtrenk', 'User table: '.implode('; ', $r['errors']));
    zoneTextAssert(ZoneText::isTextZones($r) && $r['rows'][0]['label'] === 'bis 33 Pal.', 'User table tier/text flag.');
}

// Parcel prices: free-text zone names instead of PLZ.
$parcel = "\tZone 1\tZone 2\n\tBilla Wr.Neudorf\tSpar Wels\nbis 5 kg\t5,00 €\t6,00 €\nbis 10 kg\t7,00 €\t8,00 €";
$r = Selection::validate($parcel, 'PP');
zoneTextAssert($r['ok'] && ZoneText::isTextZones($r) && $r['metadata']['zone_labels'] === [1=>'Billa Wr.Neudorf', 2=>'Spar Wels'] && $r['metadata']['is_parcel_shipping'] === 1, 'Parcel text zones: '.implode('; ', $r['errors']));
$r['country_code'] = 'AT';
$payload = ZoneModelService::payloadFromValidation($r, 'Synthetic origin');
zoneTextAssert(!empty($payload['text_zones']) && array_column($payload['zones'], 'name') === ['Billa Wr.Neudorf', 'Spar Wels'], 'Parcel text zone model payload.');
$r = Selection::validate(str_replace("\tBilla Wr.Neudorf\tSpar Wels", "\t80xx-81xx\t9xxx", $parcel), 'PP');
zoneTextAssert($r['ok'] && !ZoneText::isTextZones($r) && $r['metadata']['plz_rows'] === [['80xx-81xx', '9xxx']], 'Parcel clear PLZ not kept.');
zoneTextAssert(!Selection::validate(str_replace("\tBilla Wr.Neudorf\tSpar Wels", "\t81xx-80xx\t9xxx", $parcel), 'PP')['ok'], 'Descending parcel PLZ accepted.');
zoneTextAssert(!Selection::validate(str_replace("\tBilla Wr.Neudorf\tSpar Wels", "\t<b>x</b>\tSpar Wels", $parcel), 'PP')['ok'], 'Markup zone name accepted.');

// Zone blocks („Zone 1: …“).
$blocks = "Zone 1: \tWien Nord\nPalettenanzahl =\t1\t2\nFrachtpreis:\t85\t96\nZone 2: \t40/41\nPalettenanzahl =\t1\t2\nFrachtpreis:\t90\t99";
$r = Parser::validate($blocks);
zoneTextAssert($r['ok'] && ZoneText::isTextZones($r) && $r['metadata']['zone_labels'] === [1=>'Wien Nord', 2=>'40/41'], 'Zone block text: '.implode('; ', $r['errors']));
$r = Parser::validate(str_replace('Wien Nord', '10/11', $blocks));
zoneTextAssert($r['ok'] && !ZoneText::isTextZones($r) && $r['metadata']['plz_rows'] === [['10/11', '40/41']], 'Zone block PLZ not kept.');

// Generic country/zone table.
$generic = "AT\tZone 1\tZone 2\n\tBilla Wien\tSpar Wels\n1\t10,00\t20,00\n2\t15,00\t25,00";
$r = Parser::validate($generic);
zoneTextAssert($r['ok'] && ZoneText::isTextZones($r) && $r['metadata']['zone_labels'] === [1=>'Billa Wien', 2=>'Spar Wels'] && $r['row_count'] === 2, 'Generic text zones: '.implode('; ', $r['errors']));
$r = Parser::validate(str_replace("\tBilla Wien\tSpar Wels", "PLZ\t10-19\t40-49", $generic));
zoneTextAssert($r['ok'] && !ZoneText::isTextZones($r) && isset($r['metadata']['plz_rows']), 'Generic PLZ not kept.');

// EWP weight tiers: mixed row becomes text; a pure PLZ row has no storage there.
$ewp = "PLZ\tZONE 1\tZONE 2\n\tGraz\t80xx\nEWP - 100kg\t24,78 €\t33,10 €";
$r = Selection::validate($ewp, 'FP');
zoneTextAssert($r['ok'] && $r['metadata']['zone_labels'] === [1=>'Graz', 2=>'80xx'], 'EWP mixed row: '.implode('; ', $r['errors']));
zoneTextAssert(!Selection::validate(str_replace('Graz', '81xx', $ewp), 'FP')['ok'], 'EWP pure PLZ row accepted.');

echo "Zone text: PLZ recognition, free-text fallback in parcel, pallet tier, zone block, generic, EWP and user table passed\n";
