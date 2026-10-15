<?php
declare(strict_types=1);

namespace App\Tenancy {
    final class TenantOfferPdfPreparation {
        public static array $stands=[];
        public static bool $revoked=false;
        public function __construct(\PDO $pdo,string $root) {}
        public function captureCooperation(int $actor,int $tenant,int $id,string $number=''):array {
            if(self::$revoked)throw new \DomainException('Permission revoked');
            return array_shift(self::$stands);
        }
    }
    final class TenantOfferPdfRenderer {
        public static int $calls=0;
        public function __construct(string $temp) {}
        public function render(array $stand):string {self::$calls++;return "%PDF-1.4\nTENANT\n%%EOF";}
    }
}
namespace App\Services {
    final class CooperationPdfService {
        public static int $calls=0;
        public static function create(\PDO $pdo,array $agreement,?int $actor):array {
            self::$calls++;return ['kooperationsvereinbarung-WKV26-00001.pdf',"%PDF-1.4\nLEGACY\n%%EOF"];
        }
    }
}
namespace {
    require_once __DIR__.'/../app/Tenancy/PermissionConflict.php';
    require_once __DIR__.'/../app/Tenancy/TenantOfferCooperationPdf.php';
    $assert=static function(bool $ok,string $message):void{if(!$ok)throw new \RuntimeException($message);};
    $pdo=new class extends \PDO {public function __construct() {}};
    $root=sys_get_temp_dir().'/wc-kv-output-'.bin2hex(random_bytes(5));mkdir($root,0700);
    $stand=static fn(string $code,string $hash):array=>['offer_id'=>10,
        'pdf_settings'=>['source'=>'wenzel_offer_settings'],
        'cooperation'=>['tenant_code'=>$code,'agreement'=>['agreement_number'=>'WKV26-00001']],
        'sha256'=>$hash];
    try{
        App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand('wenzel','same'),$stand('wenzel','same')];
        $service=new App\Tenancy\TenantOfferCooperationPdf($pdo,$root);
        $result=$service->create(3,1,5);
        $assert(str_contains($result['binary'],'LEGACY')&&App\Services\CooperationPdfService::$calls===1
            && App\Tenancy\TenantOfferPdfRenderer::$calls===0,'Wenzel did not retain legacy renderer');
        $assert($service->authorizedOfferId()===10&&$result['offer_id']===10,'Authorized offer lost');
        App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand('other','same'),$stand('other','same')];
        $result=(new App\Tenancy\TenantOfferCooperationPdf($pdo,$root))->create(3,2,5);
        $assert(str_contains($result['binary'],'TENANT')&&App\Tenancy\TenantOfferPdfRenderer::$calls===1,
            'Other tenant did not use tenant-only renderer');
        App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand('other','before'),$stand('other','after')];
        try{(new App\Tenancy\TenantOfferCooperationPdf($pdo,$root))->create(3,2,5);throw new \RuntimeException('Changed stand accepted');}
        catch(App\Tenancy\PermissionConflict){}
        App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand('other','before')];
        App\Tenancy\TenantOfferPdfPreparation::$revoked=true;
        try{(new App\Tenancy\TenantOfferCooperationPdf($pdo,$root))->create(3,2,5);throw new \RuntimeException('Revoked actor accepted');}
        catch(\DomainException){}
        echo "Tenant KV PDF output: exact Wenzel renderer, tenant-only renderer, recapture conflict and revoked access passed.\n";
    }finally{
        if(is_dir($root.'/storage/tmp/tenant-pdf'))rmdir($root.'/storage/tmp/tenant-pdf');
        if(is_dir($root.'/storage/tmp'))rmdir($root.'/storage/tmp');
        if(is_dir($root.'/storage'))rmdir($root.'/storage');
        rmdir($root);
    }
}
