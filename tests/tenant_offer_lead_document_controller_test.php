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
    final class TenantOfferLeadDocument {
        public function __construct(\PDO $pdo,string $root) {}
        public function open(int $actor,int $tenant,int $offer,int $id): array {
            $GLOBALS['bound']=[$actor,$tenant,$offer,$id];
            if ($id<1) throw new \DomainException('Bad document ID');
            if ($GLOBALS['scenario']==='denied') throw new \DomainException('Denied detail');
            if ($GLOBALS['scenario']==='conflict') throw new PermissionConflict('Workspace changed');
            if ($GLOBALS['scenario']==='missing') throw new \RuntimeException('Missing file',404);
            $stream=fopen('php://temp','w+b');fwrite($stream,'Synthetic document');rewind($stream);
            return ['stream'=>$stream,'filename'=>'Dokument.pdf','mime'=>'application/pdf','size'=>18];
        }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {}
    final class OfferController { public function leadDocumentDownload(): void { $GLOBALS['fallback']=true; } }
}
namespace {
    $stage=getenv('TENANT_OFFER_LEAD_DOCUMENT_CONTROLLER_PATH');
    require_once is_string($stage)&&$stage!=='' ? $stage : dirname(__DIR__).'/app/Http/Controller/TenantOfferLeadDocumentController.php';
    foreach (['disabled','denied','conflict','missing','viewas','impersonating','bad_id'] as $scenario) {
        $GLOBALS['scenario']=$scenario;$GLOBALS['login_checked']=false;$GLOBALS['module_checked']=false;
        unset($GLOBALS['bound'],$GLOBALS['fallback']);
        $_GET=['offer_id'=>'9','document_id'=>$scenario==='bad_id'?'bad':'11'];http_response_code(200);
        $result=(new App\Http\Controller\TenantOfferLeadDocumentController())->download();
        if ($scenario==='disabled') {
            if (empty($GLOBALS['fallback'])||$GLOBALS['login_checked']) throw new \RuntimeException('Legacy fallback changed');
            continue;
        }
        if (!$GLOBALS['login_checked']||!$GLOBALS['module_checked']) throw new \RuntimeException('Login/module guard missing: '.$scenario);
        if ($scenario==='conflict') {
            if ($result!=='Arbeitsmandant wurde zwischenzeitlich geändert.'||http_response_code()!==409) throw new \RuntimeException('Workspace conflict changed');
        } else {
            if ($result!=='Dokument nicht gefunden.'||http_response_code()!==404||str_contains((string)$result,'Denied detail')) throw new \RuntimeException('Denied document exposed data: '.$scenario);
        }
    }
    $GLOBALS['scenario']='success';$_GET=['offer_id'=>'9','document_id'=>'11','disposition'=>'inline'];http_response_code(200);
    $result=(new App\Http\Controller\TenantOfferLeadDocumentController())->download();
    if ($result!==null||$GLOBALS['bound']!==[2,4,9,11]||http_response_code()!==200) throw new \RuntimeException('Successful document binding changed');
    echo "\nOffer lead document controller: legacy fallback, tenant/actor binding and guarded errors passed.\n";
}
