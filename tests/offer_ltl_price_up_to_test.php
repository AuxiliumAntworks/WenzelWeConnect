<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$relation = ['spot_type'=>'ltl','sender_zip'=>'8401','recipient_zip'=>'1010','positions'=>[
    ['quantity'=>'7','loading_unit_code'=>'LDM','price'=>'500','price_up_to_quantity'=>'1'],
]];
$labels = ['LDM'=>'Lademeter','EUR'=>'Europalette'];
$rows = Spot::rowsFromPost(['spot_ltl_relations'=>[$relation]], $labels);
$assert(Spot::totalPrice($rows[0]) === 500.0, 'Pauschalpreis darf nicht mit sieben multipliziert werden.');
$loaded = \App\Services\OfferBlockDataService::instanceData(['data_json'=>json_encode(['spot_rows'=>$rows])]);
$assert($loaded['spot_rows'][0]['price_up_to_quantity'] === '1', 'Option geht beim Laden verloren.');
$again = Spot::rowsFromPost(['spot_ltl_relations'=>Spot::ltlGroups($loaded['spot_rows'])], $labels);
$assert($again === $rows, 'Erneutes Speichern verändert die Position.');
$prepared = (new \App\Tenancy\TenantOfferPdfFreightSpot())->prepare([], ['spot_rows'=>$rows]);
$assert($prepared['spot_rows'] === $rows, 'Mandanten-PDF verliert Pauschalpreis.');

$data = ['spot_rows'=>$rows,'spot_show_ltl_unit_prices_pdf'=>true,'spot_show_ltl_relation_total_price_pdf'=>true];
foreach ([true,false] as $unit) {
    $html = Renderer::html(array_replace($data, ['spot_show_ltl_unit_prices_pdf'=>$unit]));
    $assert(str_contains($html, 'Bis 7 Lademeter'), 'Andruck fehlt.');
    $assert(!str_contains($html, '3.500,00'), 'Falscher Gesamtpreis im PDF.');
    $assert(str_contains($html, '500,00 EUR'), 'Pauschalpreis fehlt.');
    $assert(str_contains($html, '>pauschal</span>') === $unit, 'Preisausgabe-Option ignoriert.');
}
$assert(str_contains(Renderer::plain($data), 'Bis 7 Lademeter'), 'Textausgabe verliert Mengengrenze.');
$assert(str_contains(Renderer::plain($data), 'Gesamtpreis Stückgut / LTL: 500,00 EUR'), 'Textsumme ist falsch.');

unset($relation['positions'][0]['price_up_to_quantity']);
$normal = Spot::rowsFromPost(['spot_ltl_relations'=>[$relation]], $labels);
$assert($normal[0]['price_up_to_quantity'] === '0' && Spot::totalPrice($normal[0]) === 3500.0, 'Abwählen muss Einzelpreis wiederherstellen.');
$assert(!str_contains(Renderer::html(['spot_rows'=>$normal]), 'Bis 7'), 'Bestand erhält ungewollt Bis.');
foreach (['ftl','other'] as $type) {
    $row = array_replace($rows[0], ['spot_type'=>$type]);
    $assert(Spot::totalPrice($row) === 3500.0 && Spot::normalizeRows([$row])[0]['price_up_to_quantity'] === '0', 'Option darf FTL/Sonstige nicht verändern.');
}
foreach (['0','false','off',''] as $flag) {
    $assert(Spot::totalPrice(array_replace($rows[0], ['price_up_to_quantity'=>$flag])) === 3500.0, 'Falsche Checkbox-Normalisierung.');
}
$assert(Spot::totalPrice(array_replace($rows[0], ['quantity'=>'0,5','price'=>'123,45'])) === 123.45, 'Dezimalmenge verändert Pauschalpreis.');
$assert(Spot::relationTotalPrice([array_replace($rows[0], ['price'=>''])]) === null, 'Fehlender Preis wird null.');
$assert(Spot::totalPrice(array_replace($rows[0], ['price'=>'0'])) === 0.0, 'Nullpreis geht verloren.');

// A relation total is still weighted by actual quantities; lump-sum rows store their full share.
$relation['positions'] = [$rows[0], ['quantity'=>'3','loading_unit_code'=>'EUR','price'=>'50']];
$relation['price_mode']='total'; $relation['total_price']='1000';
$relation['weight_mode']='total'; $relation['total_weight_kg']='2000';
$mixed = Spot::rowsFromPost(['spot_ltl_relations'=>[$relation]], $labels);
$assert($mixed[0]['price'] === '700' && $mixed[1]['price'] === '100', 'Gesamtpreis falsch aufgeteilt.');
$assert(Spot::relationTotalPrice($mixed) === 1000.0, 'Gemischte Preismodi verfälschen Summe.');
$assert($mixed[0]['weight_kg'] === '1400' && $mixed[1]['weight_kg'] === '600', 'Gewichtsverteilung wurde verändert.');
$assert(str_contains(Renderer::html(['spot_rows'=>$mixed,'spot_show_ltl_unit_prices_pdf'=>true]), 'je Lademittel'), 'Gemischte Preisbasis bleibt unklar.');
$assert(Spot::rowsFromPost(['spot_ltl_relations'=>Spot::ltlGroups($mixed)], $labels) === $mixed, 'Gesamtpreis-Roundtrip verändert Werte.');
$escaped = Renderer::html(['spot_rows'=>[array_replace($rows[0], ['loading_unit_label'=>'Lademeter <Test>'])]]);
$assert(str_contains($escaped, 'Bis 7 Lademeter &lt;Test&gt;'), 'Lademittel wird nicht escaped.');

$requestedRows = [array_replace($rows[0], ['weight_kg'=>'5000','price'=>'1644'])];
$requestedData = ['spot_rows'=>$requestedRows, 'spot_show_ltl_unit_prices_pdf'=>true];
foreach (['positions','total'] as $weightMode) {
    $requestedData['spot_rows'][0]['relation_weight_mode']=$weightMode;
    $requestedData['spot_rows'][0]['relation_total_weight_kg']=$weightMode === 'total' ? '5000' : '';
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.Renderer::html($requestedData), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $cells = $xpath->query('(//table)[last()]/tr/td');
    $assert($cells->length === 3, 'PDF-Abschluss muss drei Spalten besitzen.');
    $values = [];
    $styles = [];
    foreach ($cells as $cell) {
        $strong = $cell->getElementsByTagName('strong')->item(0);
        $values[] = trim($strong->textContent);
        $styles[] = $strong->getAttribute('style');
    }
    $assert($values === ['Bis 7 Lademeter','Bis 5.000 kg','1.644,00 EUR'], 'Gewünschte Abschlusszeile fehlt.');
    $assert(count(array_unique($styles)) === 1, 'Menge, Gewicht und Preis müssen gleich formatiert sein.');
}

// Weight limits apply to the flagged position, not to ordinary rows or missing weights.
$positionWeight = array_replace($requestedRows[0], ['relation_weight_mode'=>'positions']);
$weightHtml = Renderer::html(['spot_rows'=>[$positionWeight]]);
$assert(str_contains($weightHtml, 'Gewicht: bis 5000 kg'), 'Positionsgewicht muss als Obergrenze erscheinen.');
$assert(str_contains(Renderer::plain(['spot_rows'=>[$positionWeight]]), 'Gewicht bis 5000 kg'), 'Textauszug verliert Gewichtsgrenze.');
$ordinaryWeight = array_replace($positionWeight, ['price_up_to_quantity'=>'0']);
$ordinaryHtml = Renderer::html(['spot_rows'=>[$ordinaryWeight]]);
$assert(str_contains($ordinaryHtml, 'Gewicht: 5000 kg') && !str_contains($ordinaryHtml, 'bis 5000 kg'), 'Normales Positionsgewicht verändert.');
$assert(!str_contains(Renderer::plain(['spot_rows'=>[$ordinaryWeight]]), 'Gewicht bis'), 'Normales Textgewicht verändert.');
$ordinaryTotal = array_replace($ordinaryWeight, ['relation_weight_mode'=>'total','relation_total_weight_kg'=>'5000']);
$assert(!str_contains(Renderer::html(['spot_rows'=>[$ordinaryTotal]]), 'Bis 5.000 kg'), 'Normales Gesamtgewicht verändert.');
$assert(!str_contains(Renderer::html(['spot_rows'=>[array_replace($positionWeight, ['weight_kg'=>''])]]), 'Bis 0 kg'), 'Fehlendes Gewicht darf nicht als Grenze null erscheinen.');
$assert(str_contains(Renderer::html(['spot_rows'=>[array_replace($positionWeight, ['weight_kg'=>'0'])]]), 'Bis 0 kg'), 'Explizites Nullgewicht geht verloren.');

if (($argv[1] ?? '') === 'pdf') {
    $pdf = new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-ltl-up-to-mpdf']);
    $pdf->WriteHTML(Renderer::html($requestedData));
    $pdf->WriteHTML('<h3>Gemischte Positionen</h3>'.Renderer::html(['spot_rows'=>$mixed,'spot_show_ltl_unit_prices_pdf'=>true]));
    $pdf->Output(sys_get_temp_dir().'/weconnect-ltl-up-to.pdf', 'F');
}
echo "LTL price up to quantity tests passed\n";
