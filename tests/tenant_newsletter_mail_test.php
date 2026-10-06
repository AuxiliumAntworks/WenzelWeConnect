<?php
declare(strict_types=1);
namespace App\Core {final class Env {public static string $environment='test';public static function get(string $key):string{return self::$environment;}}}
namespace App\Services {
 require __DIR__.'/../app/Services/MailTransport.php';
 final class TransportProbe {public static array $sent=[];}
 final class SmtpMailTransport implements MailTransport {public function __construct(private array $settings=[]){}public function send(MailMessage $message):bool{TransportProbe::$sent[]=['smtp',$message,$this->settings];return true;}}
 final class PhpMailTransport implements MailTransport {public function send(MailMessage $message):bool{TransportProbe::$sent[]=['php',$message,null];return true;}}
 final class GraphMailTransport implements MailTransport {public function __construct(private array $sender){}public function send(MailMessage $message):bool{TransportProbe::$sent[]=['graph',$message,$this->sender];return true;}}
}
namespace App\Tenancy {
 final class NewsletterTenantScope {
  public bool $allowed=true;public int $locks=0;
  public function __construct(public \PDO $pdo,public int $tenant,public int $actor){}
  public function guard(bool $lock=false):void{if(!$this->allowed)throw new \DomainException('Revoked');if($lock){if(!$this->pdo->inTransaction())throw new \LogicException('Missing transaction');$this->locks++;}}
  public function assertCampaign(array $c):void{$this->guard();if((int)$c['tenant_id']!==$this->tenant)throw new \DomainException('Tenant mismatch');}
 }
 final class TenantMailRelease {public static bool $enabled=true;public function __construct(\PDO $pdo){}public function requireEnabled(int $id,bool $lock=false):void{if(!self::$enabled)throw new \DomainException('Disabled');}}
 final class TenantM365Connection {public function __construct(\PDO $pdo){}public function sender(int $tenant):array{return ['mailbox_address'=>'system-'.$tenant.'@example.test','access_token'=>'SYNTHETIC'];}}
 final class TenantM365SenderAccess {
  public static bool $allowed=true;public static string $identity='original';public static ?\Closure $afterToken=null;
  public function __construct(private \PDO $pdo){}
  public static function identity(array $row):string{return $row['identity'];}
  public function options(int $actor,int $tenant):array{return self::$allowed?[['id'=>22,'identity'=>self::$identity,'mailbox_address'=>'own@example.test','display_name'=>'Own personal','reply_to_address'=>'personal-reply@example.test']]:[];}
  public function requireSender(int $actor,int $tenant,int $mailbox,bool $lock=false):array{if($actor!==2||$tenant!==2||$mailbox!==22||!self::$allowed)throw new \DomainException('Unavailable');return $this->options($actor,$tenant)[0];}
  public function withToken(int $actor,int $tenant,int $mailbox):array{if($this->pdo->inTransaction())throw new \LogicException('Token in transaction');$row=$this->requireSender($actor,$tenant,$mailbox);if(self::$afterToken)(self::$afterToken)();return $row+['access_token'=>'SYNTHETIC'];}
 }
}
namespace {
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
use App\Tenancy\{TenantNewsletterMail,NewsletterTenantScope,TenantMailCatalog,TenantM365SenderAccess as Access,TenantMailRelease};
use App\Services\{MailMessage,TransportProbe};
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function denied(callable $f):void{$n=count(TransportProbe::$sent);try{$f();}catch(DomainException $e){check(count(TransportProbe::$sent)===$n,'Rejected mail sent');return;}throw new RuntimeException('Expected rejection');}
// SQLite exercises real transactions; only its unsupported locking suffix is stripped.
class TestPDO extends PDO {public function prepare(string $q,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$q),$options);}}
$pdo=new TestPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT,values_json TEXT,smtp_password_encrypted TEXT); CREATE TABLE tenant_mail_configuration(tenant_id INT,values_json TEXT,revision INT)');
$profile=TenantMailCatalog::defaults();$profile['transport']='smtp';$profile['smtp_host']='smtp.example.test';$profile['from_email']='gm@example.test';$profile['from_name']='Global Mind';$profile['reply_to_email']='reply@example.test';$profile['archive_bcc']='archive@example.test';
$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(2,?,NULL)')->execute([json_encode($profile)]);
$pdo->prepare('INSERT INTO tenant_mail_configuration VALUES(2,?,1)')->execute([json_encode(['offer_mail_signature_text'=>'<p>{name} · Global Mind · {email}</p>'])]);
$scope=new NewsletterTenantScope($pdo,2,2);$mail=new TenantNewsletterMail($scope);
$c=['id'=>1,'tenant_id'=>2,'sender_mode'=>'weconnect','sender_name'=>'Eigener Anzeigename'];
$input=new MailMessage('synthetic@example.test','Subject','<p>Body</p>','forged@example.test','forged','reply@example.test','cc@example.test','bcc@example.test',true,[['name'=>'presentation.pdf','content'=>'SYNTHETIC']],'attachments',2);
$identity=$mail->identity($c);check($identity['email']==='gm@example.test'&&str_contains($identity['signature_html'],'Global Mind'),'Own identity');
$mail->send($c,$input);[$used,$out,$settings]=TransportProbe::$sent[0];
check($used==='smtp'&&$out->fromEmail==='gm@example.test'&&$out->fromName==='Eigener Anzeigename'&&$out->tenantId===2,'System envelope');
check($out->attachments===$input->attachments&&$out->cc==='cc@example.test'&&str_contains($out->bcc,'archive@example.test'),'Recipients/attachments');
$c['sender_mode']='user';$c['sender_user_id']=2;$snapshot=$mail->identity($c);$c['sender_snapshot_json']=json_encode($snapshot);
$mail->send($c,$input);[$used,$out,$sender]=TransportProbe::$sent[1];check($used==='graph'&&$out->fromEmail==='own@example.test'&&$sender['id']===22,'Personal sender replaced or fell back');
Access::$allowed=false;denied(fn()=>$mail->send($c,$input));Access::$allowed=true;
Access::$identity='replaced';denied(fn()=>$mail->send($c,$input));Access::$identity='original';
Access::$afterToken=static function()use($scope){$scope->allowed=false;};denied(fn()=>$mail->send($c,$input));check(!$pdo->inTransaction(),'Revocation left transaction');$scope->allowed=true;Access::$afterToken=null;
TenantMailRelease::$enabled=false;denied(fn()=>$mail->send($c,$input));TenantMailRelease::$enabled=true;
App\Core\Env::$environment='local';denied(fn()=>$mail->send($c,$input));
check($scope->locks>=4,'Missing live locked checks');
echo "OK: own system/personal transport, snapshot identity, attachment envelope, revocation during token refresh, release and local send block\n";
}
