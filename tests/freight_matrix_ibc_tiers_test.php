<?php
declare(strict_types=1);
// Nutzerentscheidung 09.11.2026: quantity tiers of any load unit („1 IBC“, „bis 3 IBC“, „ab 6 IBC“)
// follow the chosen price basis; Palettenpreise (FP) are unchanged prices per load unit.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixParser as Parser;
function ibcTierCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function ibcTierInput(): string
{
    return "\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\n"
        ."\tUntersteiermark\tObersteiermark\tOberösterreich\tWien, Niederösterreich\tRest Österreich\n"
        ."1 IBC\t€ 44,39\t€ 97,68\t€ 114,18\t€ 97,05\t€ 140,67\n"
        ."bis 3 IBC\t€ 35,50\t€ 65,71\t€ 102,77\t€ 87,34\t€ 118,90\n"
        ."bis 5 IBC\t€ 31,96\t€ 56,84\t€ 71,94\t€ 61,15\t€ 108,98\n"
        ."ab 6 IBC\t€ 26,62\t€ 49,71\t€ 61,51\t€ 52,28\t€ 80,55\n";
}
function ibcTierPrices(): array { return [[44.39,97.68,114.18,97.05,140.67],[35.5,65.71,102.77,87.34,118.9],[31.96,56.84,71.94,61.15,108.98],[26.62,49.71,61.51,52.28,80.55]]; }
$input = ibcTierInput();
$regions = [1=>'Untersteiermark',2=>'Obersteiermark',3=>'Oberösterreich',4=>'Wien, Niederösterreich',5=>'Rest Österreich'];
$lines = explode("\n", rtrim($input, "\n"));
$markdown = implode("\n", array_map(static fn(string $line): string => '| '.implode(' | ', explode("\t", $line)).' |', $lines));
foreach ([$input, str_replace("\t", ';', $input), $markdown, "\xEF\xBB\xBF".str_replace("\n", "\r\n", $input), str_replace(' ', "\xc2\xa0", $input), "IBC-Preise Steiermark\n".$input] as $variant) {
    $r = Selection::validate($variant, 'FP');
    ibcTierCheck($r['ok'], 'User matrix rejected: '.implode('; ', $r['errors']));
    ibcTierCheck($r['schema'] === 'pallet_tier_text_zones' && $r['price_basis'] === 'FP' && $r['metadata']['tier_unit'] === 'IBC', 'Schema/basis/unit.');
    ibcTierCheck($r['zone_numbers'] === [1,2,3,4,5] && $r['metadata']['zone_labels'] === $regions, 'Text zones.');
    ibcTierCheck(array_column($r['rows'], 'label') === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'], 'Labels.');
    ibcTierCheck(array_column($r['rows'], 'pallet_count') === [1,3,5,6] && array_column($r['rows'], 'tier_prefix') === ['','bis','bis','ab'], 'Quantities/prefixes.');
    ibcTierCheck(array_column($r['rows'], 'mode') === ['FP','FP','FP','FP'], 'Mode.');
    foreach ($r['rows'] as $i => $row) {
        ibcTierCheck(array_values($row['prices']) === ibcTierPrices()[$i], 'Price changed in row '.$i.'.');
        ibcTierCheck($row['weight_from_kg'] === null && $row['weight_to_kg'] === null, 'Invented weight.');
    }
    ibcTierCheck(array_column($r['rows'], 'info') === ['Preis je Lademittel','Preis je Lademittel bis zur angegebenen Menge','Preis je Lademittel bis zur angegebenen Menge','Preis je Lademittel ab der angegebenen Menge'], 'Info texts.');
    ibcTierCheck(Selection::validate($variant, 'FP') === $r, 'Repeat differs.');
}
// The pasted header without its leading empty cell is a clear error, never shifted.
$shifted = Selection::validate(ltrim($input, "\t"), 'FP');
ibcTierCheck(!$shifted['ok'] && in_array('Zeile 1: In der Kopfzeile muss die erste Zelle leer bleiben; die Zonen beginnen in Spalte 2.', $shifted['errors'], true), 'Shifted header not reported.');
// Price basis decides: VP keeps shipment semantics; PP stays with the package parser.
// Nutzerentscheidung 10.11.2026: „ab …“ bei Sendungspreisen ist Preis je Lademittel, unverändert und als „je IBC“ markiert.
$vp = Selection::validate($input, 'VP');
$vpFrom = end($vp['rows']);
ibcTierCheck($vp['ok'] && $vpFrom['label'] === 'ab 6 IBC je IBC' && $vpFrom['prices'][1] === 26.62 && $vpFrom['info'] === 'Preis je Lademittel ab der angegebenen Menge', 'VP ab: '.implode('; ', $vp['errors']).' '.json_encode($vpFrom, JSON_UNESCAPED_UNICODE));
$vpBis = Selection::validate(str_replace("ab 6 IBC\t€ 26,62\t€ 49,71\t€ 61,51\t€ 52,28\t€ 80,55\n", '', $input), 'VP');
ibcTierCheck($vpBis['ok'] && array_column($vpBis['rows'], 'mode') === ['VP','VP','VP'] && $vpBis['rows'][1]['prices'][1] === 35.5 && $vpBis['rows'][1]['info'] === 'Pauschalpreis bis zur angegebenen Menge', 'VP up-to semantics.');
ibcTierCheck(Selection::validate($input, 'PP')['schema'] === 'parcel_weight_zones', 'PP must stay with the package parser.');
ibcTierCheck(!Selection::validate($input, 'GW')['ok'], 'GW accepted.');
// Without an explicit basis (forms opened before the change) nothing changes.
ibcTierCheck(Parser::validate($input)['schema'] === 'parcel_weight_zones' && Selection::validate($input, null)['schema'] === 'parcel_weight_zones', 'Legacy path changed.');
// Rows without a unit use the selected load unit; unknown units are passed on as text.
$plain = Selection::validate(str_replace(' IBC', '', $input), 'FP');
ibcTierCheck($plain['ok'] && array_column($plain['rows'], 'label') === ['1','bis 3','bis 5','ab 6'] && !isset($plain['metadata']['tier_unit']), 'Unitless rows.');
$custom = Selection::validate(str_replace('IBC', 'Kanister', $input), 'FP');
ibcTierCheck($custom['ok'] && $custom['metadata']['tier_unit'] === 'Kanister' && $custom['rows'][3]['label'] === 'ab 6 Kanister', 'Unknown unit text.');
$mixedCase = Selection::validate(str_replace('bis 5 IBC', 'bis 5 ibc', $input), 'FP');
ibcTierCheck($mixedCase['ok'], 'Case of the unit must not matter.');
// Pallet notations keep their established labels, now also with „ab“ for FP.
$pal = Selection::validate(str_replace('IBC', 'Pal.', $input), 'FP');
ibcTierCheck($pal['ok'] && array_column($pal['rows'], 'label') === ['1 Pal.','bis 3 Pal.','bis 5 Pal.','ab 6 Pal.'] && !isset($pal['metadata']['tier_unit']) && !array_key_exists('tier_prefix', $pal['rows'][0]), 'Pallet tiers.');
// Weight, length and currency words are never load units: such tables keep their parsers.
$kg = "\tZone 1\n\t1000-9999\nbis 30 kg\t5,00\n";
ibcTierCheck(Selection::validate($kg, 'FP')['schema'] === 'parcel_weight_zones' && Selection::validate($kg, 'PP')['ok'], 'Weight tiers rerouted.');
foreach ([
    str_replace('bis 5 IBC', 'bis 5 HP', $input),                       // two load units
    str_replace('bis 5 IBC', 'bis 3 IBC', $input),                      // not ascending
    str_replace('ab 6 IBC', 'Komplett', $input),                        // full load needs a shipment price
    str_replace('€ 44,39', 'bad', $input),
    str_replace('€ 44,39', '', $input),
    str_replace('Untersteiermark', '', $input),
    str_replace('Zone 5', 'Zone 4', $input),
    $input."wrong row\n",
    str_replace("€ 140,67\n", "€ 140,67\tx\n", $input),
] as $invalid) {
    ibcTierCheck(!Selection::validate($invalid, 'FP')['ok'], 'Invalid input accepted: '.$invalid);
}
// Nutzerentscheidung 26.11.2026: „ab N“ in jeder Zeile (gilt bis zur nächsten Grenze); Mengen bleiben aufsteigend.
$fromInside = Selection::validate(str_replace('bis 3 IBC', 'ab 3 IBC', $input), 'FP');
ibcTierCheck($fromInside['ok'] && array_column($fromInside['rows'], 'label') === ['1 IBC','ab 3 IBC','bis 5 IBC','ab 6 IBC'], '„ab“ inside the table: '.implode('; ', $fromInside['errors']));
$afterFrom = Selection::validate($input."bis 9 IBC\t1\t2\t3\t4\t5\n", 'FP');
ibcTierCheck($afterFrom['ok'] && array_column($afterFrom['rows'], 'label') === ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC','bis 9 IBC'], 'Rows after „ab“: '.implode('; ', $afterFrom['errors']));
echo "IBC tiers: user matrix in 6 formats, FP unit prices, shifted header, VP/PP/GW/legacy routing, unitless/unknown units, pallet labels, weight tiers and 10 invalid cases, „ab“ inside the table passed\n";

// Nutzerentscheidung 10.11.2026: nur „x Lademittel“, „bis x Lademittel“, „ab x Lademittel“.
// „x Lademittel“ ist in Staffeltabellen für jede Menge zulässig: genau diese Menge,
// Preis unverändert gemäß Preisbasis, kein Info-Text.
foreach (['FP', 'VP'] as $exactBasis) {
    // „ab …“ gilt nur bei Palettenpreisen; für Sendungspreise endet die Tabelle mit „bis 6 IBC“.
    $exactInput = $exactBasis === 'VP' ? str_replace('ab 6 IBC', 'bis 6 IBC', $input) : $input;
    $exact = Selection::validate(str_replace('bis 3 IBC', '3 IBC', $exactInput), $exactBasis);
    ibcTierCheck($exact['ok'], 'Exact quantity rejected ('.$exactBasis.'): '.implode('; ', $exact['errors']));
    $row = $exact['rows'][1];
    ibcTierCheck($row['label'] === '3 IBC' && $row['pallet_count'] === 3 && $row['tier_prefix'] === '' && $row['info'] === '', 'Exact quantity row ('.$exactBasis.').');
    ibcTierCheck($row['prices'][1] === 35.5 && $row['prices'][5] === 118.9, 'Exact quantity price changed ('.$exactBasis.').');
}
echo "OK exact quantities\n";
