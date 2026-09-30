<?php
declare(strict_types=1);
function priceResponseFixture(string $type = 'ltl'): array
{
    return ['id'=>16, 'payload'=>['type'=>$type, 'requested_price_mode'=>'positions', 'relations'=>[
        ['sender_stops'=>[['name'=>'Testfirma', 'country'=>'AT', 'zip'=>'1010', 'city'=>'Wien', 'loading_schedule_hint'=>"Montag: 08:00–12:00 Uhr\nTor 2"]],
         'recipient_stops'=>[['country'=>'DE', 'zip'=>'80331', 'city'=>'München']], 'quantity'=>'2',
         'positions'=>[['quantity'=>'2','loading_unit_code'=>'EUR','price'=>'999'], ['quantity'=>'3','loading_unit_code'=>'EUR','price'=>'999']]],
        ...($type === 'ftl' ? [['quantity'=>'3','sender_country'=>'AT','sender_zip'=>'4020','recipient_country'=>'DE','recipient_zip'=>'10115']] : []),
    ]], 'dispatchers'=>[]];
}
