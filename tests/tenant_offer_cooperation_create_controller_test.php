<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $viewAs = false;
        public static function requireLogin(): void {}
        public static function requirePermission(string $permission): void {
            if ($permission !== 'offers.edit') throw new \RuntimeException('Wrong global permission');
        }
        public static function isViewAsActive(): bool { return self::$viewAs; }
        public static function isImpersonating(): bool { return false; }
        public static function user(): array { return ['id'=>7,'wenzel_contact_id'=>11]; }
    }
}
namespace App\Core { final class Database { public static function pdo(): object { return new \stdClass(); } } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Tenancy {
    final class OfferReadMode { public static bool $enabled=true; public static function enabled(): bool { return self::$enabled; } }
    final class PermissionConflict extends \RuntimeException {}
    final class TenantCustomerRelation {
        public static array $contexts=[];
        public static function context(object $pdo, ?int $tenant=null, ?string $workspace=null): array {
            self::$contexts[]=[$tenant,$workspace];
            if ($tenant !== null && ($tenant !== 2 || $workspace !== 'workspace-current')) throw new PermissionConflict('Mandant gewechselt.');
            return ['actor'=>7,'tenant'=>2,'workspace'=>'workspace-current'];
        }
    }
    final class PermissionFormContext {
        public static function sign(array $data,string $key):array {
            return ['context'=>'signed-payload','signature'=>'signed-signature'];
        }
        public static function verify(string $payload,string $signature,string $key,int $actor):array {
            if ($payload !== 'signed-payload' || $signature !== 'signed-signature') throw new \DomainException('Formular ungültig.');
            return ['type'=>'offer_cooperation_create','actor'=>$actor,'tenant'=>2,'subject'=>12,
                'workspace'=>'workspace-current','expected'=>'offer-version-on-open'];
        }
    }
    final class TenantOfferContentSnapshot {
        public function __construct(object $pdo) {}
        public function fingerprint(int $tenant,int $offer):string { return 'current-offer-version'; }
    }
    final class TenantOfferCooperationPage {
        public static string $state='create';
        public static array $calls=[];
        public function __construct(object $pdo) {}
        public function data(int $actor,int $tenant,int $offer,array $user,array $input=[],bool $isPost=false):array {
            self::$calls[]=[$actor,$tenant,$offer,$input,$isPost];
            if (self::$state==='existing') return ['state'=>'existing','existingAgreement'=>['agreement_number'=>'WKV26-00001']];
            if (self::$state==='unavailable') return ['state'=>'unavailable'];
            $errors=($input['intro_text']??'')==='invalid' ? ['Einleitung fehlt.'] : [];
            return ['state'=>'create','errors'=>$errors,'introText'=>(string)($input['intro_text']??'Vorschlag')];
        }
    }
    final class TenantOfferCooperationCreate {
        public static array $calls=[];
        public function __construct(object $pdo) {}
        public function create(int $actor,int $tenant,int $offer,array $input,?string $ip=null,?string $ua=null,?string $expected=null):string {
            self::$calls[]=[$actor,$tenant,$offer,$input,$expected];
            return 'WKV26-00001';
        }
    }
}
namespace App\Http\Controller {
    final class KvRedirect extends \Error { public function __construct(public string $url){parent::__construct($url);} }
    abstract class AbstractController {
        protected function redirect(string $url,int $status=302):never { throw new KvRedirect($url); }
        protected function render(string $view,array $data=[]):string { return $view.':'.json_encode($data,JSON_UNESCAPED_UNICODE); }
    }
    final class OfferController { public static int $legacy=0; public function cooperationCreate():void { self::$legacy++; } }
}
namespace {
    function e(string $value):string { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
    function csrf_check():void { if (($_POST['_csrf']??'')!=='valid') throw new \RuntimeException('CSRF'); }
    require dirname(__DIR__).'/app/Http/Controller/TenantOfferCooperationCreateController.php';
    $assert=static function(bool $okay,string $message):void { if (!$okay) throw new \RuntimeException($message); };
    $_SESSION=['tenant_permission_form_key'=>str_repeat('a',64)];
    $_SERVER=['REQUEST_METHOD'=>'GET'];$_GET=['tenant'=>'2','offer_id'=>'12'];$_POST=[];
    $controller=new \App\Http\Controller\TenantOfferCooperationCreateController();
    $get=$controller->create();
    $assert(str_contains((string)$get,'offers/tenant-cooperation-create')
        && str_contains((string)$get,'tenant_context')
        && str_contains((string)$get,'signed-signature'), 'GET did not prepare signed existing form');
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['_csrf'=>'valid','offer_id'=>'12','intro_text'=>'Eigene Eingabe',
        'tenant_context'=>'signed-payload','tenant_signature'=>'signed-signature'];
    try { $controller->create(); throw new \RuntimeException('Signed POST did not redirect'); }
    catch (\App\Http\Controller\KvRedirect $redirect) {
        $assert(str_starts_with($redirect->url,'/system/offers/cooperation-pdf?number=WKV26-00001&v='), 'PDF destination changed');
    }
    $calls=\App\Tenancy\TenantOfferCooperationCreate::$calls;
    $assert(count($calls)===1 && $calls[0][0]===7 && $calls[0][1]===2 && $calls[0][2]===12
        && $calls[0][4]==='offer-version-on-open', 'Signed POST lost actor, tenant, offer or original version');
    unset($_POST['tenant_context'],$_POST['tenant_signature']);
    try { $controller->create(); throw new \RuntimeException('Legacy POST did not redirect'); }
    catch (\App\Http\Controller\KvRedirect) {}
    $calls=\App\Tenancy\TenantOfferCooperationCreate::$calls;
    $assert(count($calls)===2 && $calls[1][4]==='current-offer-version', 'Open legacy form was not version-bound at POST');
    $_POST['tenant_context']='forged';$_POST['tenant_signature']='forged';
    http_response_code(200);$bad=$controller->create();
    $assert(http_response_code()===409 && str_contains((string)$bad,'Eigene Eingabe')
        && count(\App\Tenancy\TenantOfferCooperationCreate::$calls)===2, 'Invalid signature lost input or wrote');
    $_POST=['_csrf'=>'valid','offer_id'=>'12','intro_text'=>'invalid'];
    http_response_code(200);$invalid=$controller->create();
    $assert(http_response_code()===422 && str_contains((string)$invalid,'Einleitung fehlt.')
        && count(\App\Tenancy\TenantOfferCooperationCreate::$calls)===2, 'Invalid form reached write service');
    $_POST['intro_text']=['array'];
    http_response_code(200);
    $assert($controller->create()==='Ungültige Formulareingabe.' && http_response_code()===422
        && count(\App\Tenancy\TenantOfferCooperationCreate::$calls)===2,
        'Malformed editor content reached the draft or write service');
    $_POST['intro_text']='Eigene Eingabe';
    $_POST['tenant_context']='signed-payload';$_POST['tenant_signature']='signed-signature';
    \App\Tenancy\TenantCustomerRelation::$contexts=[];
    try {$controller->create();} catch (\App\Http\Controller\KvRedirect) {}
    $assert(\App\Tenancy\TenantCustomerRelation::$contexts[0]===[2,'workspace-current'],
        'Signed form ignored its original tenant/workspace context');
    \App\Tenancy\TenantOfferCooperationPage::$state='existing';
    $assert(str_contains((string)$controller->create(),'offers/tenant-cooperation-existing'), 'Existing state lost');
    \App\Tenancy\TenantOfferCooperationPage::$state='unavailable';
    $assert(str_contains((string)$controller->create(),'offers/tenant-cooperation-unavailable'), 'Unavailable state lost');
    \App\Auth\Auth::$viewAs=true;
    $assert($controller->create()==='Kooperationsanlage ist im Ansichtswechsel gesperrt.' && http_response_code()===403,
        'View-as accessed create form');
    \App\Auth\Auth::$viewAs=false;
    \App\Tenancy\OfferReadMode::$enabled=false;
    $assert($controller->create()===null && \App\Http\Controller\OfferController::$legacy===1,
        'Inactive tenant path changed legacy behavior');
    echo "Tenant KV create controller: signed and legacy forms, current version, CSRF, errors, state and inactive fallback passed.\n";
}
