<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $allowed=true,$loggedIn=true;
        public static array $permissions=[];
        public static function requireLogin(): void {if(!self::$loggedIn){http_response_code(401);throw new \RuntimeException('login-required');}}
        public static function requirePermission(string $p): void {self::$permissions[]=$p;if(!self::$allowed){http_response_code(403);throw new \RuntimeException('permission-required');}}
        public static function user(): array {return ['id'=>7];}
        public static function can(string $p): bool {return self::$allowed;}
    }
}
namespace App\Services {
    final class OfferCompanyService {public static function ensureSchema(\PDO $pdo):void {} public static function all(\PDO $pdo,bool $active=true):array{return [];}}
}
namespace App\Http\Controller {
    function redirect(string $url): never {$GLOBALS['foundationOutput']['redirect']=$url;\redirect($url);}
    abstract class AbstractController {
        protected function render(string $view,array $data=[]): string {return (new \App\Views\ViewRenderer())->render($view,$data);}
        protected function redirect(string $url,int $status=302): never {redirect($url);}
    }
}
namespace {
require __DIR__.'/offer_foundation_bootstrap.php';
function require_login():void{App\Auth\Auth::requireLogin();}
require_once __DIR__.'/offer_module_access_stub.php';
function require_offers_ready():void{}
function csrf_check():void{verify_csrf();}
function current_user_id():int{return 7;}
function wenzel_offer_approval_schema_ensure(PDO $pdo):void{}
function page_start(string $title,string $subtitle=''):void{echo '<h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end():void{echo '<footer></footer>';}
function alert_saved():void{}
function checked(mixed $value):string{return $value?' checked':'';}
$input=json_decode((string)file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
$pdo=foundationFixture();
foreach(['name_addition','street','street_addition','zip','city','country_code','email','phone','customer_logo_path']as$column)$pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT');
foreach(['salutation','phone','mobile']as$column)$pdo->exec('ALTER TABLE customer_contacts ADD COLUMN '.$column.' TEXT');
if(isset($input['status'])){$st=$pdo->prepare('UPDATE offers SET status=:status WHERE id=11');$st->execute([':status'=>$input['status']]);}
if($input['existing']??false){App\Services\CooperationSchemaService::ensure($pdo);$pdo->exec("INSERT INTO cooperation_agreements (agreement_number,offer_id,original_offer_number,customer_signatory_name,wenzel_signatory_name,created_at,updated_at) VALUES ('KV26-12345',11,'AN26-00001','Jörg','Ümit',NOW(),NOW())");}
$pdo->failure=$input['failure']??'';$pdo->queries=[];App\Core\Audit::$events=[];
App\Auth\Auth::$allowed=$input['allowed']??true;App\Auth\Auth::$loggedIn=$input['logged_in']??true;
$_GET=$input['get']??[];$_POST=$input['post']??[];$_FILES=[];$_SESSION=['_csrf'=>'request-token','user_id'=>7];
$_SERVER['REQUEST_METHOD']=$input['method']??'GET';$_SERVER['REQUEST_URI']=$input['path'];
$GLOBALS['foundationOutput']=[];ob_start();
register_shutdown_function(static function()use($pdo):void{
 $out=$GLOBALS['foundationOutput'];$out['body']=(string)ob_get_clean();$out['status']=http_response_code()?:200;$out['queries']=$pdo->queries;$pdo->failure='';
 $out['offers']=$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll();
 $out['agreements']=db_table_exists($pdo,'cooperation_agreements')?$pdo->query('SELECT * FROM cooperation_agreements')->fetchAll():[];
 $out['settings']=$pdo->query('SELECT setting_key,setting_value FROM offer_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
 $out['audit']=App\Core\Audit::$events;$out['permissions']=App\Auth\Auth::$permissions;
 echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
});
try{verify_csrf();$router=require __DIR__.'/../../app/Http/routes.php';$GLOBALS['foundationOutput']['matched']=$router->dispatch($_SERVER['REQUEST_METHOD'],$input['path']);}
catch(Throwable $e){$GLOBALS['foundationOutput']['error']=$e->getMessage();}
}
