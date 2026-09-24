<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $viewAs = false;
        public static bool $impersonating = false;
        public static bool $loggedIn = true;
        public static int $loginChecks = 0;
        public static function requireLogin(): void {
            self::$loginChecks++;
            if (!self::$loggedIn) throw new \RuntimeException('login-required');
        }
        public static function requirePermission(string $permission): void {}
        public static function user(): array { return ['id'=>1]; }
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return self::$impersonating; }
    }
}
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO { throw new \RuntimeException('authorized-service-boundary'); }
    }
}
namespace App\Http\Controller { abstract class AbstractController {} }
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class,'App\\')) require __DIR__.'/../app/'.str_replace('\\','/',substr($class,4)).'.php';
    });
    $controllers = ['TenantCompanyContact','TenantAdministration','TenantRegistry','TenantMembership','TenantPermission','TenantAction','OfferScopeSettings','OfferRoleDraft'];
    foreach (['local','production'] as $env) foreach ($controllers as $name) foreach (['GET','POST'] as $method) {
        $_ENV['APP_ENV']=$env; $_SERVER['REQUEST_METHOD']=$method;
        $class='App\\Http\\Controller\\'.$name.'Controller';
        foreach (['','0','false','1'] as $flag) foreach ([[false,false],[true,false],[false,true]] as [$viewAs,$impersonating]) {
            $_ENV['TENANT_PERMISSION_UI']=$flag;
            \App\Auth\Auth::$viewAs=$viewAs; \App\Auth\Auth::$impersonating=$impersonating;
            \App\Auth\Auth::$loginChecks=0; http_response_code(200);
            $expected=$flag!=='1'?404:(($viewAs||$impersonating)?403:200);
            try {
                (new $class())->index();
                if ($expected===200) throw new \LogicException('Enabled controller failed to reach service');
            } catch (\RuntimeException $e) {
                if ($expected!==200 || $e->getMessage()!=='authorized-service-boundary') throw $e;
            }
            if (http_response_code()!==$expected || \App\Auth\Auth::$loginChecks!==($flag==='1'?1:0)) throw new \LogicException($name.' gate failed');
        }
        $_ENV['TENANT_PERMISSION_UI']='1'; \App\Auth\Auth::$loggedIn=false;
        try { (new $class())->index(); throw new \LogicException('Anonymous request passed'); }
        catch (\RuntimeException $e) { if ($e->getMessage()!=='login-required') throw $e; }
        \App\Auth\Auth::$loggedIn=true;
    }
    echo "Tenant administration: production/local, GET/POST, feature switch, login and view-as gates passed.\n";
}
