<?php
declare(strict_types=1);
require __DIR__.'/support/offer_status_bootstrap.php';
function statusRequest(array $request): array {
    $process=proc_open([PHP_BINARY,__DIR__.'/support/offer_status_request.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Could not start request');
    fwrite($pipes[0],json_encode($request));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    trashSame(0,proc_close($process),'Request process '.$err);return json_decode($out,true,512,JSON_THROW_ON_ERROR);
}
$settings=['path'=>'/system/settings/offer-statuses/','post'=>['_csrf'=>'request-token','status_color'=>['#123456'],'status_key'=>['draft'],'label'=>['Entwurf & Prüfung'],'is_active'=>[0=>1],'rejection_reason_id'=>[1],'rejection_reason_label'=>['Preis & Größe'],'rejection_reason_active'=>[0=>1]]];
$r=statusRequest($settings);trashSame('/system/settings/offer-statuses?saved=1',$r['redirect'],'Settings redirect');
trashSame('#123456',$r['colors']['draft']??null,'HTTP saves status color');
$catalog=array_column($r['statuses'],'label','status_key');trashSame('Entwurf & Prüfung',$catalog['draft'],'HTTP saves status label');
trashSame('Preis & Größe',$r['reasons'][0]['label'],'HTTP saves reason catalog');
$get=$settings;$get['method']='GET';$r=statusRequest($get);trashSame(true,str_contains($r['body'],'Ablehnungsgründe')&&str_contains($r['body'],'Zu spät abgegeben'),'Real settings view');
trashSame(true,str_contains($r['body'],'name="status_color[]"'),'Settings color picker');
trashSame(['offers.templates'],$r['permissions'],'Settings permission');
foreach(['logged_in'=>401,'allowed'=>403]as$flag=>$status){$bad=$settings;$bad[$flag]=false;$r=statusRequest($bad);trashSame($status,$r['status'],'Settings access');trashSame([],$r['queries'],'Rejected before DB');}
$bad=$settings;$bad['post']['_csrf']='wrong';$r=statusRequest($bad);trashSame(419,$r['status'],'Settings real CSRF');trashSame([],$r['queries'],'CSRF rejected before DB');
$bad=$settings;$bad['failure']='UPDATE offer_rejection_reasons';$r=statusRequest($bad);trashSame('Test database failure',$r['error'],'Catalog write error propagates');trashSame(false,isset($r['redirect']),'No success redirect after error');

$reject=['path'=>'/system/offers/status-update','post'=>['_csrf'=>'request-token','offer_id'=>11,'status'=>'abgelehnt','rejection_reason_id'=>1,'rejection_note'=>' Größe & Süd ']];
$r=statusRequest($reject);trashSame('/system/offers/show?id=11&status_saved=1',$r['redirect'],'Rejection success');
trashSame(['rejected',1,'Zu teuer','Größe & Süd',7],[$r['offer']['status'],$r['offer']['rejection_reason_id'],$r['offer']['rejection_reason_label'],$r['offer']['rejection_note'],$r['offer']['rejected_by']],'Rejection snapshot and actor');
trashSame('offer.status.changed',$r['audit'][0]['event'],'Existing status audit');
foreach([['inactive_reason'=>true],['post'=>array_replace($reject['post'],['rejection_reason_id'=>999])]]as$change){$r=statusRequest(array_replace($reject,$change));trashSame('/system/offers/show?id=11&status_error=rejection_reason#offer-rejection-modal',$r['redirect'],'Inactive or missing reason rejected');trashSame('draft',$r['offer']['status'],'Rejected choice writes no status');trashSame([],$r['audit'],'Rejected choice emits no success audit');}
$open=$reject;$open['offer']=['status'=>'accepted'];$open['post']['status']='Entwurf';$r=statusRequest($open);
trashSame(['draft','not_requested'],[$r['offer']['status'],$r['offer']['approval_status']],'Status reset clears existing approval');
trashSame([['offer_id'=>12,'status'=>'approved']],$r['approvals'],'Reset only clears affected offer approvals');
foreach(['logged_in'=>401,'allowed'=>403]as$flag=>$status){$bad=$reject;$bad[$flag]=false;$r=statusRequest($bad);trashSame($status,$r['status'],'Status access');trashSame([],$r['queries'],'Status denied before DB');}
$bad=$reject;$bad['post']['_csrf']='wrong';trashSame(419,statusRequest($bad)['status'],'Status CSRF');

$edit=['path'=>'/system/offers/edit','method'=>'GET','get'=>['id'=>11],'offer'=>['status'=>'draft','sent_at'=>'2026-09-01 12:00:00']];
$r=statusRequest($edit);trashSame(true,str_contains($r['body'],'Trotzdem bearbeiten'),'Delivered draft shows warning');trashSame(false,isset($r['form_boundary_reached']),'Blocked before form workflow');
$confirm=$edit;$confirm['get']['confirm_sent_edit']='1';$r=statusRequest($confirm);
trashSame('/system/offers/edit?id=11',$r['redirect'],'Unlock cleans request URL');trashSame(7,$r['offer']['sent_edit_unlocked_by'],'HTTP passes actor');trashSame('offer.sent_edit_unlocked',$r['audit'][0]['event'],'Unlock audited');
$accepted=$confirm;$accepted['offer']['status']='accepted';$r=statusRequest($accepted);
trashSame(true,str_contains($r['body'],'Bearbeitung gesperrt'),'Accepted offer remains locked');trashSame(false,str_contains($r['body'],'Trotzdem bearbeiten'),'No override for accepted status');trashSame([],$r['audit'],'No status-lock bypass via confirmation flag');
$post=$confirm;$post['method']='POST';$post['post']=['_csrf'=>'request-token','confirm_sent_edit'=>'1'];$r=statusRequest($post);
trashSame('/system/offers/show?id=11&edit_locked=1',$r['redirect'],'POST does not silently unlock delivered offer');trashSame([],$r['audit'],'Blocked POST emits no unlock audit');
$again=$edit;$again['offer']['sent_edit_unlocked_at']='2026-09-02 12:00:00';$again['offer']['delivered_at']='2026-09-03 12:00:00';$r=statusRequest($again);trashSame(false,isset($r['form_boundary_reached']),'Later delivery blocks route again');
$open=$edit;$open['offer']['sent_edit_unlocked_at']='2026-09-02 12:00:00';$r=statusRequest($open);trashSame(true,$r['form_boundary_reached']??false,'Previously unlocked draft reaches existing form workflow');
foreach(['logged_in'=>401,'allowed'=>403]as$flag=>$status){$bad=$confirm;$bad[$flag]=false;$r=statusRequest($bad);trashSame($status,$r['status'],'Unlock access');trashSame([],$r['queries'],'Unlock denied before DB');}
echo "offer status workflows test passed\n";
