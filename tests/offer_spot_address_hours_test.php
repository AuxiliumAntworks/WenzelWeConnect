<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightSpotService as Spot;
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE snapshots (data TEXT NOT NULL)');
$hours = "Montag: 06:00–13:00 Uhr\nDienstag: 07:00–15:00 Uhr\nTor <3> & Anmeldung";
foreach (['ltl', 'piecegut', 'ftl'] as $type) {
    $key = 'spot_'.($type === 'ftl' ? 'ftl' : 'ltl').'_relations';
    $relation = ['spot_type'=>$type, 'quantity'=>'1', 'price'=>'150',
        'sender_stops'=>[['name'=>'Lager mit langer Bezeichnung', 'country'=>'AT', 'zip'=>'1010', 'loading_schedule_hint'=>$hours], ['name'=>'Zweites Lager', 'loading_schedule_hint'=>'']],
        'recipient_stops'=>[['name'=>'Ziel', 'country'=>'DE', 'zip'=>'80331', 'loading_schedule_hint'=>'Freitag: nach Vereinbarung']],
        'positions'=>[['quantity'=>'1','loading_unit_code'=>'EUR','price'=>'150']]];
    $rows = Spot::rowsFromPost([$key=>[$relation]], ['EUR'=>'Europalette']);
    $pdo->exec('DELETE FROM snapshots');
    $pdo->prepare('INSERT INTO snapshots VALUES (?)')->execute([json_encode($rows, JSON_THROW_ON_ERROR)]);
    $loaded = Spot::normalizeRows(json_decode($pdo->query('SELECT data FROM snapshots')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR));
    $groups = $type === 'ftl' ? Spot::ftlGroups($loaded) : Spot::ltlGroups($loaded);
    foreach (['sender_stops', 'recipient_stops'] as $side) {
        foreach ($relation[$side] as $i=>$stop) {
            if ($groups[0][$side][$i]['loading_schedule_hint'] !== $stop['loading_schedule_hint']) {
                throw new RuntimeException($type.' hours lost for '.$side.' '.$i);
            }
        }
    }
}
echo "offer spot address hours persistence passed (LTL/Stückgut/FTL, multiple stops, empty and multiline)\n";
