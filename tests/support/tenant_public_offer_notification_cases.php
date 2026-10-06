<?php
// Disposable native fixture; every delivery uses an in-memory transport.
use App\Tenancy\TenantOfferCustomerNotification;
use App\Services\{MailMessage,MailTransport,TenantMailTemplateStore,OfferPortalNotificationService};

$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS username VARCHAR(100), ADD COLUMN IF NOT EXISTS wenzel_contact_id INT');
$pdo->exec('ALTER TABLE offers ADD COLUMN IF NOT EXISTS created_by INT');
$pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN IF NOT EXISTS sort_order INT DEFAULT 0, ADD COLUMN IF NOT EXISTS department_id INT');
$pdo->exec('ALTER TABLE offer_contact_assignments MODIFY id INT NOT NULL AUTO_INCREMENT, ADD COLUMN IF NOT EXISTS contact_id INT, ADD COLUMN IF NOT EXISTS assignment_role VARCHAR(30)');
$pdo->exec('CREATE TABLE IF NOT EXISTS wenzel_contact_departments(id INT PRIMARY KEY,name VARCHAR(100))');
$pdo->exec('CREATE TABLE mail_template_binding(id INT PRIMARY KEY,legacy_tenant_id INT,is_active TINYINT)');
$pdo->exec("INSERT INTO mail_template_binding VALUES(1,$g,1)");
$pdo->exec('CREATE TABLE tenant_mail_templates(tenant_id INT PRIMARY KEY,values_json JSON,revision INT)');
$pdo->prepare('INSERT INTO tenant_mail_templates VALUES(?,?,1),(?,?,1)')->execute([$w,json_encode(['system_mail_template_eyebrow'=>'Wenzel test']),$g,json_encode(['system_mail_template_eyebrow'=>'FOREIGN TEMPLATE'])]);
$config = static function(bool $html) use($pdo,$w,$g):void {
    $pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode(['system_mail_template_enabled'=>$html?'1':'0','system_mail_template_primary_color'=>'#82BC21','system_mail_template_footer'=>'Wenzel test footer']),$w]);
    $pdo->prepare('UPDATE tenant_mail_configuration SET values_json=? WHERE tenant_id=?')->execute([json_encode(['system_mail_template_enabled'=>'1','system_mail_template_primary_color'=>'#FF0000','system_mail_template_footer'=>'FOREIGN FOOTER']),$g]);
};
$config(false);
$settings['archive_bcc']='archive@example.invalid';$settings['reply_to_email']='profile-reply@example.invalid';
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($settings),$w]);
$pdo->exec("INSERT INTO wenzel_contacts(id,is_active,email,name,sort_order) VALUES(9911,1,'processor@example.invalid','Processor',1),(9912,1,'sales@example.invalid','Sales',2),(9913,1,'dispatcher@example.invalid','Dispatcher',3),(9914,1,'foreign@example.invalid','Foreign',4)");
$pdo->exec("INSERT INTO tenant_internal_contacts(tenant_id,contact_id) VALUES($w,9911),($w,9912),($w,9913),($g,9914)");
$pdo->exec("INSERT INTO users(id,status,name,username,email,wenzel_contact_id) VALUES(9911,'active','Processor','processor','processor@example.invalid',9911),(9912,'active','Sales','sales','sales@example.invalid',9912),(9913,'active','Dispatcher','dispatcher','dispatcher@example.invalid',9913),(9915,'active','Author','author','author@example.invalid',NULL)");
$pdo->exec("UPDATE offers SET created_by=9915,spot_dispatcher_user_id=NULL WHERE id=9901");
$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(9915,$w,'active')");
$pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES($w,2,'all_read',1) ON DUPLICATE KEY UPDATE scope_mode='all_read'");
$pdo->exec("INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(9915,$w,2)");
$pdo->exec("INSERT INTO tenant_user_action_overrides(user_id,tenant_id,scope_code,action_code,is_allowed) VALUES(9915,$w,'offers','action.offers.view',1)");
$assign=static function(array $contacts=[9911=>'processor',9912=>'sales',9913=>'dispatcher'])use($pdo):void {
    $pdo->exec('DELETE FROM offer_contact_assignments WHERE offer_id=9901');
    foreach($contacts as $id=>$role)$pdo->prepare('INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(9901,?,?)')->execute([$id,$role]);
};
$assign();
$transport=new class($pdo) implements MailTransport {
    public array $messages=[]; public ?Closure $after=null; public bool $fail=false;
    public function __construct(private PDO $pdo){}
    public function send(MailMessage $mail):bool {repairAssert(!$this->pdo->inTransaction(),'Mail holds database transaction');$this->messages[]=$mail;if($this->after)($this->after)();if($this->fail)throw new RuntimeException('Synthetic transport failure');return true;}
};
$notify=new TenantOfferCustomerNotification($pdo,$transport);
$makeReceipt=static function(string $action='accepted',string $email='customer@example.invalid')use($pdo,$w):array {
    $pdo->prepare('UPDATE offers SET status=?,customer_response_status=?,customer_response_reason=? WHERE id=9901')->execute([$action==='change_requested'?'review':$action,$action,'Synthetic reason']);
    $pdo->prepare('INSERT INTO offer_customer_actions(offer_id,action_type,reason,customer_name,customer_email,created_at) VALUES(9901,?,?,?,?,NOW())')->execute([$action,'Synthetic reason','Synthetic customer',$email]);
    $id=(int)$pdo->lastInsertId();return ['action_id'=>$id,'offer'=>$pdo->query('SELECT * FROM offers WHERE id=9901')->fetch()];
};
$send=static function(string $action='accepted',string $email='customer@example.invalid')use($transport,$notify,$makeReceipt,$token,$http):array {
    $transport->messages=[];$notify->notify($token,$http,$makeReceipt($action,$email));return array_column($transport->messages,'to');
};
repairAssert($send()===['processor@example.invalid','sales@example.invalid','dispatcher@example.invalid'],'Acceptance recipient precedence differs');
$mail=$transport->messages[0];
repairAssert($mail->fromEmail==='tenant@example.invalid'&&$mail->tenantId===$w&&$mail->replyTo==='customer@example.invalid'&&$mail->cc===''&&$mail->bcc==='','Tenant envelope, reply or BCC differs');
repairAssert(str_contains($mail->body,'/angebot/download?token='.$token)&&str_contains($mail->body,'/system/offers/show?id=9901&tenant='.$w)&&!str_contains($mail->body,'FOREIGN'),'Canonical links or tenant template differs');
foreach(['rejected','change_requested'] as $action)repairAssert($send($action)===['processor@example.invalid','sales@example.invalid'],'Dispatcher receives '.$action);
$send('rejected','');repairAssert($transport->messages[0]->replyTo==='tenant@example.invalid','Empty customer reply did not fall back to tenant sender');
// Compare complete text/HTML against the frozen server source, allowing only explicit tenant URLs.
require __DIR__.'/offer_portal_notification_reference.php';
$_ENV['APP_URL']='http://127.0.0.1:8088';
$parityCount=0;
foreach([false,true] as $htmlMode) {
    $config($htmlMode);
    foreach(['accepted','rejected','change_requested'] as $responseAction) {
        $send($responseAction);$actual=$transport->messages;
        $referenceTransport=new class implements MailTransport {public array $messages=[];public function send(MailMessage $mail):bool{$this->messages[]=$mail;return true;}};
        $offer=$pdo->query('SELECT o.*,c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=9901')->fetch();
        $_ENV['TENANT_OFFER_READS']='0';
        try {TenantMailTemplateStore::within($pdo,$w,static fn()=>App\Services\OfferPortalNotificationReference::notify($pdo,$offer,$responseAction,'Synthetic reason','Synthetic customer','customer@example.invalid',$referenceTransport,$http));}
        finally {$_ENV['TENANT_OFFER_READS']='1';}
        repairAssert(count($actual)===count($referenceTransport->messages),'Reference recipient count differs');
        foreach($actual as $i=>$mail) {
            $reference=$referenceTransport->messages[$i];
            repairAssert($mail->subject===$reference->subject&&$mail->html===$reference->html&&$mail->to===$reference->to,'Reference subject/format/recipient differs');
            $expected=str_replace('/system/offers/show?id=9901','/system/offers/show?id=9901'.($htmlMode?'&amp;':'&').'tenant='.$w,$reference->body);
            repairAssert($mail->body===$expected,'Reference body differs: '.$responseAction.'/'.(int)$htmlMode);
            $parityCount++;
        }
    }
}
$config(false);
repairAssert($parityCount===14,'Incomplete legacy text/HTML parity matrix');
$pdo->exec("INSERT INTO user_preferences VALUES(9911,'notifications.offer_customer_response','0',NOW(),NOW())");
repairAssert($send('rejected')===['sales@example.invalid'],'Processor opt-out caused author fallback');
$pdo->exec("UPDATE wenzel_contacts SET email='processor@example.invalid' WHERE id=9912");
repairAssert($send('rejected')===['processor@example.invalid'],'Contact preference must precede shared mailbox dedup');
$pdo->exec("DELETE FROM user_preferences WHERE user_id=9911; UPDATE wenzel_contacts SET email='sales@example.invalid' WHERE id=9912");
$assign([9914=>'processor',9912=>'sales']);repairAssert($send('rejected')===['sales@example.invalid'],'Foreign processor leaked or caused author fallback');
$assign([9912=>'sales']);repairAssert($send('rejected')===['author@example.invalid','sales@example.invalid'],'True author fallback missing');
$pdo->exec("UPDATE users SET status='locked' WHERE id=9915");repairAssert($send('rejected')===['sales@example.invalid'],'Locked author received mail');
$pdo->exec("UPDATE users SET status='active' WHERE id=9915; UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=9915");repairAssert($send('rejected')===['sales@example.invalid'],'Foreign author received mail');
$pdo->exec("INSERT INTO user_roles(user_id,role_id) SELECT 9915,id FROM roles WHERE code='sysadmin'");
repairAssert($send('rejected')===['author@example.invalid','sales@example.invalid'],'Live Sysadmin without membership blocked');
$pdo->exec('DELETE FROM user_roles WHERE user_id=9915');repairAssert($send('rejected')===['sales@example.invalid'],'Sysadmin role revocation ignored');
$assign();
$pdo->exec("UPDATE offers SET spot_dispatcher_user_id=9915 WHERE id=9901");repairAssert($send()===['processor@example.invalid','sales@example.invalid'],'Ineligible explicit dispatcher leaked or triggered contact fallback');
$pdo->exec('UPDATE offers SET spot_dispatcher_user_id=NULL WHERE id=9901');
$transport->after=static function()use($pdo,$w):void{$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=9912");};
repairAssert($send('rejected')===['processor@example.invalid'],'Mid-batch contact grant revocation ignored');$transport->after=null;
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,9912)");
$transport->fail=true;repairAssert($send('rejected')===['processor@example.invalid','sales@example.invalid'],'One transport failure suppressed remaining recipients');$transport->fail=false;
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');$send();repairAssert(!str_contains($transport->messages[0]->body,$token)&&str_contains($transport->messages[0]->body,'Direkt zum Angebot:'),'Revoked link sent or committed decision notification lost');
repairAssert((int)$pdo->query('SELECT is_enabled FROM tenant_offer_public_links WHERE offer_id=9901')->fetchColumn()===0,'Notification reactivated bearer');$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$bad=$makeReceipt();$bad['offer']['tenant_id']=$g;$transport->messages=[];$blocked=false;try{$notify->notify($token,$http,$bad);}catch(DomainException){$blocked=true;}repairAssert($blocked&&!$transport->messages,'Foreign receipt accepted');
$transport->messages=[];$pdo->beginTransaction();$blocked=false;try{$notify->notify($token,$http,$makeReceipt());}catch(LogicException){$blocked=true;}finally{$pdo->rollBack();}repairAssert($blocked&&!$transport->messages,'Uncommitted decision mailed');

// The default orchestration sends even if the post-commit archive fails, and does not repeat acceptance.
$transport->messages=[];$resetAccepted();
$service=new App\Tenancy\TenantOfferCustomerResponse($pdo,sys_get_temp_dir().'/unused-notification-root',static fn()=>throw new RuntimeException('Synthetic renderer failure'),$transport);
repairAssert($service->apply($token,['customer_action'=>'accepted','customer_name'=>'Synthetic customer'],$http)===['done'=>'accepted'],'Default response chain failed');
repairAssert(count($transport->messages)===3,'Archive failure suppressed real notification adapter');
$service->apply($token,['customer_action'=>'accepted'],$http);repairAssert(count($transport->messages)===3,'Repeated acceptance sent again');
// Complete successful chain with the real PDF renderer, writer and mail adapter.
$assign([]);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=9915");
$resetAccepted();$transport->messages=[];
$chainRoot=sys_get_temp_dir().'/weconnect-notification-chain-'.bin2hex(random_bytes(6));mkdir($chainRoot,0700);
$beforeArchives=$archiveCount();
$transport->after=static function()use($pdo,$beforeArchives,$archiveCount):void {repairAssert($archiveCount()===$beforeArchives+1,'Notification preceded successful archive');};
try {
    $chain=new App\Tenancy\TenantOfferCustomerResponse($pdo,$chainRoot,null,$transport);
    repairAssert($chain->apply($token,['customer_action'=>'accepted'],$http)===['done'=>'accepted'],'Complete response chain failed');
    repairAssert($archiveCount()===$beforeArchives+1&&array_column($transport->messages,'to')===['author@example.invalid'],'Complete archive/notification effects differ');
    $archiveFile=$pdo->query("SELECT file_path FROM offer_documents WHERE offer_id=9901 AND archive_event='accepted' ORDER BY id DESC LIMIT 1")->fetchColumn();
    repairAssert(str_starts_with(file_get_contents($chainRoot.'/'.$archiveFile),'%PDF-'),'Complete chain has no actual archived PDF');
    $chain->apply($token,['customer_action'=>'accepted'],$http);
    repairAssert($archiveCount()===$beforeArchives+1&&count($transport->messages)===1,'Complete chain acceptance replay duplicated side effects');
} finally {$transport->after=null;$cleanup($chainRoot);$assign();}
$config(true);TenantMailTemplateStore::within($pdo,$g,static function()use($send,$transport,$pdo,$g):void {
    $send();repairAssert($transport->messages[0]->html&&str_contains($transport->messages[0]->body,'Angebots-PDF öffnen')&&str_contains($transport->messages[0]->body,'Wenzel test')&&!str_contains($transport->messages[0]->body,'FOREIGN'),'HTML did not use offer tenant or existing buttons');
    repairAssert(TenantMailTemplateStore::explicitTenant($pdo)===$g,'Ambient template context not restored');
});
repairAssert(TenantMailTemplateStore::explicitTenant($pdo)===null,'Template context leaked after notification');
echo "Customer notifications: committed receipt, recipient precedence, preferences/shared mailbox, author, Sysadmin, tenant/role/contact revocation, canonical links, envelope, HTML, transport failure and real response orchestration passed.\n";
