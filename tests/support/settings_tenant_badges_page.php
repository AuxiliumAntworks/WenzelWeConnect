<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function can(string $permission): bool { return true; }
        public static function isSysadmin(int $id=0): bool { return true; }
        public static function isSuperadmin(int $id=0): bool { return true; }
        public static function isViewAsActive(): bool { return false; }
        public static function isImpersonating(): bool { return false; }
        public static function user(): array { return ['id'=>1,'name'=>'Vorschau']; }
    }
}
namespace App\Core {
    final class Database {
        public static function optionalPdo(): ?\PDO { return null; }
        public static function pdo(): \PDO { throw new \RuntimeException('No database in visual fixture'); }
    }
}
namespace App\Services { final class SalesAssignmentPolicy { public static function canManage():bool { return true; } } }
namespace App\Help { final class HelpService { public static function canView(?array $user=null):bool { return false; } } }
namespace {
    require __DIR__.'/../../app/bootstrap.php';
    $_ENV['TENANT_PERMISSION_UI']='1';
    $_ENV['TENANT_DESIGN_UI']='0';
    $_SERVER['REQUEST_URI']='/system/settings/offers';
    function current_user_is_superadmin(): bool { return true; }
    function page_start(string $title,string $subtitle=''): void {
        echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div></header>';
    }
    function page_end(): void {}
    function alert_saved(): void {}
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '<style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif;--w-header-logo-height:42px}</style>';
    echo '<script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body class="wc-design-system">';
    $preferences=isset($_GET['long'])?[hash('sha256','settings|/system/settings/customer-defaults')=>['label'=>'Unternehmensvorgaben für einen Mandanten mit besonders langem Namen','section'=>'Grundeinstellungen','order'=>4,'hidden'=>0]]:[];
    echo \App\Tenancy\TenantMenuPresentation::withPreview($preferences,static function():string {
        ob_start(); \App\Admin\Layout::nav(\App\Auth\Auth::user(),'/system/settings/offers'); return (string)ob_get_clean();
    });
    $settingsGroups=\App\Tenancy\TenantMenuStructure::apply(['settings'=>['sections'=>\App\Admin\SettingsNavigationCatalog::groups()]],$preferences)['settings']['sections'];
    echo '<main class="uk-container w-container">';
    echo (new \App\Views\ViewRenderer())->render('settings/offers',compact('settingsGroups'));
    echo '</main></body></html>';
}
