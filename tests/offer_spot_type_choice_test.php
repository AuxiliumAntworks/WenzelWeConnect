<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Services\OfferFreightSpotService as Spot;
function choiceAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach ([null, '', 'ftl', 'other', 'unknown', [], ['ltl']] as $type) {
    $post=['spot_ltl_relations'=>[['spot_type'=>$type,'positions'=>[['quantity'=>'2','price'=>'150']]]]];
    choiceAssert(Spot::relationTypeSelectionError($post) !== null, 'Missing/invalid choice accepted');
}
choiceAssert(Spot::relationTypeSelectionError(['spot_ltl_relations'=>[[]]]) !== null, 'Omitted type accepted');
choiceAssert(Spot::relationTypeSelectionError(['spot_ltl_relations'=>'invalid']) !== null, 'Malformed relations accepted');
foreach (['ltl','piecegut'] as $type) {
    $post=['spot_ltl_relations'=>[['spot_type'=>$type,'sender_zip'=>'8401','recipient_zip'=>'1010','positions'=>[['quantity'=>'2','price'=>'150']]]]];
    choiceAssert(Spot::relationTypeSelectionError($post) === null, 'Explicit choice rejected');
    $rows=Spot::rowsFromPost($post, []);
    $loaded=App\Services\OfferBlockDataService::instanceData(['data_json'=>json_encode(['spot_rows'=>$rows])]);
    $again=['spot_ltl_relations'=>Spot::ltlGroups($loaded['spot_rows'])];
    choiceAssert(Spot::relationTypeSelectionError($again) === null, 'Saved choice rejected');
    choiceAssert(Spot::rowsFromPost($again, []) === $rows, 'Save/load alters data');
}
foreach ([[],['spot_ltl_relations_marker'=>'1'],['spot_ltl_relations'=>[]],['spot_ftl_relations'=>[]]] as $post) {
    choiceAssert(Spot::relationTypeSelectionError($post) === null, 'Empty/unrelated form rejected');
}
foreach ([['load_current_block_template'=>'1'],['w_save_action'=>'load_current_block_template'],['spot_takeover_action'=>'1'],['save_action'=>'apply_spot_request'],['w_save_action'=>'apply_spot_request']] as $action) {
    choiceAssert(Spot::relationTypeSelectionError($action+['spot_ltl_relations'=>[['spot_type'=>'']]]) === null, 'Independent takeover blocked');
}
foreach (['save','save_previous','save_next','finish_save_next','save_overview'] as $action) {
    choiceAssert(Spot::relationTypeSelectionError(['save_action'=>$action,'spot_ltl_relations'=>[['spot_type'=>'']]]) !== null, 'Save action bypass');
}
echo "Spot type explicit selection and save/load: passed\n";
