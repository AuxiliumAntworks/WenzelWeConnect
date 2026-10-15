<?php
declare(strict_types=1);

namespace App\Core { final class Database { public static function pdo(): \PDO { return new class extends \PDO { public function __construct() {} }; } } }
namespace App\Auth { final class Auth {
    public static function requireLogin(): void { $GLOBALS['login_checked']=true; }
    public static function requirePermission(string $right): void { $GLOBALS['right']=$right; }
    public static function isViewAsActive(): bool { return $GLOBALS['scenario']==='viewas'; }
    public static function isImpersonating(): bool { return $GLOBALS['scenario']==='impersonating'; }
    public static function user(): array { return ['id'=>7]; }
} }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void { $GLOBALS['module_checked']=true; } } }
namespace App\Tenancy {
    final class OfferReadMode { public static function enabled(): bool { return $GLOBALS['scenario']!=='disabled'; } }
    final class TenantContactScope {
        public static function enabled(?\PDO $pdo=null): bool { $GLOBALS['rollout_checked']=true;return $GLOBALS['scenario']!=='no_rollout'; }
        public static function requireAsset(\PDO $pdo,int $actor,int $contact): void {
            $GLOBALS['bound']=[$actor,$contact];
            if ($GLOBALS['scenario']==='foreign' || $GLOBALS['scenario']==='locked') throw new \DomainException('Private tenant');
        }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {}
    final class OfferController { public function contactAsset(): void { $GLOBALS['legacy_called']=true; } }
}
namespace {
    $stage=getenv('TENANT_OFFER_CONTACT_ASSET_CONTROLLER_PATH');
    require_once is_string($stage)&&$stage!=='' ? $stage : dirname(__DIR__).'/app/Http/Controller/TenantOfferContactAssetController.php';
    foreach (['disabled','success','foreign','locked','no_rollout','viewas','impersonating','bad_id','bad_type'] as $scenario) {
        $GLOBALS['scenario']=$scenario;
        foreach(['login_checked','right','module_checked','rollout_checked','bound','legacy_called'] as $key)unset($GLOBALS[$key]);
        $_GET=['id'=>$scenario==='bad_id'?'bad':'12','type'=>$scenario==='bad_type'?'bad':'photo'];http_response_code(200);
        $result=(new App\Http\Controller\TenantOfferContactAssetController())->open();
        if ($result!==null) throw new \RuntimeException('Asset controller response changed');
        if ($scenario==='disabled') {
            if (empty($GLOBALS['legacy_called'])||isset($GLOBALS['login_checked'])) throw new \RuntimeException('Legacy fallback changed');
            continue;
        }
        if (empty($GLOBALS['login_checked'])||$GLOBALS['right']!=='offers.view'||empty($GLOBALS['module_checked'])) throw new \RuntimeException('Shared guards missing: '.$scenario);
        if ($scenario==='success') {
            if (empty($GLOBALS['legacy_called'])||$GLOBALS['bound']!==[7,12]||http_response_code()!==200) throw new \RuntimeException('Contact scope binding changed');
        } elseif (!empty($GLOBALS['legacy_called'])||http_response_code()!==404) throw new \RuntimeException('Asset denial failed: '.$scenario);
    }
    echo "Offer contact asset controller: legacy fallback, contact ownership, rollout and denial passed.\n";
}
