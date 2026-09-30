<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $permissions=[];
        public static function can(string $permission): bool { return in_array($permission,self::$permissions,true); }
        public static function requirePermission(string $permission): void { if(!self::can($permission))throw new \RuntimeException('forbidden:'.$permission); }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {
        protected function render(string $view,array $data=[]): string { return json_encode($data,JSON_THROW_ON_ERROR); }
        protected function redirect(string $url): never { throw new \RuntimeException('redirect:'.$url); }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    function require_login(): void {}
    function csrf_check(): void { if(($_POST['_csrf']??'')!=='synthetic')throw new RuntimeException('csrf'); }
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE customer_types(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $controller=new App\Http\Controller\CustomerTypeSettingsController();
    $check=static function(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); };
    foreach ([['GET',[],[],'forbidden:settings.view'],['POST',['settings.view'],[],'forbidden:settings.edit'],['POST',['settings.view','settings.edit'],[],'csrf']] as [$method,$permissions,$input,$expected]) {
        $_SERVER['REQUEST_METHOD']=$method;App\Auth\Auth::$permissions=$permissions;$_POST=$input;
        try {$controller->index();throw new RuntimeException('Expected rejection');}catch(RuntimeException $e){$check($e->getMessage()===$expected,'Wrong authorization result');}
        $check((int)$pdo->query('SELECT COUNT(*) FROM customer_types')->fetchColumn()===0,'Unauthorized mutation');
    }
    $_SERVER['REQUEST_METHOD']='GET';App\Auth\Auth::$permissions=['settings.view'];
    $data=json_decode($controller->index(),true);
    $check($data['canEdit']===false,'Read-only user must see disabled controls');
    $_SERVER['REQUEST_METHOD']='POST';App\Auth\Auth::$permissions=['settings.view','settings.edit'];
    $_POST=['_csrf'=>'synthetic','name'=>'Verband','sort_order'=>'10','is_active'=>'1'];
    try {$controller->index();throw new RuntimeException('Expected redirect');}catch(RuntimeException $e){$check($e->getMessage()==='redirect:/system/settings/customer-types?saved=1','Valid save redirect');}
    $check((int)$pdo->query('SELECT COUNT(*) FROM customer_types')->fetchColumn()===1,'Valid save persisted');
    $_POST['name']='';
    $data=json_decode($controller->index(),true);
    $check(http_response_code()===422&&$data['error']!==''&&$data['input']['name']==='','Invalid form rerendered with error and input');
    echo "Customer types controller: read/write permissions, CSRF, save and validation passed.\n";
}
