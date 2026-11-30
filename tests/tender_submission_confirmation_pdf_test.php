<?php
declare(strict_types=1);
// Versandbestätigung (Nutzerentscheidungen 30.11.2026): ohne QR-Code, kompakt – 5 Dokumente auf einer Seite mit
// Kundendokument-Briefpapier und Brief-Rändern (35/45 mm), E-Mail in derselben Zeile nach dem Namen.
require dirname(__DIR__).'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$sheet=static function(string $mark):string{$m=new Mpdf\Mpdf();$m->WriteHTML('<p style="font-size:6pt">'.$mark.'</p>');return $m->Output('','S');};
$documents=[];for($i=1;$i<=5;$i++)$documents[]=['name'=>'AT_Vorlage_Preisabfrage_Thomas_Philipps_ex_Melle_PREISE_'.$i.'.xlsx','version'=>1,'size'=>52940*$i,'sha256'=>hash('sha256','d'.$i)];
$base=['tenant_id'=>1,'tenant_name'=>'Musterfirma GmbH','design'=>App\Tenancy\TenantDesignCatalog::defaults(),'url'=>'https://example.invalid/system/tenders/show?tenant=1&id=317','retroactive'=>true,'created_at'=>'2026-11-30 09:30:00',
    'tender'=>['id'=>317,'title'=>'Frachtpreise Melle > Filialen AUT','submission_deadline'=>'2026-11-27 09:00:00','customer_name'=>'Muster Handels GmbH & Co. KG, Zentralverwaltung'],
    'contact_name'=>'Guido Muster','contact_email'=>'guido.muster@example.invalid','actor_name'=>'Max Bearbeiter','actor_email'=>'max@example.invalid','package_sha256'=>hash('sha256','p'),'has_package'=>true,'documents'=>$documents,
    'letterhead'=>$sheet('FIRST'),'following_letterhead'=>$sheet('FOLLOWING'),
    'margins'=>['first'=>['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>45.0],'following'=>['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>45.0]]];
$cases=['delivery'=>$base+['kind'=>'delivery','reference'=>'WeConnect E-Mail-Versand #12','sent_at'=>'2026-11-27 12:17:57','subject'=>'Ergebnisdokumente: Frachtpreise Melle > Filialen AUT','sender'=>null,'reconciled'=>true,'link'=>['expires_at'=>'2026-12-11 12:17:57','revoked_at'=>null]],
    'manual'=>$base+['kind'=>'submission','reference'=>'Quittung 4711','channel'=>'portal','destination'=>'Lieferantenportal','recorded_at'=>'2026-11-27 12:20:00','sent_at'=>'2026-11-27 12:17:00','link'=>null,'sender'=>null,'subject'=>null,'reconciled'=>false]];
$service=new App\Services\TenderSubmissionConfirmationPdfService();
foreach($cases as $name=>$data){
    [, $html]=App\Views\TenderSubmissionConfirmationPdfRenderer::render($data);
    check(!str_contains($html,'<img')&&!str_contains($html,'QR'),$name.': QR code still rendered');
    check(str_contains($html,'Guido Muster · guido.muster@example.invalid')&&str_contains($html,'Max Bearbeiter · max@example.invalid'),$name.': e-mail not next to name');
    check(!str_contains($html,'>E-Mail<'),$name.': separate e-mail row remains');
    $file=tempnam(sys_get_temp_dir(),'confirm-');file_put_contents($file,$service->create($data));
    $pages=(new Mpdf\Mpdf())->setSourceFile($file);unlink($file);
    check($pages===1,$name.': 5 documents need '.$pages.' pages');
}
// Mehr Inhalt bricht weiterhin sauber auf eine Folgeseite um.
$many=$cases['delivery'];$many['documents']=array_merge(...array_fill(0,6,$documents));
$file=tempnam(sys_get_temp_dir(),'confirm-');file_put_contents($file,$service->create($many));$pages=(new Mpdf\Mpdf())->setSourceFile($file);unlink($file);
check($pages===2,'30 documents should use a following page, got '.$pages);
echo "Confirmation PDF: no QR, e-mail next to name, 5 documents on one page with letter margins, overflow to following page passed.\n";
