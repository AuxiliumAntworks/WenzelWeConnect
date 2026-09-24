<?php
declare(strict_types=1);
namespace App\Auth {
    class Auth {
        public static function requireLogin(): void {}
        public static function user(): array { return ['id'=>7]; }
        public static function isViewAsActive(): bool { return false; }
        public static function isImpersonating(): bool { return false; }
    }
}
namespace App\Core {
    class Database { public static function pdo(): mixed { return null; } }
}
namespace App\Tenancy {
    class TenantAdministrationAvailability { public static function enabled(): bool { return true; } }
    class TenantRegistry {
        public static array $saved=[];
        public function __construct(mixed $pdo) {}
        public function authorize(int $actor): void {}
        public function load(int $actor,int $id): array { return ['target'=>['revision'=>0]]; }
        public function save(...$args): int { self::$saved=$args; return 9; }
    }
    class TenantSetupTemplates {
        public function __construct(mixed $pdo) {}
        public function available(int $actor): array { return [['id'=>2,'hash'=>str_repeat('a',64)]]; }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {
        public static array $view=[];
        protected function render(string $name,array $values): string { self::$view=$values;return 'rendered'; }
        protected function redirect(string $url,int $status): void { throw new \RuntimeException('redirect'); }
    }
}
namespace {
    require dirname(__DIR__).'/app/Tenancy/PermissionFormContext.php';
    require dirname(__DIR__).'/app/Tenancy/PermissionConflict.php';
    require dirname(__DIR__).'/app/Http/Controller/TenantRegistryController.php';
    function e(mixed $v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
    function csrf_check(): void { if(($_POST['_csrf']??'')!=='valid') throw new RuntimeException('csrf'); }
    function checkSetup(bool $ok,string $why): void { if(!$ok)throw new RuntimeException($why); }
    $_GET=[];$_POST=[];$_SESSION=[];$_SERVER['REQUEST_METHOD']='GET';
    $controller=new App\Http\Controller\TenantRegistryController();
    $controller->index();$fields=App\Http\Controller\AbstractController::$view['fields'];
    $base=$fields+['_csrf'=>'valid','name'=>'New','code'=>'new','entry_domain'=>'','template'=>'2'];
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$base;
    try { $controller->index();throw new LogicException('No redirect'); } catch(RuntimeException $e) { checkSetup($e->getMessage()==='redirect','Unexpected failure'); }
    checkSetup(App\Tenancy\TenantRegistry::$saved===[7,0,0,'new','New','',2,str_repeat('a',64)],'Selected signed snapshot not passed to creation');
    foreach ([['template'=>'3'],['signature'=>'tampered'],['access_enabled'=>'1'],['template'=>[]],['_csrf'=>'bad']] as $change) {
        App\Tenancy\TenantRegistry::$saved=[];$_POST=array_replace($base,$change);http_response_code(200);
        try { $controller->index(); } catch(RuntimeException $e) { checkSetup($e->getMessage()==='csrf','Unexpected error'); }
        checkSetup(App\Tenancy\TenantRegistry::$saved===[],'Invalid form reached creation');
    }
    $_SERVER['REQUEST_METHOD']='GET';$_GET=['id'=>'9'];$controller->index();
    $fields=App\Http\Controller\AbstractController::$view['fields'];
    $_POST=array_replace($base,$fields);$_SERVER['REQUEST_METHOD']='POST';App\Tenancy\TenantRegistry::$saved=[];
    $controller->index();checkSetup(http_response_code()===403 && App\Tenancy\TenantRegistry::$saved===[],'Existing tenant accepted template injection');
    echo "Tenant template controller: signed selection, CSRF, tampering, unsupported fields and edit boundary passed.\n";
}
