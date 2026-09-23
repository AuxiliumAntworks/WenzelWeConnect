<?php
declare(strict_types=1);
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace App\Auth {
    final class Auth {
        public static function isSuperadmin(): bool { return true; }
        public static function isSysadmin(): bool { return true; }
        public static bool $viewAs = false;
        public static bool $impersonating = false;
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return self::$impersonating; }
    }
}
namespace App\Http\Controller {
    final class TenantDesignController { public static function enabled(): bool { return false; } }
    abstract class AbstractController {
        protected function render(string $view, array $data = []): string {
            return json_encode($data['settingsGroups'], JSON_THROW_ON_ERROR);
        }
    }
}
namespace {
    require __DIR__.'/../app/Core/Env.php';
    require __DIR__.'/../app/Tenancy/TenantAdministrationAvailability.php';
    require __DIR__.'/../app/Admin/SettingsNavigationCatalog.php';
    require __DIR__.'/../app/Http/Controller/OfferSettingsController.php';
    function current_user_is_superadmin(): bool { return true; }
    function current_user_is_sysadmin(): bool { return true; }
    foreach ([['local','1',false,false,true], ['production','1',false,false,true], ['production','0',false,false,false], ['production','1',true,false,false], ['production','1',false,true,false], ['production','',false,false,false], ['local','0',false,false,false], ['local','1',true,false,false], ['local','1',false,true,false]] as [$env,$flag,$viewAs,$impersonating,$visible]) {
        $_ENV['APP_ENV'] = $env;
        $_ENV['TENANT_PERMISSION_UI'] = $flag;
        \App\Auth\Auth::$viewAs = $viewAs;
        \App\Auth\Auth::$impersonating = $impersonating;
        $groups = json_decode((new \App\Http\Controller\OfferSettingsController())->index(), true, 512, JSON_THROW_ON_ERROR);
        if (isset($groups['Mandanten & Rechte']) !== $visible) throw new \RuntimeException('Unexpected tenant navigation visibility');
        if (!isset($groups['Grundeinstellungen'], $groups['System'])) throw new \RuntimeException('Existing navigation lost');
        if ($visible) {
            if (array_key_first($groups) !== 'Mandanten & Rechte') throw new \RuntimeException('Tenant navigation must be easy to find');
            $paths = array_column($groups['Mandanten & Rechte'], 0);
            if ($paths !== ['/system/settings/tenant-rights','/system/settings/tenants','/system/settings/tenant-memberships']) throw new \RuntimeException('Missing tenant destination');
        }
    }
    echo "Settings tenant navigation and visibility gates passed.\n";
}
