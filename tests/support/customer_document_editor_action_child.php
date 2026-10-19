<?php
declare(strict_types=1);
namespace App\Services {
 final class MailDeliveryService { public static function attachments(...$args):bool{$GLOBALS['captured_mails'][]=$args;return true;} }
 final class PublicRequestMailService { public static function senderContext():array{return ['sender@example.invalid','Synthetic sender','reply@example.invalid'];} }
}
namespace App\Http\Controller {
 function current_user_id():int{return 1;}
 function csrf_check():void{\App\Security\Csrf::verifyRequest();}
 function redirect(string $path):never{echo json_encode(['redirect'=>$path,'mails'=>$GLOBALS['captured_mails']??[]],JSON_THROW_ON_ERROR);exit;}
}
namespace {
 if(PHP_SAPI!=='cli')exit;
 $root=dirname(__DIR__,2);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');require $root.'/app/Helpers/helpers.php';
 function current_user_id():int{return 1;}
 $db=$argv[1]??'';$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid();
 if(!preg_match('/^weconnect_offer_workflow_test_[a-f0-9]{12}$/D',$db)||is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic DB required');
 $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Synthetic instance required');
 (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
 $_ENV=['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1'];$_POST=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$_SESSION=[];$_POST['_csrf']=App\Security\Csrf::token($_SESSION);$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_HOST']='documents.example.invalid';
 (new App\Http\Controller\CustomerDocumentController())->action();
}
