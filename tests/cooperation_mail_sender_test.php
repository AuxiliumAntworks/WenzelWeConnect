<?php
declare(strict_types=1);
namespace {require dirname(__DIR__).'/app/Services/MailTransport.php';}
namespace App\Services {
 final class TenantMailConfiguration {public static bool $active=true;public static function active(\PDO $p):bool{return self::$active;}}
 final class TenantMailTemplateStore {public static function within(\PDO $p,int $t,callable $f):mixed{return $f();}public static function legacyTenantId(\PDO $p):int{return 11;}}
 final class SystemMailTemplateService {public static function prepare(string $s,string $b,bool $html):array{return ['<main>'.$b.'</main>',true];}}
 final class GraphMailTransport implements MailTransport {public function __construct(public array $sender){}public function send(MailMessage $m):bool{throw new \LogicException('No external send allowed');}}
}
namespace App\Tenancy {
 final class OfferReadMode {public static function enabled():bool{return false;}}
 final class TenantMailRelease {public static bool $allow=true;public function __construct(\PDO $p){}public function requireEnabled(int $tenant,bool $lock=false):void{if(!self::$allow)throw new \DomainException('Disabled');}}
 final class TenantM365SenderAccess {public static bool $allow=true;public static string $address='personal@example.invalid';public function __construct(\PDO $p){}public function withToken(int $actor,int $tenant,int $mailbox):array{return $this->requireSender($actor,$tenant,$mailbox)+['access_token'=>'synthetic'];}public function requireSender(int $a,int $t,int $m,bool $lock=false):array{if(!self::$allow)throw new \DomainException('Revoked');return ['id'=>$m,'mailbox_address'=>self::$address,'display_name'=>'Personal'];}public static function identity(array $s):string{return $s['mailbox_address'];}}
 final class TenantMailDelivery {public static int $systemCalls=0;public static function prepare(\PDO $p,int $t,\App\Services\MailMessage $m,bool $preserve):array{self::$systemCalls++;return ['message'=>$m];}public static function transport(array $p):\App\Services\MailTransport{return new \App\Services\GraphMailTransport(['system'=>true]);}}
}
namespace {
 require dirname(__DIR__).'/app/bootstrap.php';
 function csCheck(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
 function csDeny(callable $f,string $what):void{try{$f();}catch(DomainException $e){return;}throw new RuntimeException($what);}
 $p=new PDO('sqlite::memory:');$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec('CREATE TABLE tenant_mail_settings(tenant_id INT,values_json TEXT,smtp_password_encrypted TEXT)');
 $profile=App\Tenancy\TenantMailCatalog::defaults();$profile['transport']='microsoft_graph_system';$profile['from_email']='system@example.invalid';$profile['archive_bcc']='archive@example.invalid';
 $insert=$p->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)');$insert->execute([11,json_encode($profile)]);
 $_ENV['APP_ENV']='test';$sender=new App\Services\CooperationMailSender($p);$d=['tenant'=>11,'actor'=>7,'user'=>['id'=>7]];
 $m=new App\Services\MailMessage('recipient@example.invalid','Subject','<p>Custom</p>','','','reply@example.invalid','','manual@example.invalid',true,[['name'=>'kv.pdf','content'=>'%PDF-test','mime'=>'application/pdf']],'pdf',11);
 $prepared=$sender->prepare($d,$m,9);($prepared['verify'])();
 csCheck($prepared['message']->fromEmail==='personal@example.invalid'&&$prepared['message']->replyTo==='reply@example.invalid','Selected own mailbox and reply preserved');
 csCheck(str_contains($prepared['message']->bcc,'archive@example.invalid')&&str_contains($prepared['message']->bcc,'manual@example.invalid'),'Manual and archive BCC');
 csCheck(App\Tenancy\TenantMailDelivery::$systemCalls===0,'Personal mailbox does not require system OAuth');
 csCheck($prepared['message']->attachments===$m->attachments&&$prepared['message']->body==='<main><p>Custom</p></main>','Existing PDF and shared wrapper');
 App\Tenancy\TenantM365SenderAccess::$allow=false;csDeny($prepared['verify'],'Revoked sender fails');App\Tenancy\TenantM365SenderAccess::$allow=true;
 App\Tenancy\TenantM365SenderAccess::$address='changed@example.invalid';csDeny($prepared['verify'],'Identity changed');App\Tenancy\TenantM365SenderAccess::$address='personal@example.invalid';
 App\Tenancy\TenantMailRelease::$allow=false;csDeny($prepared['verify'],'Disabled tenant');App\Tenancy\TenantMailRelease::$allow=true;
 $p->exec("UPDATE tenant_mail_settings SET values_json='{}'");csDeny($prepared['verify'],'Changed profile');$s=$p->prepare('UPDATE tenant_mail_settings SET values_json=?');$s->execute([json_encode($profile)]);
 App\Services\TenantMailConfiguration::$active=false;csDeny($prepared['verify'],'Changed configuration activation');App\Services\TenantMailConfiguration::$active=true;
 $sender->prepare($d,$m,0);csCheck(App\Tenancy\TenantMailDelivery::$systemCalls===1,'Explicit system sender uses shared tenant transport');
 $_ENV['APP_ENV']='local';csDeny(fn()=>$sender->prepare($d,$m,9),'Local network blocked');
 echo "Cooperation sender composition: explicit personal/system choice, no unrelated system OAuth, BCC, reply, attachment, wrapper, revoke/identity/profile/release races and local-send guard passed.\n";
}
