<?php
declare(strict_types=1);

namespace App\Core { final class Database { public static function pdo(): \PDO { return new class extends \PDO { public function __construct() {} }; } } }
namespace App\Auth { final class Auth {
    public static function requireLogin(): void { $GLOBALS['login_checked']=true; }
    public static function requirePermission(string $name): void { $GLOBALS['permission_checked']=$name; }
    public static function isViewAsActive(): bool { return $GLOBALS['scenario']==='viewas'; }
    public static function isImpersonating(): bool { return $GLOBALS['scenario']==='impersonating'; }
} }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void { $GLOBALS['module_checked']=true; } } }
namespace App\Services { final class LeadResponsibleNotificationService {
    public static function notify(\PDO $pdo,int $lead,int $actor,string $message): void {
        $GLOBALS['notification']=[$lead,$actor,$message];
        if ($GLOBALS['scenario']==='notification_failure') throw new \RuntimeException('Synthetic notification failure');
    }
} }
namespace App\Tenancy {
    final class OfferReadMode { public static function enabled(): bool { return $GLOBALS['scenario']!=='disabled'; } }
    final class PermissionConflict extends \RuntimeException {}
    final class TenantCustomerRelation {
        public static function context(\PDO $pdo): array {
            if ($GLOBALS['scenario']==='conflict') throw new PermissionConflict('Workspace changed');
            return ['actor'=>2,'tenant'=>4];
        }
    }
    final class TenantOfferRelatedDocumentDelete {
        public function __construct(\PDO $pdo,string $root) {}
        public function delete(int $actor,int $tenant,int $offer,int $document,string $source,?string $ip,?string $agent): array {
            $GLOBALS['bound']=[$actor,$tenant,$offer,$document,$source];
            if ($GLOBALS['scenario']==='denied') throw new \DomainException('Private denial detail');
            return ['lead_id'=>$source==='lead_document'?7:0,'document_name'=>'Original.pdf','file_deleted'=>true];
        }
    }
}
namespace App\Http\Controller {
    final class RedirectCaptured extends \RuntimeException {}
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302): never {
            $GLOBALS['redirect']=$url; throw new RedirectCaptured();
        }
    }
    final class OfferController { public function relatedDocumentDelete(): void { $GLOBALS['fallback']=true; } }
}
namespace {
    function csrf_check(): void { $GLOBALS['csrf_checked']=true; }
    $stage=getenv('TENANT_OFFER_RELATED_DOCUMENT_DELETE_CONTROLLER_PATH');
    require_once is_string($stage)&&$stage!=='' ? $stage : dirname(__DIR__).'/app/Http/Controller/TenantOfferRelatedDocumentDeleteController.php';
    foreach (['disabled','success','customer','denied','conflict','viewas','impersonating','notification_failure'] as $scenario) {
        $GLOBALS['scenario']=$scenario;
        unset($GLOBALS['login_checked'],$GLOBALS['permission_checked'],$GLOBALS['module_checked'],
            $GLOBALS['csrf_checked'],$GLOBALS['fallback'],$GLOBALS['bound'],$GLOBALS['notification'],$GLOBALS['redirect']);
        $_POST=['offer_id'=>'9','document_id'=>'11','document_source'=>$scenario==='customer'?'customer_document':'lead_document'];
        try {(new App\Http\Controller\TenantOfferRelatedDocumentDeleteController())->delete();}
        catch (App\Http\Controller\RedirectCaptured) {}
        if ($scenario==='disabled') {
            if (empty($GLOBALS['fallback']) || isset($GLOBALS['login_checked'])) throw new \RuntimeException('Legacy fallback changed');
            continue;
        }
        if (empty($GLOBALS['login_checked']) || $GLOBALS['permission_checked']!=='offers.edit'
            || empty($GLOBALS['module_checked']) || empty($GLOBALS['csrf_checked'])) throw new \RuntimeException('Missing request guard: '.$scenario);
        $redirect=(string)($GLOBALS['redirect']??'');
        if (in_array($scenario,['denied','conflict','viewas','impersonating'],true)) {
            if (!str_contains($redirect,'related_document_error=') || str_contains($redirect,'Private denial detail')
                || isset($GLOBALS['notification'])) throw new \RuntimeException('Denied result or notification leaked: '.$scenario);
        } else {
            if ($GLOBALS['bound']!==[2,4,9,11,$_POST['document_source']]
                || $redirect!=='/system/offers/documents?tenant=4&id=9&related_document_deleted=1') {
                throw new \RuntimeException('Success binding/redirect changed: '.$scenario);
            }
            if ($scenario==='customer' ? isset($GLOBALS['notification']) : $GLOBALS['notification']!==[7,2,'Dokument gelöscht: Original.pdf']) {
                throw new \RuntimeException('Lead notification sequence changed: '.$scenario);
            }
        }
    }
    echo "Offer related document delete controller: legacy fallback, guards, redirects and lead notification passed.\n";
}
