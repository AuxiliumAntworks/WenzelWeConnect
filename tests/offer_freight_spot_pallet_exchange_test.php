<?php
declare(strict_types=1);

require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};

foreach (['piecegut', 'ltl', 'ftl'] as $type) {
    foreach ([null, '0', '1'] as $flag) {
        $relation = [
            'spot_type'=>$type, 'sender_zip'=>'8401', 'recipient_zip'=>'80331',
            'quantity'=>'1', 'price'=>'100',
            'positions'=>[['quantity'=>'1', 'loading_unit_code'=>'EUR', 'price'=>'100']],
        ];
        if ($flag !== null) { $relation['pallet_exchange'] = $flag; }
        $key = $type === 'ftl' ? 'spot_ftl_relations' : 'spot_ltl_relations';
        $rows = Spot::rowsFromPost([$key=>[$relation]], ['EUR'=>'Europalette']);
        $assert(count($rows) === 1, $type.': expected one saved position.');
        $rows = Spot::normalizeRows(json_decode(json_encode($rows), true));
        $expected = $flag === '1' ? 'Lademitteltausch' : 'kein Palettentausch';
        $unexpected = $flag === '1' ? 'kein Palettentausch' : 'Lademitteltausch';
        // Stored descriptions can still contain the previous checkbox state.
        $rows[0]['description'] .= "\n".$unexpected;
        $data = ['spot_rows'=>$rows];
        foreach (['html'=>Renderer::html($data), 'plain'=>Renderer::plain($data)] as $format=>$output) {
            $assert(substr_count($output, $expected) === 1, $type.'/'.$format.': feature missing or duplicated.');
            $assert(!str_contains($output, $unexpected), $type.'/'.$format.': contradictory feature.');
        }
        $assert(str_contains(Renderer::html($data), 'Leistungsmerkmale'), $type.': feature column missing.');
    }
}
$assert(Spot::relationOptionLines(['spot_type'=>'other']) === [], 'Other services must not gain transport features.');
echo "offer freight spot pallet exchange test passed\n";
