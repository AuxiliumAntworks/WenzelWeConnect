<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';
function foundationRequest(array $input):array{
 $proc=proc_open([PHP_BINARY,__DIR__.'/support/offer_foundation_request.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 fwrite($pipes[0],json_encode($input));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);trashSame(0,proc_close($proc),'HTTP fixture '.$err);return json_decode($out,true,512,JSON_THROW_ON_ERROR);
}
$version=['path'=>'/system/offers/create-version/','get'=>['source_id'=>11]];
$r=foundationRequest($version);trashSame('/system/offers/edit?id=12&saved=1',$r['redirect']??null,'Version HTTP redirect');trashSame('AN26-00001-V2',$r['offers'][1]['offer_number'],'Version persisted');trashSame(7,$r['offers'][1]['created_by'],'Actor passed from HTTP');
$duplicate=['path'=>'/system/offers/duplicate','method'=>'POST','post'=>['_csrf'=>'request-token','source_id'=>11]];
$r=foundationRequest($duplicate);trashSame('offer.duplicated',$r['audit'][0]['event'],'Duplicate HTTP operation');trashSame('Größe & Süd · Kopie',$r['offers'][1]['title'],'Duplicate title');
$r=foundationRequest(array_replace($version,['failure'=>'INSERT INTO offer_block_instances']));trashSame(1,count($r['offers']),'Clone failure rolled back');trashSame(true,str_contains($r['body'],'Angebot konnte nicht kopiert werden'),'Clone failure view');trashSame(false,isset($r['redirect']),'Failure no success redirect');
$r=foundationRequest(['path'=>'/system/offers/create-version','get'=>['source_id'=>0]]);trashSame(400,$r['status'],'Missing clone source');
$coop=['path'=>'/system/offers/cooperation-create','method'=>'POST','post'=>['_csrf'=>'request-token','offer_id'=>11,'intro_text'=>'Größe & Süd','customer_contact_id'=>21,'wenzel_signatory_manual'=>'Ümit']];
$r=foundationRequest($coop);trashSame(1,count($r['agreements']),'Cooperation HTTP persistence');trashSame('Dr. Jörg Müller',$r['agreements'][0]['customer_signatory_name'],'Prepared contact selection');trashSame(true,str_starts_with($r['redirect']??'','/system/offers/cooperation-pdf?number=KV'),'Redirect to agreement PDF');
$r=foundationRequest(array_replace($coop,['post'=>array_replace($coop['post'],['intro_text'=>''])]));trashSame([],$r['agreements'],'Invalid cooperation does not write');trashSame(true,str_contains($r['body'],'Bitte eine Einleitung'),'Validation errors in real form view');
$r=foundationRequest(array_replace($coop,['existing'=>true]));trashSame(1,count($r['agreements']),'Already-existing HTTP view');trashSame(true,str_contains($r['body'],'KV26-12345'),'Existing number displayed');
$r=foundationRequest(array_replace($coop,['status'=>'draft']));trashSame(true,str_contains($r['body'],'Dieses Angebot ist noch nicht angenommen'),'Acceptance gate');trashSame([],$r['agreements'],'Unaccepted offer cannot create agreement');
$delete=['path'=>'/system/offers/cooperation-delete','existing'=>true,'method'=>'POST','post'=>['_csrf'=>'request-token','agreement_number'=>'KV26-12345','return_to'=>'offer']];
$r=foundationRequest($delete);trashSame([],$r['agreements'],'Agreement delete');trashSame('/system/offers/show?id=11&cooperation_deleted=1&cooperation_number=KV26-12345',$r['redirect']??null,'Delete return destination');
$settings=['path'=>'/system/settings/offer-numbering','method'=>'POST','post'=>['_csrf'=>'request-token','offer_number_next'=>' 42 ','cooperation_number_next'=>'7','offer_number_format'=>'{prefix}{yy}-{number:5}']];
$r=foundationRequest($settings);trashSame('42',$r['settings']['offer_number_next'],'Number settings HTTP save');trashSame('/system/settings/offer-numbering?saved=1',$r['redirect']??null,'Settings redirect');
$r=foundationRequest(['path'=>'/system/offers/pdf-archive-download','get'=>['id'=>999]]);trashSame(true,str_contains($r['body'],'PDF-Archivstand nicht gefunden.'),'Archive download error view');
foreach([$version,$duplicate,$coop,$delete,$settings]as$flow){foreach(['logged_in'=>401,'allowed'=>403]as$flag=>$status){$r=foundationRequest(array_replace($flow,[$flag=>false]));trashSame($status,$r['status'],'Route access rule');trashSame([],$r['queries'],'Unauthorized request has no DB work');}if(($flow['method']??'GET')==='POST'){$bad=$flow;$bad['post']['_csrf']='wrong';$r=foundationRequest($bad);trashSame(419,$r['status'],'Real CSRF validation');trashSame([],$r['queries'],'Invalid CSRF has no DB work');}}
echo "offer foundation workflows test passed\n";
