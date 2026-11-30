<?php
declare(strict_types=1);
// Nutzerentscheidung 30.11.2026 (PDF-Laufzeit, alle Mandanten): Öffnen/Download prüft nach dem Rendern Zugriff und
// gespeicherten Angebotsinhalt statt einer zweiten vollständigen Erfassung; create() (Freigabe, Versand, Status, Archiv)
// bleibt unverändert. Output boundary only: no database, PDF engine, network or operative files.
namespace App\Tenancy {
    final class TenantOfferPdfPreparation {
        public static array $stands=[];
        public static int $calls=0;
        public function __construct(\PDO $pdo,string $root) {}
        public function capture(int $actor,int $tenant,int $offer,string $action):array {self::$calls++;return array_shift(self::$stands);}
        // Wie im echten Stand: nur Zuordnungen mit PDF-Rolle.
        public static function pdfContactAssignments(\PDO $pdo,array $rows):array {return array_values(array_filter($rows,static fn(array $r):bool=>($r['assignment_role']??'')!==''));}
    }
    final class TenantOfferContentSnapshot {
        public static ?array $current=null;
        public static int $calls=0;
        public function __construct(\PDO $pdo) {}
        public function capture(int $tenant,int $offer):array {self::$calls++;return self::$current;}
    }
    final class TenantOfferPdfRenderer {
        public static string $bytes="%PDF-1.7\nSYNTHETIC OPEN RECHECK\n%%EOF";
        public function __construct(string $root) {}
        public function render(array $stand):string {return self::$bytes;}
    }
    final class TenantOfferAccess {
        public static bool $revoked=false;
        public function __construct(\PDO $pdo) {}
        public function offer(int $actor,int $tenant,int $offer,string $action):array {if(self::$revoked)throw new \DomainException('Synthetic permission revocation');return ['id'=>$offer];}
    }
}
namespace {
require_once __DIR__.'/../app/Tenancy/PermissionConflict.php';
require_once __DIR__.'/../app/Tenancy/TenantOfferPdfOutput.php';
require_once __DIR__.'/../app/Services/OfferPdfAttachmentService.php';
use App\Tenancy\{TenantOfferPdfPreparation as Prep,TenantOfferContentSnapshot as Snap,TenantOfferAccess as Access,PermissionConflict};
function recheckAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$pdo=new class extends PDO {public function __construct() {}};
$root=sys_get_temp_dir().'/weconnect-open-recheck-'.bin2hex(random_bytes(8));mkdir($root,0700);
$service=new App\Tenancy\TenantOfferPdfOutput($pdo,$root);
$content=['offer'=>['id'=>82,'tenant_id'=>7,'offer_number'=>'AN26-00166'],'offer_contact_assignments'=>[['contact_id'=>5,'assignment_role'=>'processor']],'offer_block_instances'=>[['id'=>1,'data_json'=>'{}']]];
$stand=['content'=>$content,'parties'=>['customer'=>['name'=>'Muster GmbH']],'sha256'=>hash('sha256','stand')];
// Roh gelesener Inhalt enthält eine Altzuordnung ohne PDF-Rolle, die der PDF-Stand ebenfalls ausfiltert.
$raw=$content;$raw['offer_contact_assignments'][]=['contact_id'=>9,'assignment_role'=>''];
try{
 foreach(['pdf.open','pdf.download'] as $action){
  Prep::$stands=[$stand];Prep::$calls=0;Snap::$current=$raw;Snap::$calls=0;
  $result=$service->open(11,7,82,$action);
  recheckAssert(Prep::$calls===1&&Snap::$calls===1,'Öffnen erfasst den vollständigen Stand erneut');
  Prep::$stands=[$stand,$stand];
  $created=$service->create(11,7,82,$action);
  recheckAssert($result===$created,'Öffnen liefert ein anderes Ergebnis als create()');
 }
 recheckAssert(Prep::$calls===3,'create() erfasst nicht mehr zweimal');
 // Inhalt während der Erzeugung geändert → wie bisher Konflikt.
 Prep::$stands=[$stand];$changed=$raw;$changed['offer_block_instances'][0]['data_json']='{"x":1}';Snap::$current=$changed;
 try{$service->open(11,7,82,'pdf.open');throw new RuntimeException('Geänderter Inhalt akzeptiert');}catch(PermissionConflict $e){recheckAssert(str_contains($e->getMessage(),'Bitte erneut öffnen'),'Konfliktmeldung geändert');}
 // Zugriff nach dem Rendern entzogen → abgelehnt.
 Prep::$stands=[$stand];Snap::$current=$raw;Access::$revoked=true;
 try{$service->open(11,7,82,'pdf.download');throw new RuntimeException('Entzogener Zugriff akzeptiert');}catch(DomainException){}
 Access::$revoked=false;
 // Nur Öffnen/Download.
 foreach(['pdf.send','link.send','internal.send','approval.request','approval.approve'] as $action){
  try{$service->open(11,7,82,$action);throw new RuntimeException('open() für '.$action.' erlaubt');}catch(InvalidArgumentException){}
 }
 // create() erkennt weiterhin Änderungen am vollständigen Stand (z. B. Design), open() nur am Inhalt.
 $designChanged=$stand;$designChanged['sha256']=hash('sha256','design');
 Prep::$stands=[$stand,$designChanged];
 try{$service->create(11,7,82,'pdf.send');throw new RuntimeException('create() ohne vollständige Kontrolle');}catch(PermissionConflict){}
 // Der Controller nutzt open() nur für nicht eingefrorene Angebote.
 $controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenantOfferPdfController.php');
 recheckAssert(str_contains($controller,"\$frozen?\$service->approved(")&&str_contains($controller,":\$service->open("),'Controller nutzt open() nicht wie vorgesehen');
 echo "PDF open/download: content-only recheck, same result as create(), conflict, revoked access, action limit and unchanged create() passed.\n";
}finally{
 foreach(['/storage/tmp/tenant-pdf','/storage/tmp','/storage',''] as $suffix)if(is_dir($root.$suffix))rmdir($root.$suffix);
}
}
