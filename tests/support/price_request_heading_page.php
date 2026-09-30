<?php
declare(strict_types=1);
ob_start(); require __DIR__.'/price_request_conversation_list_page.php'; ob_end_clean();
$payload=['type'=>'ftl','relations'=>[['sender_stops'=>[['name'=>'Muster Industriebetriebe Transporttechnik GmbH','street'=>'Industriestraße 1','country'=>'AT','zip'=>'8740','city'=>'Zeltweg']], 'recipient_stops'=>[['country'=>'AT','zip'=>'8605','city'=>'Kapfenberg']]]]];
$requests[1]['request_type']='ftl';
$requests[1]['data_json']=json_encode($payload);
$requests[1]['title']=App\Services\SpotPriceRequestService::titleFromPayload($payload);
ob_start();
echo (new App\Views\ViewRenderer())->render('offers/price-requests',compact('requests','status','type','search','statusOptions','conversationStatuses','conversationStatusLoadError'));
$html=ob_get_clean();
$tenant=0; $workspace='legacy'; $version='test';
ob_start(); require __DIR__.'/../../app/Views/workspace/shell.php'; $shell=ob_get_clean();
echo str_replace('</body>', '<script src="/vendor/uikit/uikit-icons.min.js"></script></body>', str_replace('</main>', $shell.'</main>', $html));
