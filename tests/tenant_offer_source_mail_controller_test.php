<?php
declare(strict_types=1);

namespace App\Core { final class Database { public static function pdo(): \PDO { return new class extends \PDO { public function __construct() {} }; } } }
namespace App\Auth { final class Auth {
    public static function requireLogin(): void { $GLOBALS['login_checked']=true; }
    public static function isViewAsActive(): bool { return $GLOBALS['scenario']==='viewas'; }
    public static function isImpersonating(): bool { return $GLOBALS['scenario']==='impersonating'; }
} }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void { $GLOBALS['module_checked']=true; } } }
namespace App\Tenancy {
    final class OfferReadMode { public static function enabled(): bool { return $GLOBALS['scenario']!=='disabled'; } }
    final class PermissionConflict extends \RuntimeException {}
    final class TenantCustomerRelation { public static function context(\PDO $pdo): array { return ['actor'=>2,'tenant'=>4]; } }
    final class TenantOfferSourceMail {
        public function __construct(\PDO $pdo, string $root) {}
        public function download(int $actor, int $tenant, int $id): array {
            $GLOBALS['bound']=[$actor,$tenant,$id];
            if ($id < 1) throw new \DomainException('Invalid document ID');
            if ($GLOBALS['scenario']==='denied') throw new \DomainException('Denied detail');
            if ($GLOBALS['scenario']==='conflict') throw new PermissionConflict('Workspace changed');
            if ($GLOBALS['scenario']==='missing') throw new \RuntimeException('Missing file',404);
            return ['filename'=>'Originalmail.eml','binary'=>'Synthetic MIME'];
        }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController { protected function render(string $view,array $data=[]): string { $GLOBALS['rendered']=[$view,$data];return 'ERROR PAGE'; } }
    final class OfferController { public function sourceMailDownload(): void { $GLOBALS['fallback']=true; } }
}
namespace {
    $stage=getenv('TENANT_OFFER_SOURCE_MAIL_CONTROLLER_PATH');
    require_once is_string($stage)&&$stage!=='' ? $stage : dirname(__DIR__).'/app/Http/Controller/TenantOfferSourceMailController.php';
    foreach (['success','disabled','denied','conflict','missing','viewas','impersonating','bad_id'] as $scenario) {
        $GLOBALS['scenario']=$scenario;$GLOBALS['login_checked']=false;$GLOBALS['module_checked']=false;
        unset($GLOBALS['bound'],$GLOBALS['fallback'],$GLOBALS['rendered']);
        $_GET=['id'=>$scenario==='bad_id'?'bad':'11'];http_response_code(200);
        ob_start();$result=(new App\Http\Controller\TenantOfferSourceMailController())->download();$body=ob_get_clean();
        if ($scenario==='disabled') {
            if (empty($GLOBALS['fallback'])||$GLOBALS['login_checked']) throw new \RuntimeException('Legacy fallback changed');
            continue;
        }
        if (!$GLOBALS['login_checked']||!$GLOBALS['module_checked']) throw new \RuntimeException('Login/module guard missing: '.$scenario);
        if ($scenario==='success') {
            if ($body!=='Synthetic MIME'||$result!==null||$GLOBALS['bound']!==[2,4,11]||http_response_code()!==200) throw new \RuntimeException('Successful download changed');
        } elseif ($scenario==='conflict') {
            if ($result!=='ERROR PAGE'||http_response_code()!==409||$GLOBALS['rendered'][0]!=='offers/source-mail-error') throw new \RuntimeException('Workspace conflict changed');
        } else {
            if ($result!=='ERROR PAGE'||http_response_code()!==404||$GLOBALS['rendered'][0]!=='offers/source-mail-error'||str_contains(json_encode($GLOBALS['rendered']), 'Denied detail')) throw new \RuntimeException('Denied download exposed data: '.$scenario);
        }
    }
    echo "Offer source mail controller: legacy fallback, tenant/actor binding, MIME body and guarded errors passed.\n";
}
