<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function isSuperadmin(): bool { return false; }
        public static function isSysadmin(?int $userId = null): bool { return false; }
        public static function can(string $permission): bool { return false; }
        public static bool $allowed=true;
        public static bool $loggedIn=true;
        public static array $permissions=[];
        public static function requireLogin(): void { if(!self::$loggedIn){http_response_code(401);throw new \RuntimeException('login-required');} }
        public static function requirePermission(string $permission): void { self::$permissions[]=$permission;if(!self::$allowed){http_response_code(403);throw new \RuntimeException('permission-required');} }
    }
}
namespace App\Http\Controller {
    function redirect(string $url): never { $GLOBALS['statusRequestOutput']['redirect']=$url; \redirect($url); }
    // Capture Location while retaining the real view renderer and global redirect.
    abstract class AbstractController {
        protected function render(string $view,array $data=[]): string { return (new \App\Views\ViewRenderer())->render($view,$data); }
        protected function redirect(string $url,int $status=302): never { $GLOBALS['statusRequestOutput']['redirect']=$url; \redirect($url); }
    }
}
namespace App\Services {
    final class OfferApprovalSchemaService { public static function ensure(\PDO $pdo): void {} public static function ensureStatuses(\PDO $pdo): void {} }
    function redirect(string $url): never { $GLOBALS['statusRequestOutput']['redirect']=$url; \redirect($url); }
    final class OfferContactSchemaService { public static function ensureCustomerDefaults(\PDO $pdo): void {} }
    final class OfferCustomerContactService { public static function ensureSchema(\PDO $pdo): void {} }
    final class OfferFormDataService {
        public function load(\PDO $pdo,int $id,array $offer): array {
            $GLOBALS['statusRequestOutput']['form_boundary_reached']=true;
            throw new \RuntimeException('FORM_BOUNDARY'); // Unrelated full form workflow is covered separately.
        }
    }
}
namespace App\Http {
    function redirect(string $url): never { $GLOBALS['statusRequestOutput']['redirect']=$url; \redirect($url); }
}
namespace {
require __DIR__.'/offer_status_bootstrap.php';
function require_login(): void { App\Auth\Auth::requireLogin(); }
require_once __DIR__.'/offer_module_access_stub.php';
function require_offers_ready(): void {}
function csrf_check(): void { verify_csrf(); }
function current_user_id(): int { return 7; }
function page_start(string $title,string $subtitle=''): void { echo '<h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'; }
function page_end(): void { echo '<footer></footer>'; }
function alert_saved(): void {}
function checked(mixed $value): string { return $value ? ' checked' : ''; }
function wenzel_offer_waiting_approval_status_schema_ensure(PDO $pdo): void {}
function wenzel_offer_approval_schema_ensure(PDO $pdo): void {}
function offer_setting(string $key,string $default=''): string { return $default; }
function wenzel_customer_reminder_days_default(): int { return 3; }
function wenzel_sales_reminder_days_default(): int { return 3; }
function wenzel_admin_list_return_url(mixed $input,array $allowed,string $default): string { return $default; }
function db_table_exists(PDO $pdo,string $table): bool { return (bool)$pdo->query('SHOW TABLES LIKE '.$pdo->quote($table))->fetchColumn(); }
function db_column_exists(string $table,string $column): bool { $pdo=App\Core\Database::pdo();return (bool)$pdo->query('SHOW COLUMNS FROM '.$table.' LIKE '.$pdo->quote($column))->fetchColumn(); }

$request=json_decode((string)file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
$pdo=statusFixture();
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, status TEXT); INSERT INTO users VALUES (7,'active')");
$pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name TEXT); CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER)');
App\Services\OfferStatusSchemaService::seed($pdo);App\Services\OfferRejectionSchemaService::ensure($pdo);
$pdo->exec('ALTER TABLE offers ADD COLUMN updated_by INTEGER');
$pdo->exec("ALTER TABLE offers ADD COLUMN approval_status TEXT DEFAULT 'approved'");
$pdo->exec('CREATE TABLE offer_approvals (offer_id INTEGER,status TEXT)');
$pdo->exec("INSERT INTO offer_approvals VALUES (11,'approved'),(12,'approved')");
if(isset($request['offer'])) {
    foreach($request['offer'] as $column=>$value) {
        if(!in_array($column,['status','sent_at','delivered_at','sent_edit_unlocked_at'],true))throw new RuntimeException('Invalid fixture column');
        $stmt=$pdo->prepare('UPDATE offers SET '.$column.'=:value WHERE id=11');$stmt->execute([':value'=>$value]);
    }
}
if($request['inactive_reason']??false){$pdo->exec('UPDATE offer_rejection_reasons SET is_active=0 WHERE id=1');}
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->failure=$request['failure']??'';$pdo->queries=[];App\Core\Audit::$events=[];
App\Auth\Auth::$allowed=$request['allowed']??true;App\Auth\Auth::$loggedIn=$request['logged_in']??true;
$_GET=$request['get']??[];$_POST=$request['post']??[];$_SESSION=['_csrf'=>'request-token','user_id'=>7];
$_SERVER['REQUEST_METHOD']=$request['method']??'POST';$_SERVER['REQUEST_URI']=$request['path'].($_GET?'?'.http_build_query($_GET):'');
$GLOBALS['statusRequestOutput']=[];
ob_start();
register_shutdown_function(static function()use($pdo):void{
    $out=$GLOBALS['statusRequestOutput'];$out['body']=(string)ob_get_clean();$out['status']=http_response_code()?:200;
    $out['queries']=$pdo->queries;$pdo->failure='';
    $out['offer']=trashOffer($pdo);$out['statuses']=App\Services\OfferStatusService::rows($pdo);$out['reasons']=App\Services\OfferRejectionService::options($pdo,false);
    $out['approvals']=$pdo->query('SELECT * FROM offer_approvals ORDER BY offer_id')->fetchAll();
    $out['colors']=App\Services\OfferStatusColorService::load($pdo);
    $out['audit']=App\Core\Audit::$events;$out['permissions']=App\Auth\Auth::$permissions;
    echo json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
});
try {
    verify_csrf(); // Same early POST verification as the production frontcontroller.
    $router=require dirname(__DIR__,2).'/app/Http/routes.php';
    $GLOBALS['statusRequestOutput']['matched']=$router->dispatch($_SERVER['REQUEST_METHOD'],$request['path']);
}catch(Throwable $e){$GLOBALS['statusRequestOutput']['error']=$e->getMessage();}
}
