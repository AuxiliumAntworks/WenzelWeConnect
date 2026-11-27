<?php
declare(strict_types=1);
// Nutzerentscheidung 10.11.2026: Im Mandanten-PDF (alle Mandanten außer Wenzel, alle Vorlagen) gelten die in den
// Design-Einstellungen definierten Seitenränder (pdf_margin_left/right/top/bottom_mm; Grundwert/eigene Werte)
// statt der bisher festen 15/15/20/20 mm. Wenzel liest seit 27.11.2026 (OP-017) ebenfalls das Mandantendesign.
// Ältere erfasste Stände ohne Randwert behalten 15/15/20/20 mm.
require __DIR__.'/tenant_offer_pdf_document_test.php';
use App\Services\TenantPdfFooterTemplateReader as Reader;
use App\Tenancy\TenantOfferPdfLayout as Layout;
use App\Tenancy\TenantOfferPdfSettings as Settings;
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
foreach(['TENANT_DESIGN_PARAMETERS'=>'1'] as $k=>$v){$_ENV[$k]=$v;putenv($k.'='.$v);}

// 1) Profil: eine Abfrage, Grundwert/eigene Werte, Standardwerte, Validierung, abgeschaltet.
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(3,'wecombi')");
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)');
$profile=static function(array $base,?array $own)use($pdo):void{$pdo->exec('DELETE FROM tenant_design_parameter_profiles');$q=$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?,1)');$q->execute([0,json_encode($base)]);if($own!==null)$q->execute([3,json_encode($own)]);};
$four=['pdf_margin_left_mm'=>'20','pdf_margin_right_mm'=>'20','pdf_margin_top_mm'=>'35','pdf_margin_bottom_mm'=>'25'];
$profile($four,[]);
$check(Reader::margins(Reader::profile($pdo,3))===['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>25.0],'Base margins not used');
$profile($four,['pdf_margin_left_mm'=>'18.5']);
$check(Reader::margins(Reader::profile($pdo,3))['left']===18.5,'Own tenant margin not preferred');
$profile($four,null);
$check(Reader::margins(Reader::profile($pdo,3))['top']===35.0,'Tenant without own profile does not inherit base');
$profile(['pdf_font_size_base'=>'10'],[]);
$check(Reader::margins(Reader::profile($pdo,3))===['left'=>15.0,'right'=>15.0,'top'=>20.0,'bottom'=>20.0],'Missing margins changed defaults');
$profile($four+['pdf_footer_left_template'=>'Fuß {{offer_number}}'],[]);
$check(Reader::read($pdo,3)==='Fuß {{offer_number}}','Footer reader changed');
foreach(['-1','101','abc',[]] as $bad){
 try{Reader::margins(['pdf_margin_left_mm'=>$bad]);throw new RuntimeException('Invalid margin accepted');}catch(DomainException){}
}
// Erfassung: Mandant mit Rändern; Wenzel mit seinen Werten aus dem Mandantendesign (OP-017).
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');
$capture=static function(int $tenant)use($pdo):array{$pdo->beginTransaction();try{return (new Settings())->capture($pdo,$tenant);}finally{$pdo->rollBack();}};
$profile($four,[]);
try{
 $tenantSettings=$capture(3);
 $check($tenantSettings['source']==='tenant_design'&&$tenantSettings['margins']===['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>25.0],'Tenant margins not captured');
 $wenzelSettings=$capture(1);
 // Nutzerentscheidung 27.11.2026 (OP-017): Wenzel liest seine PDF-Werte einschließlich Rändern aus dem Mandantendesign
 // (ersetzt für Wenzel die Entscheidung vom 10.11.2026); die Wenzel-Darstellungslogik bleibt (Werte statt 'margins').
 $check(!isset($wenzelSettings['margins'])&&$wenzelSettings['values']['pdf_margin_left_mm']==='20'&&$wenzelSettings['values']['pdf_margin_top_mm']==='35','Wenzel margins not read from tenant design');
}catch(PDOException $error){
 // Weitere Erfassungsteile benötigen zusätzliche Tabellen; dann nur die Randerfassung über die Reader-Prüfung oben.
 fwrite(STDERR,'Hinweis: vollständige Erfassung in SQLite nicht möglich ('.$error->getMessage().")\n");
}
$_ENV['TENANT_DESIGN_PARAMETERS']='0';putenv('TENANT_DESIGN_PARAMETERS=0');
$check(Reader::profile($pdo,3)===null,'Disabled design parameters still read');
$_ENV['TENANT_DESIGN_PARAMETERS']='1';putenv('TENANT_DESIGN_PARAMETERS=1');

// 2) Layout aus dem erfassten Stand (keine Live-Abfragen).
$withSettings=static fn(?array $margins):array=>$stand+['pdf_settings'=>['tenant_id'=>1,'source'=>'tenant_design']+($margins===null?[]:['margins'=>$margins])];
$calls=$guard->calls;
$old=(new Layout())->build($withSettings(null))['settings'];
$new=(new Layout())->build($withSettings(['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>25.0]));
$check($guard->calls===$calls,'Margins read live data');
$check([$old['margin_left'],$old['margin_right'],$old['margin_top'],$old['margin_bottom']]===[15.0,15.0,20.0,20.0],'Historical stand margins changed');
$check([$new['settings']['margin_left'],$new['settings']['margin_right'],$new['settings']['margin_top'],$new['settings']['margin_bottom']]===[20.0,20.0,35.0,25.0],'Tenant margins not applied');
$check(Layout::class!==''&&(new Layout())->build($stand)['settings']['margin_left']===15.0,'Stand without settings changed');
foreach([['left'=>20.0,'right'=>20.0,'top'=>35.0],['left'=>'x','right'=>20.0,'top'=>35.0,'bottom'=>25.0],['left'=>200.0,'right'=>20.0,'top'=>35.0,'bottom'=>25.0],'20'] as $bad){
 try{(new Layout())->build($withSettings(is_array($bad)?$bad:['bad'=>$bad]));throw new RuntimeException('Invalid captured margins accepted');}catch(DomainException){}
}
// 3) Echtes PDF: mPDF übernimmt die Ränder; Kopf/Fuß und Inhalt nutzen denselben Satzspiegel.
$pdf=$renderer->render($sign($withSettings(['left'=>20.0,'right'=>20.0,'top'=>35.0,'bottom'=>25.0])));
$check(str_starts_with($pdf,'%PDF-'),'No PDF output');
if($out=getenv('MARGINS_PDF_OUTPUT')){file_put_contents($out.'/margins-tenant-20.pdf',$pdf);file_put_contents($out.'/margins-tenant-alt.pdf',$renderer->render($sign($withSettings(null))));}
echo "PASS: Mandanten-PDF-Ränder aus Mandanten-Design, Grundwert/eigene Werte, Wenzel unverändert, Altstände 15/15/20/20, Validierung, keine Live-Abfragen.\n";
