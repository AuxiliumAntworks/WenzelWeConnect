<?php
require_once dirname(__DIR__,2).'/app/Helpers/admin.php';
use App\Tenancy\TenantOfferMailParties;
use App\Services\M365ConnectionTokenService as PartiesToken;
use App\Services\GraphMailTransport as PartiesGraph;
$partiesOriginalHash=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
$pdo->exec('ALTER TABLE customers ADD email VARCHAR(254) NULL');
$pdo->exec('ALTER TABLE customer_contacts ADD salutation VARCHAR(40),ADD title VARCHAR(80)');
$pdo->exec('CREATE TABLE offer_customer_contacts(id INT PRIMARY KEY,offer_id INT,customer_contact_id INT,is_primary TINYINT NOT NULL,receive_email TINYINT NOT NULL,sort_order INT)');
App\Core\DatabaseSchema::cachedColumns($pdo,'offer_customer_contacts',true);
$oldContact=$pdo->query('SELECT customer_contact_id FROM offers WHERE id=1')->fetchColumn();
$pdo->exec("UPDATE customers SET email='company@example.invalid' WHERE id=1; UPDATE offers SET customer_contact_id=21 WHERE id=1");
$pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,email,status) VALUES
 (801,1,'Two','Alpha','cc-first@example.invalid','active'),
 (802,1,'Three','Beta','cc-second@example.invalid','active'),
 (803,1,'Four','Gamma','cc-first@example.invalid','active'),
 (804,1,'Optout','Delta','optout@example.invalid','active'),
 (805,1,'Invalid','Epsilon','invalid email','active')");
$pdo->exec('INSERT INTO offer_customer_contacts VALUES(801,1,21,1,1,10),(802,1,801,0,1,20),(803,1,802,0,1,30),(804,1,803,0,1,40),(805,1,804,0,0,50),(806,1,805,0,1,60),(807,1,22,0,1,5),(808,2,804,0,1,1)');
$pdo->exec("UPDATE user_m365_mailboxes SET is_default_sender=CASE id WHEN 701 THEN 1 ELSE 0 END");
$parties=new TenantOfferMailParties($pdo);
$partiesState=static function()use($pdo):array {
 $data=[];$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 foreach(['offers','customer_contacts','offer_customer_contacts','user_m365_connections','user_m365_mailboxes','user_m365_mail_preferences','tenant_m365_sender_grants','tenant_offer_workflow_audit'] as $table)$data[$table]=in_array($table,$tables,true)?$pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC):null;
 $data['tables']=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);return $data;
};
$readParties=static function(array $input=[])use($parties,$partiesState,$w):array {
 $before=$partiesState();$tokens=PartiesToken::$calls;$mail=count(PartiesGraph::$messages);
 $result=$parties->data(1,$w,1,$input);
 repairAssert($partiesState()===$before&&PartiesToken::$calls===$tokens&&count(PartiesGraph::$messages)===$mail,'Form data wrote data, refreshed OAuth or sent mail');return $result;
};
$page=$readParties();
repairAssert($page['toDefault']==='recipient@example.invalid'&&$page['ccDefault']==='cc-first@example.invalid, cc-second@example.invalid','Main contact, CC order/dedup/opt-out/customer boundary changed');
repairAssert($page['offer']['customer_name']!==''&&$page['offer']['contact_first_name']==='Synthetic'&&$page['offer']['first_name']==='Synthetic','Template customer/contact aliases lost');
repairAssert(array_column($page['senderOptions'],'id')===[701,702]&&(int)$page['senderSelected']['id']===701,'Allowed sender list/default changed');
$oldOptions=(new App\Tenancy\TenantM365SenderAccess($pdo))->options(1,$w);
repairAssert(App\Views\M365MailboxRenderer::senderSelect($oldOptions,$oldOptions[0])===App\Views\M365MailboxRenderer::senderSelect($page['senderOptions'],$page['senderSelected']),'Existing sender component output changed');
$pdo->beginTransaction();try{repairAssert(App\Services\OfferCustomerContactService::ccEmails($pdo,1)===$page['ccDefault'],'Legacy CC result differs');}finally{$pdo->rollBack();}
foreach($page['senderOptions'] as $option)repairAssert(array_keys($option)===['id','connection_id','mailbox_address','display_name','mailbox_type','connection_email','connection_name'],'Form exposes non-presentation sender data');
repairAssert((int)$readParties(['sender_mailbox_id'=>'702'])['senderSelected']['id']===702,'Explicit shared sender not preserved');
$pdo->exec('UPDATE user_m365_mail_preferences SET last_sender_mailbox_id=702 WHERE user_id=1');repairAssert((int)$readParties()['senderSelected']['id']===701,'Matching personal sender must precede remembered shared sender');
$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id=702');repairAssert((int)$readParties()['senderSelected']['id']===701,'Revoked remembered sender retained');
$deniedParties=static function(callable $op,string $type=DomainException::class)use($partiesState):void {
 $before=$partiesState();$tokens=PartiesToken::$calls;
 try{$op();throw new LogicException('Expected form denial');}catch(Throwable $e){repairAssert($e instanceof $type,'Unexpected form failure: '.get_class($e).' '.$e->getMessage());}
 repairAssert($partiesState()===$before&&PartiesToken::$calls===$tokens,'Denied form wrote data or refreshed token');
};
$deniedParties(fn()=>$parties->data(1,$w,1,['sender_mailbox_id'=>702]));
$deniedParties(fn()=>$parties->data(1,$w,1,['sender_mailbox_id'=>703]));
foreach([null,'',0,[],true,'701x','99999999999999999999'] as $bad)$deniedParties(fn()=>$parties->data(1,$w,1,['sender_mailbox_id'=>$bad]),InvalidArgumentException::class);
$grant($w,702);$pdo->exec('UPDATE user_m365_mail_preferences SET last_sender_mailbox_id=NULL,default_sender_mailbox_id=702 WHERE user_id=1');repairAssert((int)$readParties()['senderSelected']['id']===701,'Matching personal sender must precede stored shared default');
$pdo->exec('UPDATE user_m365_mail_preferences SET last_sender_mailbox_id=703 WHERE user_id=1');repairAssert((int)$readParties()['senderSelected']['id']===701,'Foreign remembered sender leaked or changed fallback order');
$pdo->exec('UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE mailbox_id IN(701,702)');$empty=$readParties();repairAssert($empty['senderOptions']===[]&&$empty['senderSelected']===null,'Empty selection invented a personal sender');
$pdo->exec('INSERT INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");repairAssert(count($readParties()['senderOptions'])===2,'Sysadmin own senders wrongly restricted');
$deniedParties(fn()=>$parties->data(1,$w,1,['sender_mailbox_id'=>703]));
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$deniedParties(fn()=>$parties->data(1,$w,1));
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$grant($w,701);$grant($w,702);
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deniedParties(fn()=>$parties->data(1,$w,1));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$deniedParties(fn()=>$parties->data(1,$g,1));
$pdo->exec('UPDATE offers SET customer_contact_id=22 WHERE id=1');$deniedParties(fn()=>$parties->data(1,$w,1));
$pdo->exec('UPDATE offers SET customer_contact_id=NULL WHERE id=1');repairAssert($readParties()['toDefault']==='company@example.invalid','Company fallback without contact lost');
$pdo->exec("UPDATE offers SET customer_contact_id=21 WHERE id=1; UPDATE customer_contacts SET email='' WHERE id=21");repairAssert($readParties()['toDefault']==='company@example.invalid','Company fallback without contact email lost');$pdo->exec("UPDATE customer_contacts SET email='recipient@example.invalid' WHERE id=21");
// An unavailable required table must not silently drop CC recipients or migrate on GET.
$pdo->exec('RENAME TABLE offer_customer_contacts TO saved_offer_customer_contacts');
try{$deniedParties(fn()=>$parties->data(1,$w,1),PDOException::class);}finally{$pdo->exec('RENAME TABLE saved_offer_customer_contacts TO offer_customer_contacts');}
$pdo->prepare('UPDATE offers SET customer_contact_id=? WHERE id=1')->execute([$oldContact?:null]);
$pdo->exec('UPDATE user_m365_mail_preferences SET last_sender_mailbox_id=701,default_sender_mailbox_id=NULL WHERE user_id=1');
$pdo->exec('DROP TABLE offer_customer_contacts');
repairAssert((new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1)===$partiesOriginalHash,'Form test fixture changed the preceding approved offer snapshot');
echo "Mail parties: read-only snapshot, unchanged recipient/CC rules and sender markup, permitted default/last/explicit selection, revoked/stale/foreign/no mailbox, Sysadmin/role/account checks, no OAuth/migrations/link creation or sending passed.\n";
