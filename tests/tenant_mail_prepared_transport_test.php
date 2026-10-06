<?php
declare(strict_types=1);
namespace App\Core {
 final class Env {public static string $environment='test';public static function get(string $key):string{return self::$environment;}}
}
namespace App\Services {
 require __DIR__.'/../app/Services/MailTransport.php';
 final class TransportProbe {public static array $sent=[];}
 final class PhpMailTransport implements MailTransport {
  public function send(MailMessage $message):bool{TransportProbe::$sent[]=['php_mail',$message,null];return true;}
 }
 final class SmtpMailTransport implements MailTransport {
  public function __construct(private array $settings=[]){}
  public function send(MailMessage $message):bool{TransportProbe::$sent[]=['smtp',$message,$this->settings];return true;}
 }
 final class GraphMailTransport implements MailTransport {
  public function __construct(private ?array $sender=null){}
  public function send(MailMessage $message):bool{TransportProbe::$sent[]=['microsoft_graph_system',$message,$this->sender];return true;}
 }
}
namespace App\Tenancy {
 final class TenantMailRelease {public static bool $enabled=true; public function __construct(\PDO $pdo){}public function requireEnabled(int $tenant):void{if(!self::$enabled)throw new \RuntimeException('Synthetic release denied');}}
 final class TenantM365Connection {public function __construct(\PDO $pdo){}public function sender(int $tenant):array{return ['mailbox_address'=>'tenant-'.$tenant.'@example.invalid','access_token'=>'SYNTHETIC-'.$tenant];}}
}
namespace {
foreach(['Services/MailMessage','Services/MailAddressService','Tenancy/TenantMailCatalog','Tenancy/TenantMailDelivery'] as $file)require __DIR__.'/../app/'.$file.'.php';
use App\Services\{MailMessage,TransportProbe};
use App\Tenancy\{TenantMailCatalog,TenantMailDelivery};
function preparedAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INTEGER PRIMARY KEY,values_json TEXT,smtp_password_encrypted TEXT)');
$settings=TenantMailCatalog::defaults();$settings['from_email']='own@example.invalid';$settings['from_name']='Own';$settings['reply_to_email']='default@example.invalid';$settings['archive_bcc']='archive@example.invalid';$settings['smtp_host']='smtp.example.invalid';
$input=new MailMessage('to@example.invalid','Subject','Body','forged@example.invalid','Forged','reply@example.invalid','cc@example.invalid','bcc@example.invalid',false,[['name'=>'angebot-A.pdf','content'=>'%PDF-SYNTHETIC']], 'pdf');
foreach(['php_mail','smtp','microsoft_graph_system'] as $mode){
 $settings['transport']=$mode;$pdo->prepare('INSERT OR REPLACE INTO tenant_mail_settings VALUES(7,?,NULL)')->execute([json_encode($settings)]);
 $before=count(TransportProbe::$sent);preparedAssert(TenantMailDelivery::send($pdo,7,$input,true),'Delivery failed');
 preparedAssert(count(TransportProbe::$sent)===$before+1,'More than one transport');[$used,$mail,$config]=TransportProbe::$sent[$before];
 preparedAssert($used===$mode,'Selected tenant transport fell back to another provider');
 preparedAssert($mail->fromEmail==='own@example.invalid'&&$mail->tenantId===7,'Sender or tenant overwritten by caller');
 preparedAssert($mail->replyTo==='reply@example.invalid'&&$mail->cc==='cc@example.invalid'&&$mail->bcc==='bcc@example.invalid, archive@example.invalid','Envelope not preserved');
 preparedAssert($mail->attachments===$input->attachments,'Attachment changed');
 if($mode==='microsoft_graph_system')preparedAssert($config===['mailbox_address'=>'tenant-7@example.invalid','access_token'=>'SYNTHETIC-7'],'Graph used a global/different sender');
 if($mode==='smtp')preparedAssert($config['host']==='smtp.example.invalid'&&$config['port']===587,'SMTP profile changed');
 preparedAssert(TenantMailDelivery::prepare($pdo,7,$input)['message']->replyTo==='default@example.invalid','Default reply-to behavior changed');
}
foreach([[],['transport'=>'disabled'],['transport'=>'unknown'],['transport'=>'microsoft_graph_system','graph_sender'=>null]] as $bad){try{TenantMailDelivery::transport($bad);throw new LogicException('Missing tenant transport accepted');}catch(RuntimeException){}}
$before=count(TransportProbe::$sent);App\Core\Env::$environment='local';
try{TenantMailDelivery::send($pdo,7,$input);throw new LogicException('Local mail allowed');}catch(RuntimeException){}
App\Core\Env::$environment='test';App\Tenancy\TenantMailRelease::$enabled=false;
try{TenantMailDelivery::send($pdo,7,$input);throw new LogicException('Revoked mail allowed');}catch(RuntimeException){}
preparedAssert(count(TransportProbe::$sent)===$before,'Denied delivery contacted transport');
echo "Prepared transport: Graph/SMTP/PHP selected without fallback; explicit tenant/sender, CC/BCC/archive/reply, identical attachment, local and release denial passed. No network.\n";
}
