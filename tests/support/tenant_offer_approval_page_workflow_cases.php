<?php
// Guarded synthetic fixture. Use the page's real signed contexts in the real workflow.
if(!App\Core\DatabaseSchema::hasColumn($pdo,'users','username'))$pdo->exec('ALTER TABLE users ADD username VARCHAR(100)');
foreach(['department_id','area_id','role_id'] as $column){if(!App\Core\DatabaseSchema::hasColumn($pdo,'wenzel_contacts',$column))$pdo->exec('ALTER TABLE wenzel_contacts ADD '.$column.' INT NULL');}
foreach(['departments','areas','roles'] as $type)$pdo->exec('CREATE TABLE IF NOT EXISTS wenzel_contact_'.$type.'(id INT PRIMARY KEY,name VARCHAR(100),sort_order INT)');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.approval.view',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$pdo->exec('UPDATE users SET wenzel_contact_id=11 WHERE id=1');
$pageAdapter=new App\Tenancy\TenantOfferApprovalPageData($pdo);
$loadPage=static fn()=>$pageAdapter->data(1,$w,1,'page-workspace','page-secret');
$submitPage=static function(array $page,string $action,array $input=[])use($flow,$w):string {
    $fields=$page['approvalForms']['approval.'.$action];
    $context=App\Tenancy\PermissionFormContext::verify($fields['context'],$fields['signature'],'page-secret',1);
    repairAssert($context['workspace']==='page-workspace' && $context['tenant']===$w && $context['subject']===1 && $context['action']==='approval.'.$action,'Page submit lost context');
    return $flow->execute(1,$w,1,$action,$context['expected'],$context['request'],$input);
};
$editorNote=json_encode(['blocks'=>[['type'=>'header','data'=>['text'=>'Prüfung']],['type'=>'paragraph','data'=>['text'=>'Zeile eins<br>Zeile zwei']]]],JSON_THROW_ON_ERROR);
$plainNote="Prüfung\n\nZeile eins\nZeile zwei";
$pdo->exec("UPDATE user_preferences SET preference_value='1' WHERE user_id=1 AND preference_key='notifications.offer_approval_requested'");
$page=$loadPage();$beforeMessages=count($notificationTransport->messages);
repairAssert($submitPage($page,'request',['approver_contact_ids'=>[11],'approval_mode'=>'all','approval_note'=>$editorNote])==='requested','Page request failed');
$reloaded=$loadPage();
repairAssert($reloaded['offer']['approval_note']===$plainNote && $reloaded['selectedApproverIds']===[11] && $reloaded['canApprove'] && $reloaded['canReject'],'Request/reload/editor/controls mismatch');
repairAssert(count($notificationTransport->messages)===$beforeMessages+1 && str_contains($notificationTransport->messages[$beforeMessages]->body,$plainNote) && !str_contains($notificationTransport->messages[$beforeMessages]->body,'"blocks"'),'Request mail/editor mismatch: '.$flow->notificationStatus().' before='.$beforeMessages.' after='.count($notificationTransport->messages));
try{$submitPage($page,'request',['approver_contact_ids'=>[11]]);throw new RuntimeException('Repeated page form accepted');}catch(App\Tenancy\PermissionConflict){}
repairAssert($submitPage($reloaded,'approve',['approval_note'=>$editorNote])==='approved','Page decision failed');
$finished=$loadPage();
repairAssert($finished['offer']['approval_note']===$plainNote && $finished['approvalCounts']['approved']===1 && !$finished['canApprove'] && !$finished['canReject'] && $finished['canRequestApproval'],'Final reload/re-request state mismatch');
repairAssert($finished['approvalRows'][0]['comment']===$plainNote && $finished['logs'][0]['note']===$plainNote,'Decision history lost editor plain text');
parse_str(parse_url(App\Tenancy\TenantOfferApprovalResult::redirect(1,$w,'approved',$flow->notificationStatus()),PHP_URL_QUERY),$redirectQuery);
repairAssert(isset($redirectQuery['approval_approved'],$redirectQuery['pdf_archived']) && (int)$redirectQuery['tenant']===$w,'Final return notice/tenant missing');
echo "PASS: real page context -> request/editor/plain mail -> reload -> decision -> history/re-request and replay rejection.\n";
