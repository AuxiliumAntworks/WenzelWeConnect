<?php
declare(strict_types=1);
// Only the disposable, marker-guarded local fixture; never loads .env or sends real mail.
$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'';$database=getenv('WECONNECT_PORTAL_TEST_DATABASE')?:'';$uid=posix_geteuid();
if(!preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-[a-z0-9_]+$~D',$runtime)||is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'||!preg_match('/^weconnect_offer_workflow_test_[a-f0-9]{12}$/D',$database)){http_response_code(500);exit;}
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data')||(int)$server['socket_only']!==1||$server['events']!=='OFF'){http_response_code(500);exit;}
require dirname(__DIR__,2).'/app/Helpers/helpers.php';
$composer=require dirname(__DIR__,2).'/vendor/autoload.php';$composer->unregister();spl_autoload_register([$composer,'loadClass'],true,false);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
session_save_path(getenv('WECONNECT_PORTAL_HTTP_ROOT'));session_start();
App\Security\Csrf::verifyRequest();
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/angebot'){http_response_code(404);exit;}
$transport=new class($pdo) implements App\Services\MailTransport {
    public function __construct(private PDO $pdo){}
    public function send(App\Services\MailMessage $mail):bool {
        if($this->pdo->inTransaction())throw new RuntimeException('Transport before commit');
        $this->pdo->prepare('INSERT INTO portal_test_mails(recipient,tenant_id,subject) VALUES(?,?,?)')->execute([$mail->to,$mail->tenantId,$mail->subject]);return true;
    }
};
$response=new App\Tenancy\TenantOfferCustomerResponse($pdo,getenv('WECONNECT_PORTAL_HTTP_ROOT'),null,$transport);
echo (new App\Http\Controller\TenantPublicOfferController(responses:$response))->index();
