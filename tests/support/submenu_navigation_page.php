<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function can(string $permission):bool{return empty($_GET['restricted']) && ($permission !== 'offers.templates' || empty($_GET['no_settings']));}
        public static function isSysadmin(int $id=0):bool{return empty($_GET['restricted']);}
        public static function isSuperadmin(int $id=0):bool{return empty($_GET['restricted']);}
        public static function user():array{return ['id'=>1,'name'=>'Test User'];}
    }
}
namespace App\Tenancy { final class NewsletterTenantScope { public static function menuTypes():array {return !empty($_GET['newsletter_disabled'])?[]:(!empty($_GET['presentation_only'])?['presentation']:['presentation','newsletter_classic','newsletter_compact','info_mail']);} } }
namespace App\Services { final class SalesAssignmentPolicy { public static function canManage():bool{return empty($_GET['restricted']);} } }
namespace App\Core { final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } } public static function pdo(): \PDO {throw new \RuntimeException('No database in navigation fixture');} } }
namespace App\Help { final class HelpService { public static function canView(?array $user=null):bool{return empty($_GET['restricted']);} } }
namespace {
require __DIR__.'/../../app/bootstrap.php';
function current_user_is_superadmin():bool{return App\Auth\Auth::isSuperadmin();}
parse_str($argv[1]??'',$_GET);$_SERVER['REQUEST_URI']='/system/offers/create';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script><style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif;--w-header-logo-height:42px}</style></head><body class="wc-design-system">';
$render=static function():string { ob_start();
App\Admin\Layout::nav(['id'=>1,'name'=>'Test User'],isset($_GET['user_active']) ? '/system/profile' : (isset($_GET['settings_active']) ? '/system/settings/design' : '/system/offers/create'));
$html = (string)ob_get_clean();
if (isset($_GET['tenant_switch'])) {
    $view = new App\Views\ViewRenderer();
    $tenants = [['id'=>1,'code'=>'wenzel','name'=>'Wenzel Logistics'], ['id'=>2,'code'=>'globalmind','name'=>'Globalmind']];
    $switch = $view->render('tenancy/workspace-switch', ['state'=>['current'=>$tenants[0],'available'=>$tenants,'revision'=>'fixture'], 'forms'=>[1=>[],2=>[]], 'actor'=>1]);
    $html = '<link rel="stylesheet" href="/assets/admin/tenant-workspace.css">' . str_replace($view->render('tenancy/workspace-preview'), $switch, $html);
}
return $html; };
if(isset($_GET['menu_preview'])) {
    $values=[hash('sha256','customers|/system/customer-contacts')=>['hidden'=>1],hash('sha256','offers|/system/offers?scope=mine')=>['label'=>'Mandantenangebote','section'=>'Meine Arbeit','order'=>0]];
    echo App\Tenancy\TenantMenuPresentation::withPreview($values,$render);
} else { echo $render(); }

echo '<main class="uk-container w-container"><h1>Angebot anlegen</h1><label for="draft">Ungespeicherte Eingabe</label><input class="uk-input" id="draft" value="Entwurf erhalten">';
if (isset($_GET['workspace'])) {
    echo (new App\Views\ViewRenderer())->render('workspace/shell', ['tenant'=>1, 'workspace'=>'test-workspace', 'version'=>'test']);
}
echo '</main></body></html>';
}
