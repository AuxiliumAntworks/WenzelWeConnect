<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';

use App\Services\OfferBlockEditStatusService as Status;
use App\Views\OfferBlockRenderer as Renderer;

orderingAssertSame(['open'=>'offen','complete'=>'fertig','skipped'=>'übersprungen'],Status::options(),'Status keys/order/labels changed.');
foreach ([[null,'open','offen','locked'],[' COMPLETE ','complete','fertig','active'],['Skipped','skipped','übersprungen','disabled'],['<invalid>','open','offen','locked']] as [$input,$value,$label,$class]) {
    orderingAssertSame($value,Status::normalize($input),'Status normalization changed.');
    orderingAssertSame($label,Status::label($input),'Status label changed.');
    orderingAssertSame('<span class="uk-label w-badge-'.$class.'">'.$label.'</span>',Renderer::editStatusBadge($input),'Status badge HTML changed.');
}
foreach ([['custom.text','open'],['terms.conditions','complete'],['logistics.services','complete'],['wenzel.contact_group','complete'],['wenzel.contact_placeholder','complete'],['wenzel.contact_persons_placeholder','open']] as [$code,$expected]) {
    orderingAssertSame($expected,Status::defaultForBlock(instanceTestTemplate(['code'=>$code,'name'=>$code])),'System block default status changed.');
}
orderingAssertSame('skipped',Status::defaultForBlock(instanceTestTemplate(['code'=>'terms.conditions'],['default_edit_status'=>'skipped'])),'Explicit status lost precedence over system defaults.');
orderingAssertSame('open',Status::defaultForBlock(instanceTestTemplate(['code'=>'wenzel.contact_persons_placeholder'],['default_edit_status'=>'complete'])),'Contact persons must still require editing despite a complete default.');
orderingAssertSame('complete',Status::defaultForBlock(instanceTestTemplate([],['edit_status_default'=>'complete'])),'Historical default key was ignored.');
orderingAssertSame('skipped',Status::defaultForBlock(instanceTestTemplate([],['edit_status'=>'skipped'])),'Historical edit_status key was ignored.');
orderingAssertSame('open',Status::defaultForBlock(instanceTestTemplate(['code'=>'terms.conditions'],['default_edit_status'=>'invalid'])),'An invalid explicit status incorrectly fell through to system defaults.');

$pdo = instanceTestPdo();
$insert = $pdo->prepare('INSERT INTO offer_block_instances (offer_id,block_id,is_enabled,edit_status,updated_by,data_json) VALUES (?,?,?,?,?,?)');
foreach ([[10,5,1],[11,5,1],[10,5,0],[10,6,1],[10,5,null]] as [$offer,$block,$enabled]) {
    $insert->execute([$offer,$block,$enabled,'open',9,'{"keep":"Grüße"}']);
}
$before = instanceTestRows($pdo); $ambient = instanceTestRows($contactPdo);
$GLOBALS['pdfGenerationActor'] = 999;
orderingAssertSame(2,Status::applyDefaultToInstances($pdo,5,' COMPLETE ',42),'Status propagation did not target all enabled instances of the chosen template.');
$rows = instanceTestRows($pdo);
foreach ([0,1] as $i) {
    orderingAssertSame(['complete',42,'{"keep":"Grüße"}'],[$rows[$i]['edit_status'],$rows[$i]['updated_by'],$rows[$i]['data_json']],'Status propagation changed JSON data or read the ambient actor.');
}
foreach ([2,3,4] as $i) { orderingAssertSame($before[$i],$rows[$i],'Disabled/null-enabled instances or another template were changed.'); }
orderingAssertSame($ambient,instanceTestRows($contactPdo),'Status propagation used the ambient PDO.');
$pdo->beginTransaction();
Status::applyDefaultToInstances($pdo,5,'skipped',43);
$pdo->rollBack();
orderingAssertSame($rows,instanceTestRows($pdo),'Caller rollback did not restore edit status.');
orderingAssertSame(0,Status::applyDefaultToInstances($pdo,0,'skipped',43),'An invalid template changed instances.');
orderingAssertSame(0,Status::applyDefaultToInstances($pdo,999,'skipped',43),'An unknown template changed instances.');
orderingAssertSame(0,Status::applyDefaultToInstances(instanceTestPdo(false),5,'complete',43),'Legacy schema without status no longer returns zero.');
orderingAssertSame(0,Status::applyDefaultToInstances(new ContactTestPdo(),5,'complete',43),'Missing instance table no longer returns zero.');
echo "offer block edit status service test passed\n";
