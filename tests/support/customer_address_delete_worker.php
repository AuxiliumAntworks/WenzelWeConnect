<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $allowed=true;
        public static function can(string $permission): bool {return self::$allowed && $permission==='customers.edit';}
        public static function requirePermission(string $permission):void {if (!self::can($permission)) throw new \RuntimeException('forbidden');}
    }
}
namespace App\Core {
    final class Audit {
        public static array $events=[];
        public static function change(mixed ...$args):void {self::$events[]=$args;}
    }
    final class ServerErrorMonitor {public static function capture(\Throwable $e):string {return 'TEST-ERROR';}}
}
namespace App\Http\Controller {
    function header(string $value,bool $replace=true,int $code=0):void {$GLOBALS['headers'][]=$value;}
}
namespace {
    require dirname(__DIR__,2).'/app/bootstrap.php';
    function require_login():void {if (!empty($GLOBALS['input']['logged_out'])) throw new RuntimeException('login required');}
    function csrf_check():void {if (($_POST['_csrf'] ?? '')!=='fixture') throw new RuntimeException('csrf');}
    function current_user_id():int {return 7;}
    $input=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT)');
    $pdo->exec("INSERT INTO customer_addresses VALUES(10,1,'Loading')");
    if (!empty($input['linked'])) {$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_address_id INTEGER)');$pdo->exec('INSERT INTO offers VALUES(1,10)');}
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    App\Auth\Auth::$allowed=empty($input['denied']);
    $_SESSION=[];$_POST=$input['post'] ?? [];$_SERVER['REQUEST_METHOD']='POST';
    register_shutdown_function(static function()use($pdo):void {
        echo json_encode(['headers'=>$GLOBALS['headers'] ?? [],'flash'=>$_SESSION['customer_address_delete_flash'] ?? null,'error'=>$GLOBALS['error'] ?? '', 'remaining'=>(int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn(),'audit'=>App\Core\Audit::$events],JSON_THROW_ON_ERROR);
    });
    try {(new App\Http\Controller\CustomerAddressController())->delete();}catch(Throwable $e){$GLOBALS['error']=$e->getMessage();}
}
