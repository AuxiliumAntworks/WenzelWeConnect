<?php
declare(strict_types=1);
// Nutzerauftrag 26.11.2026: interner Angebots-Download heißt ANGEBOT-<Nr>_<Unternehmensname>.pdf (alle Mandanten).
// Mailanhang, Kundenlink, Freigabe- und Archiv-PDFs behalten ihre bisherigen Namen.
// Ohne Datenbank, PDF-Engine, Netzwerk oder operative Dateien.
namespace App\Tenancy {
    final class TenantOfferPdfPreparation {
        public static array $stands=[];
        public function __construct(\PDO $pdo,string $root) {}
        public function capture(int $actor,int $tenant,int $offer,string $action):array {return array_shift(self::$stands);}
    }
    final class TenantOfferPdfRenderer {
        public function __construct(string $root) {}
        public function render(array $stand):string {return "%PDF-1.7\nSYNTHETIC\n%%EOF";}
    }
    final class TenantOfferAccess {
        public function __construct(\PDO $pdo) {}
        public function offer(int $actor,int $tenant,int $offer,string $action):array {return ['id'=>$offer];}
    }
}
namespace {
require_once __DIR__.'/../app/Tenancy/PermissionConflict.php';
require_once __DIR__.'/../app/Tenancy/TenantOfferPdfOutput.php';
require_once __DIR__.'/../app/Services/OfferPdfAttachmentService.php';
use App\Services\OfferPdfAttachmentService as S;
$fail=function(string $m):never{fwrite(STDERR,$m."\n");exit(1);};

// 1. Namensbildung
$cases=[
    ['WEL26-01030','voestalpine Turnout Technology Zeltweg GmbH','ANGEBOT-WEL26-01030_voestalpine-Turnout-Technology-Zeltweg-GmbH.pdf'],
    ['WEL26-00001','Müller & Söhne Ges.m.b.H.','ANGEBOT-WEL26-00001_Mueller-Soehne-Ges-m-b-H.pdf'],
    ['GM26-00001','Straße Äpfel Österreich Übersee','ANGEBOT-GM26-00001_Strasse-Aepfel-Oesterreich-Uebersee.pdf'],
    ['WC26-7','Société Générale Logistique s.r.o. Čačak','ANGEBOT-WC26-7_Societe-Generale-Logistique-s-r-o-Cacak.pdf'],
    ['WEL26-2',"  \"A/B\\C\"\r\n: <D>|*?  ",'ANGEBOT-WEL26-2_A-B-C-D.pdf'],
    ['WEL26-3','','ANGEBOT-WEL26-3.pdf'],
    ['WEL26-4','&&& ---','ANGEBOT-WEL26-4.pdf'],
    ['WEL26-5','日本','ANGEBOT-WEL26-5.pdf'],
];
foreach($cases as [$number,$name,$expected]){
    $got=S::downloadFilename(['offer_number'=>$number],$name);
    if($got!==$expected)$fail("Download-Name falsch für '$name': $got (erwartet $expected)");
    if(!preg_match('/^[A-Za-z0-9_-]+\.pdf$/',$got))$fail("Nicht headersicherer Name: $got");
    if(S::filename(['offer_number'=>$number])!=='ANGEBOT-'.$number.'.pdf')$fail('Bisheriger Mail-/Linkname verändert');
}
$long=S::downloadFilename(['offer_number'=>'WEL26-9'],str_repeat('Abcdefghi ',20));
$segment=substr($long,strlen('ANGEBOT-WEL26-9_'),-4);
if(strlen($segment)>80||str_ends_with($segment,'-')||$segment==='')$fail('Längenbegrenzung falsch: '.$long);

// 2. Mandantenpfad: create() liefert zusätzlich download_filename, filename bleibt unverändert
$pdo=new class extends PDO {public function __construct() {}};
$root=sys_get_temp_dir().'/weconnect-dlname-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{
    $stand=['content'=>['offer'=>['id'=>82,'tenant_id'=>3,'offer_number'=>'GM26-00001']],'parties'=>['customer'=>['name'=>'Kunde Österreich GmbH'],'recipient'=>['name'=>'Niederlassung X']],'sha256'=>hash('sha256','s')];
    App\Tenancy\TenantOfferPdfPreparation::$stands=[$stand,$stand];
    $r=(new App\Tenancy\TenantOfferPdfOutput($pdo,$root))->create(11,3,82,'pdf.download');
    if($r['filename']!=='ANGEBOT-GM26-00001.pdf')$fail('Mandantenpfad: filename verändert: '.$r['filename']);
    if(($r['download_filename']??'')!=='ANGEBOT-GM26-00001_Kunde-Oesterreich-GmbH.pdf')$fail('Mandantenpfad: download_filename falsch: '.($r['download_filename']??''));
}finally{foreach(['/storage/tmp/tenant-pdf','/storage/tmp','/storage',''] as $s)if(is_dir($root.$s))rmdir($root.$s);}

// 3. Verwendungsgrenzen im Quelltext
$src=fn(string $f):string=>(string)file_get_contents(dirname(__DIR__).'/'.$f);
$controller=$src('app/Http/Controller/TenantOfferPdfController.php');
if(!str_contains($controller,"(\$download?(\$result['download_filename']??\$result['filename']):\$result['filename'])"))$fail('Mandanten-Download nutzt download_filename nicht nur beim Download');
$legacy=$src('app/Http/Controller/OfferController.php');
if(!preg_match('/function pdfDownload\(\).*?downloadFilename\(\$offerFull, \(string\)\(\$offerFull\[\'customer_name\'\] \?\? \'\'\)\).*?function pdfArchiveDownload/s',$legacy))$fail('Wenzel-Download nutzt downloadFilename nicht');
if(substr_count($legacy,'downloadFilename(')!==1)$fail('downloadFilename im Wenzel-Controller außerhalb des Downloads');
foreach(['app/Tenancy/TenantOfferDelivery.php','app/Tenancy/TenantOfferPublicDownload.php','app/Tenancy/TenantOfferPublicLink.php','app/Tenancy/TenantOfferInternalDelivery.php','app/Tenancy/TenantOfferArchive.php'] as $f)
    if(str_contains($src($f),'downloadFilename')||str_contains($src($f),'download_filename'))$fail("Mail-/Link-/Archivpfad verändert: $f");
echo "Angebots-Download mit Unternehmensname: Namensbildung, Mandanten- und Wenzel-Pfad, unveränderte Mail-/Link-/Archivnamen geprüft.\n";
}
