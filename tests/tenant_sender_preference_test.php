<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{TenantSenderPreference as Preference,M365SenderService as Sender,LeadMailAccountService,TenantMailTemplateStore};

$pdo=mailFixture();
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'globalmind'),(3,'third')");
$pdo->exec('CREATE TABLE tenant_operation_primary(id INTEGER PRIMARY KEY,tenant_id INTEGER)');
$pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INTEGER PRIMARY KEY,values_json TEXT)');
$pdo->exec('CREATE TABLE tenant_company_contacts(tenant_id INTEGER PRIMARY KEY,central_json TEXT)');
$pdo->exec('CREATE TABLE tenant_mail_configuration_binding(id INTEGER PRIMARY KEY,legacy_tenant_id INTEGER,is_active INTEGER)');
$pdo->exec('INSERT INTO tenant_mail_configuration_binding VALUES(1,1,1)');
$profile=$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?)');
$profile->execute([1,json_encode(['from_email'=>'system@wenzel.test'])]);
$profile->execute([2,json_encode(['from_email'=>'system@globalmind.test'])]);
$profile->execute([3,json_encode(['from_email'=>'system@third.test'])]);
$connection=mailConnection($pdo,7,'Mail.Read Mail.Send Mail.Send.Shared','justyna@wenzel.test');
$other=mailConnection($pdo,8,'Mail.Send','foreign@wenzel.test');
$personal=(int)$pdo->query("SELECT id FROM user_m365_mailboxes WHERE mailbox_address='justyna@wenzel.test'")->fetchColumn();
$add=function(string $email)use($pdo,$connection):int{
    LeadMailAccountService::addMailbox($pdo,7,['connection_id'=>$connection,'mailbox_address'=>$email,'can_send'=>1]);
    return (int)$pdo->query('SELECT id FROM user_m365_mailboxes WHERE mailbox_address='.$pdo->quote($email))->fetchColumn();
};
$global=$add('system@globalmind.test');$system=$add('system@wenzel.test');$sales=$add('sales@wenzel.test');
LeadMailAccountService::setDefaultSender($pdo,7,['mailbox_id'=>$global]);
$choose=fn(int $tenant, int $explicit=0)=>Sender::selection($pdo,7,$explicit,false,$tenant);
mailSame($personal,(int)$choose(1)['id'],'Wenzel personal beats remembered/default GlobalMind');
mailSame($global,(int)$choose(2)['id'],'GlobalMind shared matches mailbox, not Wenzel OAuth login');
mailSame($global,(int)$choose(1,$global)['id'],'Explicit alternate mailbox remains selected');
mailSame($personal,(int)$choose(1)['id'],'Explicit alternate does not change the next automatic choice');
mailSame($global,(int)TenantMailTemplateStore::within($pdo,2,fn()=>Sender::selection($pdo,7))['id'],'Explicit operation tenant applies globally');
mailSame($personal,(int)Sender::selection($pdo,7)['id'],'Legacy owner restored after context');
$_SESSION['tenant_workspace']=['actor'=>7,'tenant'=>2];
mailSame($personal,(int)Sender::selection($pdo,7)['id'],'Workspace must not relabel legacy operation owner');
mailSame($personal,(int)TenantMailTemplateStore::within($pdo,2,fn()=>$choose(1))['id'],'Record tenant wins over surrounding context');
unset($_SESSION['tenant_workspace']);
mailSame($global,(int)$choose(3)['id'],'No match preserves permitted prior fallback');
mailSame($global,(int)$choose(0)['id'],'Unknown tenant preserves prior fallback');
$pdo->exec("UPDATE user_m365_mailboxes SET is_enabled=0 WHERE id=$personal");
mailSame($system,(int)$choose(1)['id'],'Matching system after personal becomes unavailable');
$pdo->exec("UPDATE user_m365_mailboxes SET is_enabled=0 WHERE id=$system");
mailSame($sales,(int)$choose(1)['id'],'Matching shared before foreign remembered sender');
$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Read' WHERE id=$connection");
mailSame(null,$choose(1),'No send scopes cannot be overridden by domain preference');
$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Read Mail.Send Mail.Send.Shared' WHERE id=$connection");
$pdo->exec("UPDATE user_m365_mailboxes SET is_enabled=1 WHERE id=$personal");
// A company's contact address is a fallback identity; authentication address is never one.
$pdo->exec("UPDATE tenant_mail_settings SET values_json='{}' WHERE tenant_id=1");
$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?)')->execute([1,json_encode(['email'=>' Office@WENZEL.test '])]);
mailSame($personal,(int)$choose(1)['id'],'Company mail domain supplies tenant identity');
$pdo->exec('DELETE FROM tenant_company_contacts');
mailSame($global,(int)$choose(1)['id'],'Missing configuration does not guess domain from logged-in account');
$pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=0');
$GLOBALS['mail_settings']['offer_mail_from_email']='system@wenzel.test';
mailSame($personal,(int)$choose(1)['id'],'Inactive profile uses existing legacy system address');
$pdo->exec("UPDATE tenant_mail_settings SET values_json='{}' WHERE tenant_id=3");
mailSame($global,(int)$choose(3)['id'],'Legacy system identity must not leak to another tenant');

$options=[
 ['id'=>1,'mailbox_address'=>'a@wenzel.test','mailbox_type'=>'personal'],
 ['id'=>2,'mailbox_address'=>'b@wenzel.test','mailbox_type'=>'personal'],
 ['id'=>3,'mailbox_address'=>'system@wenzel.test','mailbox_type'=>'shared','is_default_sender'=>1],
 ['id'=>4,'mailbox_address'=>'person@evilwenzel.test','mailbox_type'=>'personal'],
 ['id'=>5,'mailbox_address'=>'person@wenzel.test.evil.test','mailbox_type'=>'personal'],
];
$identity=['system'=>'system@wenzel.test','domains'=>['wenzel.test']];
mailSame(2,Preference::choose($options,['last_sender_mailbox_id'=>2],$identity)['id'],'Remembered matching personal wins ties');
mailSame(2,Preference::choose($options,['default_sender_mailbox_id'=>2],$identity)['id'],'Matching default wins ties');
mailSame(1,Preference::choose($options,['last_sender_mailbox_id'=>5],$identity)['id'],'No suffix/subdomain matching');
mailSame(null,Preference::choose([],[],$identity),'No invented mailbox');
mailSame(3,Preference::choose(array_slice($options,2),['last_sender_mailbox_id'=>4],$identity)['id'],'Exact system before unrelated personal');
echo "tenant sender preference passed: tenant switch, personal/system/shared priority, explicit selection, scopes, owner, exact domains, missing config and ties\n";
