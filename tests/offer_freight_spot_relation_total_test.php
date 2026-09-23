<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
foreach (['ltl', 'piecegut'] as $type) {
    $relation = ['spot_type'=>$type, 'sender_zip'=>'8401', 'recipient_zip'=>'80331', 'positions'=>[
        ['quantity'=>'2', 'loading_unit_code'=>'EUR', 'price'=>'100,50'],
        ['quantity'=>'3', 'loading_unit_code'=>'EUR', 'price'=>'50'],
    ]];
    $second = array_replace($relation, ['price_mode'=>'total', 'total_price'=>'700']);
    $rows = Spot::rowsFromPost(['spot_ltl_relations'=>[$relation, $second]], ['EUR'=>'Europalette']);
    foreach ([false, true] as $unit) foreach ([false, true] as $total) foreach ([false, true] as $perRelation) {
        $data = ['spot_rows'=>$rows, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ltl_unit_prices_pdf'=>$unit,
            'spot_pdf_total_settings_v1'=>true, 'spot_show_ltl_total_price_pdf'=>$total,
            'spot_show_ltl_relation_total_price_pdf'=>$perRelation];
        $html = Renderer::html($data);
        $plain = Renderer::plain($data);
        $assert(substr_count($html, 'Gesamtpreis der Relation') === ($perRelation ? 2 : 0), 'Relation visibility depends on other options.');
        $assert(substr_count($plain, 'Gesamtpreis der Relation') === ($perRelation ? 2 : 0), 'Plain relation visibility differs.');
        $assert(str_contains($html, '>Einzelpreis</th>') === $unit, 'Unit-price setting changed.');
        $assert(str_contains($html, '1.051,00 EUR') === $total, 'Category total setting changed.');
        if ($perRelation) {
            foreach (['351,00 EUR', '700,00 EUR'] as $amount) {
                $assert(str_contains($html, $amount) && str_contains($plain, 'Gesamtpreis der Relation: '.$amount), 'Wrong relation total: '.$amount);
            }
        }
    }
    $assert(!str_contains(Renderer::html(['spot_rows'=>$rows]), 'Gesamtpreis der Relation'), 'Existing offers must opt in.');
}
$assert(Spot::relationTotalPrice([['quantity'=>'2','price'=>'']]) === null, 'Missing price shown as zero.');
$assert(Spot::relationTotalPrice([['quantity'=>'2','price'=>'0']]) === 0.0, 'Explicit zero disappeared.');
foreach ([false, true] as $enabled) {
    $loaded = \App\Services\OfferBlockDataService::instanceData(['data_json'=>json_encode(['spot_show_ltl_relation_total_price_pdf'=>$enabled])]);
    $assert($loaded['spot_show_ltl_relation_total_price_pdf'] === $enabled, 'Saved option lost during loading.');
}
echo "offer freight spot relation total test passed\n";
