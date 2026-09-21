<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Views\OfferFreightSpotRenderer as Renderer;
use App\Services\OfferFreightSpotService as Spot;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$base = [
    'sender_stops'=>[['country'=>'AT', 'zip'=>'8401', 'city'=>'Kalsdorf', 'name'=>'Versender', 'street'=>'Werkstraße 1']],
    'recipient_stops'=>[['country'=>'DE', 'zip'=>'80331', 'city'=>'München', 'name'=>'Empfänger', 'street'=>'Zielstraße 2']],
    'quantity'=>'1', 'loading_unit_label'=>'Europalette', 'weight_kg'=>'250', 'price'=>'100',
];
$render = static fn(array $rows): string => Renderer::html(['spot_rows'=>$rows, 'spot_show_unit_prices_pdf'=>true]);
$countHeads = static fn(string $html): int => substr_count($html, 'Abgang / Abholung');
foreach (['ltl', 'piecegut', 'ftl'] as $type) {
    $first = $base + ['spot_type'=>$type, 'relation_uid'=>'original'];
    $copy = array_replace($first, ['relation_uid'=>'copy', 'quantity'=>'2', 'price'=>'175', 'description'=>'Andere Fracht <Test>', 'loading_unit_label'=>'Sonderfahrzeug', 'adr'=>'1']);
    $html = $render([$first, $copy]);
    $assert($countHeads($html) === 1, $type.': duplicate route header was printed.');
    $assert(!str_contains($html, 'Relation 02'), 'Hidden heads must not consume relation numbers.');
    foreach (['Europalette', 'Sonderfahrzeug', 'Andere Fracht &lt;Test&gt;', '100,00 EUR', '175,00 EUR', '450,00 EUR', 'Gefahrengut (ADR)'] as $text) {
        $assert(str_contains($html, $text), $type.': freight detail or total lost: '.$text);
    }
    foreach (['name', 'street', 'country', 'zip', 'city'] as $field) {
        foreach (['sender_stops', 'recipient_stops'] as $side) {
            $different = $copy;
            $different[$side][0][$field] = $field === 'country' ? 'CH' : 'Abweichend';
            $assert($countHeads($render([$first, $different])) === 2, 'Changed '.$side.' '.$field.' must have a header.');
        }
    }
    $different = $copy;
    $different['relation_uid'] = 'different';
    $different['recipient_stops'][] = ['country'=>'DE', 'zip'=>'10115', 'city'=>'Berlin'];
    $assert($countHeads($render([$first, $different])) === 2, 'Additional destination disappeared.');
    $reordered = $different;
    $reordered['relation_uid'] = 'reordered';
    $reordered['recipient_stops'] = array_reverse($different['recipient_stops']);
    $assert($countHeads($render([$different, $reordered])) === 2, 'Destination sequence was ignored.');
    $html = $render([$first, $copy, $different, array_replace($first, ['relation_uid'=>'return'])]);
    $assert($countHeads($html) === 3 && str_contains($html, 'Relation 03') && !str_contains($html, 'Relation 04'), 'Route changes or returning route lack consecutive headers.');
}
$assert($countHeads($render([$base + ['spot_type'=>'ltl'], $base + ['spot_type'=>'ftl']])) === 2, 'LTL/FTL must retain distinct transport headings.');
// Two independent stored relations keep their weight/price accounting and editor identity.
$relation = [
    'sender_stops'=>$base['sender_stops'], 'recipient_stops'=>$base['recipient_stops'],
    'weight_mode'=>'total', 'total_weight_kg'=>'1000', 'price_mode'=>'total', 'total_price'=>'400',
    'positions'=>[['quantity'=>'1', 'loading_unit_code'=>'EUR'], ['quantity'=>'2', 'loading_unit_code'=>'EUR']],
];
$rows = Spot::rowsFromPost(['spot_ltl_relations'=>[$relation, $relation]], ['EUR'=>'Europalette']);
$html = $render($rows);
$assert($countHeads($html) === 1 && count(Spot::ltlGroups($rows)) === 2, 'PDF presentation merged stored relations.');
$assert(str_contains($html, '2.000 kg') && str_contains($html, '800,00 EUR'), 'Repeated route lost relation totals.');
echo "offer freight SPOT PDF relation header test passed\n";
