<?php
declare(strict_types=1);
// Output boundary only: no database, PDF engine, network or operative files.
namespace App\Tenancy {
    final class TenantOfferPdfPreparation {
        public static array $stands=[];
        public static array $calls=[];
        public function __construct(\PDO $pdo,string $root) {}
        public function capture(int $actor,int $tenant,int $offer,string $action):array {
            self::$calls[]=[$actor,$tenant,$offer,$action];
            return array_shift(self::$stands);
        }
    }
    final class TenantOfferPdfRenderer {
        public static string $bytes="%PDF-1.7\nSYNTHETIC OUTPUT BOUNDARY\n%%EOF";
        public function __construct(string $root) {}
        public function render(array $stand):string {return self::$bytes;}
    }
    final class TenantOfferAccess {
        public static bool $revoked=false;
        public function __construct(\PDO $pdo) {}
        public function offer(int $actor,int $tenant,int $offer,string $action):array {
            if(self::$revoked)throw new \DomainException('Synthetic permission revocation');
            return ['id'=>$offer,'offer_number'=>'MUST-NOT-REPLACE-CAPTURED-NUMBER'];
        }
    }
}
namespace {
require_once __DIR__.'/../app/Tenancy/PermissionConflict.php';
require_once __DIR__.'/../app/Tenancy/TenantOfferPdfOutput.php';
require_once __DIR__.'/../app/Services/OfferPdfAttachmentService.php';
function filenameAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$pdo=new class extends PDO {public function __construct() {}};
$root=sys_get_temp_dir().'/weconnect-filename-'.bin2hex(random_bytes(8));mkdir($root,0700);
$service=new App\Tenancy\TenantOfferPdfOutput($pdo,$root);
$cases=['AN26-00166'=>'ANGEBOT-AN26-00166.pdf','GM_26/17'=>'ANGEBOT-GM_26-17.pdf','A "\r\nB'=>'ANGEBOT-A-r-nB.pdf','ÄÖ / 99'=>'ANGEBOT--99.pdf',''=>'ANGEBOT-.pdf','A.B\\C'=>'ANGEBOT-A-B-C.pdf','0'=>'ANGEBOT-0.pdf'];
// Actual CR/LF, quotes and path separators must retain the old header-safe normalization.
$cases["A\"\r\nB"]='ANGEBOT-A-B.pdf';
try{
 foreach($cases as $number=>$expected)foreach(['pdf.open','pdf.download','internal.send','pdf.send'] as $action){
  $stand=['content'=>['offer'=>['id'=>82,'tenant_id'=>7,'offer_number'=>(string)$number]],'sha256'=>hash('sha256','captured-'.$number)];
  App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand,$stand];
  $result=$service->create(11,7,82,$action);
  filenameAssert($result['filename']===$expected,'Filename differs from existing offer number: '.$action.' / '.(string)$number.' => '.$result['filename']);
  filenameAssert($result['binary']===App\Tenancy\TenantOfferPdfRenderer::$bytes,'PDF bytes changed while naming output');
  filenameAssert($result['content_hash']===hash('sha256',json_encode($stand['content'],JSON_THROW_ON_ERROR)),'Content binding changed');
  filenameAssert(App\Services\OfferPdfAttachmentService::filename($stand['content']['offer'])===$expected,'Mail helper differs from output');
 }
 $changed=$stand;$changed['content']['offer']['offer_number']='NEW';$changed['sha256']=hash('sha256','changed');
 App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand,$changed];
 try{$service->create(11,7,82,'pdf.send');throw new RuntimeException('Changed captured number accepted');}catch(App\Tenancy\PermissionConflict){}
 App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand,$stand];App\Tenancy\TenantOfferAccess::$revoked=true;
 try{$service->create(11,7,82,'internal.send');throw new RuntimeException('Revoked access accepted');}catch(DomainException){}
 echo "PDF filename output: stored offer number, existing normalization, unchanged bytes/hashes, recapture conflict and revoked access passed.\n";
}finally{
 foreach(['/storage/tmp/tenant-pdf','/storage/tmp','/storage',''] as $suffix)if(is_dir($root.$suffix))rmdir($root.$suffix);
}
}
