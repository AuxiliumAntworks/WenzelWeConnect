<?php
declare(strict_types=1);
// Mautkosten je Relation im Tagespreis-Baustein (Nutzerauftrag 11.11.2026).
require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Services\SpotPricePackageService as Packages;
use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};

// Bestandsdaten ohne Maut bleiben unverändert (kein neuer Schlüssel im normalisierten Stand).
$legacy = Spot::normalizeRows([['spot_type'=>'ltl', 'sender_zip'=>'8055', 'recipient_zip'=>'9000', 'quantity'=>'1', 'price'=>'10']]);
$assert(!array_key_exists('relation_toll', $legacy[0]), 'Legacy rows must not gain a toll key.');
foreach (['', 'abc', '0', '0,00', '-5', str_repeat('1', 41), ['x']] as $invalid) {
    $assert(Spot::relationTollValue($invalid) === '', 'Invalid toll accepted: '.json_encode($invalid));
}
$assert(Spot::relationTollValue(' 45,50 ') === '45,50', 'Valid toll trimmed incorrectly.');

$post = [
    'spot_ltl_relations' => [
        ['spot_type'=>'ltl', 'sender_zip'=>'8055', 'recipient_zip'=>'9000', 'toll'=>'45,50', 'positions'=>[
            ['quantity'=>'2', 'loading_unit_code'=>'EUR', 'price'=>'100,50'],
            ['quantity'=>'3', 'loading_unit_code'=>'EUR', 'price'=>'50'],
        ]],
        // Gesamtpreis-Eingabe: Fracht ohne Maut, Verteilung auf Lademittel ohne Maut.
        ['spot_type'=>'piecegut', 'sender_zip'=>'8055', 'recipient_zip'=>'1010', 'price_mode'=>'total', 'total_price'=>'700', 'toll'=>'30', 'positions'=>[
            ['quantity'=>'4', 'loading_unit_code'=>'EUR'],
        ]],
        ['spot_type'=>'ltl', 'sender_zip'=>'8055', 'recipient_zip'=>'4020', 'toll'=>'', 'positions'=>[
            ['quantity'=>'1', 'loading_unit_code'=>'EUR', 'price'=>'99'],
        ]],
    ],
    'spot_ftl_relations' => [
        ['sender_zip'=>'8055', 'recipient_zip'=>'80331', 'toll'=>'120', 'positions'=>[
            ['quantity'=>'2', 'trailer'=>'Planentrailer', 'loading_type'=>'side', 'price'=>'800'],
            ['quantity'=>'1', 'trailer'=>'Mega', 'loading_type'=>'rear', 'price'=>'500'],
        ]],
    ],
];
$rows = Spot::rowsFromPost($post, ['EUR'=>'Europalette']);
$assert(count($rows) === 6, 'Unexpected row count: '.count($rows));
$assert($rows[0]['relation_toll'] === '45,50' && $rows[1]['relation_toll'] === '45,50', 'LTL toll not stored on each relation row.');
$assert($rows[2]['relation_toll'] === '30' && $rows[2]['price'] === '175', 'Total mode must distribute freight without toll.');
$assert(!array_key_exists('relation_toll', $rows[3]), 'Empty toll stored.');
$assert($rows[4]['relation_toll'] === '120' && $rows[5]['relation_toll'] === '120', 'FTL toll not stored on each position row.');

// Editor-Wiederherstellung.
$groups = Spot::ltlGroups($rows);
$assert($groups[0]['toll'] === '45,50' && $groups[1]['toll'] === '30' && $groups[2]['toll'] === '', 'LTL editor groups lost toll.');
$ftlGroups = Spot::ftlGroups($rows);
$assert(count($ftlGroups) === 1 && $ftlGroups[0]['relation_toll'] === '120' && count($ftlGroups[0]['positions']) === 2, 'FTL editor group lost toll.');

// Relationssumme: Maut einmal je Relation.
$assert(Spot::relationTotalWithToll([$rows[0], $rows[1]]) === 396.5, 'LTL relation total without toll.');
$assert(Spot::relationTotalWithToll([$rows[4], $rows[5]]) === 2220.0,'FTL relation total without toll.');
$assert(Spot::relationTotalWithToll([['quantity'=>'1', 'price'=>'', 'relation_toll'=>'12']]) === 12.0, 'Toll-only relation total missing.');
$assert(Spot::relationTotalWithToll([['quantity'=>'1', 'price'=>'']]) === null, 'Missing price must stay null.');

foreach ([true, false] as $unitPrices) {
    $data = ['spot_rows'=>$rows, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>$unitPrices, 'spot_show_ftl_unit_prices_pdf'=>$unitPrices,
        'spot_pdf_total_settings_v1'=>true, 'spot_show_ltl_total_price_pdf'=>true, 'spot_show_ftl_total_price_pdf'=>true,
        'spot_show_ltl_relation_total_price_pdf'=>true];
    $html = Renderer::html($data);
    $plain = Renderer::plain($data);
    $assert(substr_count($html, '>Mautkosten</td>') === ($unitPrices ? 3 : 0), 'Toll row visibility must follow the price column.');
    $assert(substr_count($plain, 'Mautkosten: ') === ($unitPrices ? 3 : 0), 'Plain toll visibility must follow the price column.');
    if ($unitPrices) {
        foreach (['45,50 EUR', '30,00 EUR', '120,00 EUR'] as $amount) {
            $assert(str_contains($html, $amount) && str_contains($plain, 'Mautkosten: '.$amount), 'Toll amount missing: '.$amount);
        }
    }
    // LTL: 351 + 45,50 + 700 + 30 + 99 = 1.225,50; FTL: 2.100 + 120 = 2.220,00.
    $assert(str_contains($html, '1.225,50 EUR') && str_contains($plain, 'Gesamtpreis Stückgut / Teilladung: 1.225,50 EUR'), 'LTL category total must include toll once.');
    $assert(str_contains($html, '2.220,00 EUR') && str_contains($plain, 'Gesamtpreis Komplettladung: 2.220,00 EUR'), 'FTL category total must include toll once.');
    foreach (['396,50 EUR', '730,00 EUR', '99,00 EUR'] as $amount) {
        $assert(str_contains($plain, 'Gesamtpreis der Relation: '.$amount), 'Relation total wrong: '.$amount);
    }
}

// Ohne Maut ist die Ausgabe identisch zum Stand ohne Mautfeld.
$withoutToll = array_map(static function (array $row): array { unset($row['relation_toll']); return $row; }, $rows);
$baseData = ['spot_rows'=>$withoutToll, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>true, 'spot_show_ftl_unit_prices_pdf'=>true];
$assert(!str_contains(Renderer::html($baseData), 'Mautkosten') && !str_contains(Renderer::plain($baseData), 'Mautkosten'), 'Toll row shown without toll.');

// Preispakete: Maut im Paketbetrag, einmal je Relation, keine eigene Zeile.
$packagePost = $post;
$packagePost['spot_ltl_relations'][0]['price_package'] = 'p1';
$packagePost['spot_ftl_relations'][0]['price_package'] = 'p1';
$packageRows = Spot::rowsFromPost($packagePost, ['EUR'=>'Europalette']);
$summaries = Packages::summaries($packageRows);
$assert(abs($summaries['p1']['amount'] - (351 + 45.5 + 2100 + 120)) < 0.001, 'Package amount must include toll once per relation: '.$summaries['p1']['amount']);
$packageHtml = Renderer::html(['spot_rows'=>$packageRows, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>true, 'spot_show_ftl_unit_prices_pdf'=>true]);
$assert(substr_count($packageHtml, '>Mautkosten</td>') === 1, 'Package relations must not show their own toll row.');

// „Maut extra ausweisen“ (Nachtrag 11.11.2026): Standard aus; an = „zzgl. Mautkosten“ immer, in keiner Summe.
$assert(!array_key_exists('relation_toll_extra', $rows[0]), 'Extra flag must default to off and stay absent.');
$assert($groups[0]['toll_extra'] === '0', 'Editor group default must be off.');
$extraPost = $post;
$extraPost['spot_ltl_relations'][0]['toll_extra'] = '1';
$extraPost['spot_ltl_relations'][2]['toll_extra'] = '1'; // ohne Betrag: kein Flag
$extraPost['spot_ftl_relations'][0]['toll_extra'] = '1';
$extraRows = Spot::rowsFromPost($extraPost, ['EUR'=>'Europalette']);
$assert($extraRows[0]['relation_toll_extra'] === '1' && $extraRows[1]['relation_toll_extra'] === '1' && $extraRows[4]['relation_toll_extra'] === '1', 'Extra flag not stored.');
$assert(!array_key_exists('relation_toll_extra', $extraRows[3]), 'Extra flag stored without toll.');
$assert(Spot::ltlGroups($extraRows)[0]['toll_extra'] === '1' && Spot::ftlGroups($extraRows)[0]['relation_toll_extra'] === '1', 'Editor lost extra flag.');
$assert(Spot::relationTotalWithToll([$extraRows[0], $extraRows[1]]) === 351.0, 'Extra toll must not enter the relation total.');
$assert(Spot::relationTotalWithToll([['quantity'=>'1', 'price'=>'', 'relation_toll'=>'12', 'relation_toll_extra'=>'1']]) === null, 'Extra toll alone is no relation price.');
foreach ([true, false] as $unitPrices) {
    $data = ['spot_rows'=>$extraRows, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>$unitPrices, 'spot_show_ftl_unit_prices_pdf'=>$unitPrices,
        'spot_pdf_total_settings_v1'=>true, 'spot_show_ltl_total_price_pdf'=>true, 'spot_show_ftl_total_price_pdf'=>true, 'spot_show_ltl_relation_total_price_pdf'=>true];
    $html = Renderer::html($data);
    $plain = Renderer::plain($data);
    $assert(substr_count($html, '>zzgl. Mautkosten</td>') === 2 && substr_count($plain, 'zzgl. Mautkosten: ') === 2, 'Extra toll lines must always show.');
    $assert(str_contains($plain, 'zzgl. Mautkosten: 45,50 EUR') && str_contains($plain, 'zzgl. Mautkosten: 120,00 EUR'), 'Extra toll amounts wrong.');
    $assert(substr_count($html, '>Mautkosten</td>') === ($unitPrices ? 1 : 0), 'Included toll keeps the price-column rule.');
    // LTL: 351 + 700 + 30 + 99 = 1.180,00; FTL: 2.100,00. Mit extra Maut heißt es „Preis“ statt „Gesamtpreis“.
    $assert(str_contains($plain, 'Preis Stückgut / Teilladung: 1.180,00 EUR') && str_contains($plain, 'Preis Komplettladung: 2.100,00 EUR'), 'Extra toll entered a category total or label not „Preis“.');
    $assert(!str_contains($plain, 'Gesamtpreis Stückgut') && !str_contains($plain, 'Gesamtpreis Komplettladung'), 'Category label must switch to „Preis“.');
    $assert(str_contains($plain, 'Preis der Relation: 351,00 EUR') && !str_contains($plain, 'Gesamtpreis der Relation: 351,00 EUR'), 'Extra relation must be labelled „Preis der Relation“.');
    $assert(str_contains($plain, 'Gesamtpreis der Relation: 730,00 EUR'), 'Other relations keep „Gesamtpreis der Relation“.');
    // Reihenfolge (Nachtrag 3): eine gesammelte Zeile direkt unter dem Transportart-Preis, nicht an der Relation.
    $assert(str_contains($plain, "Preis Stückgut / Teilladung: 1.180,00 EUR\nzzgl. Mautkosten: 45,50 EUR"), 'LTL extra toll must follow the category price.');
    $assert(str_contains($plain, "Preis Komplettladung: 2.100,00 EUR\nzzgl. Mautkosten: 120,00 EUR"), 'FTL extra toll must follow the category price.');
    $assert(!str_contains($plain, "Preis der Relation: 351,00 EUR\nzzgl."), 'Extra toll must not stay at the relation.');
    $h1 = strpos($html, '>Preis</span>'); $ht1 = strpos($html, '>zzgl. Mautkosten</td>');
    $assert($h1 !== false && $ht1 > $h1 && $ht1 > strpos($html, '>Preis der Relation</td>'), 'HTML extra toll must follow the category price.');
    $assert(substr_count($html, '>Preis</span>') === 2 && !str_contains($html, '>Gesamtpreis</span>'), 'Category heading must read „Preis“.');
}
$extraPackagePost = $extraPost;
$extraPackagePost['spot_ltl_relations'][0]['price_package'] = 'p1';
$extraPackagePost['spot_ftl_relations'][0]['price_package'] = 'p1';
$extraPackageRows = Spot::rowsFromPost($extraPackagePost, ['EUR'=>'Europalette']);
$assert(abs(Packages::summaries($extraPackageRows)['p1']['amount'] - 2451.0) < 0.001, 'Extra toll must not enter the package amount.');
$assert(substr_count(Renderer::html(['spot_rows'=>$extraPackageRows]), '>zzgl. Mautkosten</td>') === 2, 'Extra toll must show inside packages.');
// Mehrere Relationen: eine Summenzeile; ohne sichtbaren Transportart-Preis am Ende der jeweiligen Relation.
$multiPost = $extraPost;
$multiPost['spot_ltl_relations'][1]['toll_extra'] = '1';
$multiRows = Spot::rowsFromPost($multiPost, ['EUR'=>'Europalette']);
$multiPlain = Renderer::plain(['spot_rows'=>$multiRows, 'spot_show_ltl_relation_total_price_pdf'=>true]);
$assert(substr_count($multiPlain, 'zzgl. Mautkosten: ') === 2 && str_contains($multiPlain, "Preis Stückgut / Teilladung: 1.150,00 EUR\nzzgl. Mautkosten: 75,50 EUR"), 'Extra tolls must be summed under the category price.');
$assert(substr_count(Renderer::html(['spot_rows'=>$multiRows]), '>zzgl. Mautkosten</td>') === 2, 'One summed HTML line per category.');
$hiddenData = ['spot_rows'=>$multiRows, 'spot_pdf_total_settings_v1'=>true, 'spot_show_ltl_total_price_pdf'=>false, 'spot_show_ftl_total_price_pdf'=>false, 'spot_show_ltl_relation_total_price_pdf'=>true];
$hiddenPlain = Renderer::plain($hiddenData);
$assert(str_contains($hiddenPlain, "Preis der Relation: 351,00 EUR\nzzgl. Mautkosten: 45,50 EUR") && str_contains($hiddenPlain, "Preis der Relation: 700,00 EUR\nzzgl. Mautkosten: 30,00 EUR"), 'Without category price the toll stays at the relation end.');
$assert(substr_count(Renderer::html($hiddenData), '>zzgl. Mautkosten</td>') === 3, 'Hidden category price: one line per relation.');

// Ohne extra Maut bleibt „Gesamtpreis“.
$plainIncluded = Renderer::plain(['spot_rows'=>$rows, 'spot_show_ltl_relation_total_price_pdf'=>true, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>true, 'spot_show_ftl_unit_prices_pdf'=>true]);
$assert(str_contains($plainIncluded, 'Mautkosten: 45,50 EUR') && !str_contains($plainIncluded, 'zzgl.'), 'Included toll line missing.');
$assert(str_contains($plainIncluded, 'Gesamtpreis Stückgut / Teilladung: ') && !str_contains($plainIncluded, 'Preis der Relation: 396') , 'Included toll must keep „Gesamtpreis“.');
$assert(strpos($plainIncluded, 'Mautkosten: 45,50') < strpos($plainIncluded, 'Gesamtpreis der Relation: 396,50'), 'Included toll stays above the relation total.');

echo "offer freight spot relation toll test passed\n";
