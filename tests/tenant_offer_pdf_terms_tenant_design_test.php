<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Offert- und Übernahmebedingungen im Mandanten-PDF (außer Wenzel) mit
// Schriftgröße und Listenpunkt aus dem Mandanten-Design (pdf_font_size_offer_terms,
// pdf_terms_list_icon_size_mm; Grundwert/eigene Werte), für alle PDF-Vorlagen.
// Ältere erfasste Stände und Mandanten ohne Wert behalten die bisherige Typografie.
require __DIR__.'/tenant_offer_pdf_document_test.php';
use App\Tenancy\TenantOfferPdfSettings as Settings;
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
foreach(['TENANT_DESIGN_PARAMETERS'=>'1'] as $k=>$v){$_ENV[$k]=$v;putenv($k.'='.$v);}

// 1) Erfassung: eine Abfrage, Grundwert/eigene Werte, Validierung, abgeschaltet = bisheriges Verhalten.
$capture=new ReflectionMethod(Settings::class,'captureTenantTerms');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)');
$profile=static function(array $base,?array $own)use($pdo):void{$pdo->exec('DELETE FROM tenant_design_parameter_profiles');$q=$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?,1)');$q->execute([0,json_encode($base)]);if($own!==null)$q->execute([3,json_encode($own)]);};
$profile(['pdf_font_size_offer_terms'=>'7','pdf_terms_list_icon_size_mm'=>'2','pdf_font_size_base'=>'10'],[]);
$check($capture->invoke(null,$pdo,3)===['terms_typography'=>['font_size_pt'=>'7','list_icon_size_mm'=>'2']],'Base design values not captured');
$profile(['pdf_font_size_offer_terms'=>'7','pdf_terms_list_icon_size_mm'=>'2'],['pdf_font_size_offer_terms'=>'7.5']);
$check($capture->invoke(null,$pdo,3)['terms_typography']===['font_size_pt'=>'7.5','list_icon_size_mm'=>'2'],'Own tenant value not preferred');
$profile(['pdf_font_size_offer_terms'=>'7'],null);
$check($capture->invoke(null,$pdo,3)['terms_typography']===['font_size_pt'=>'7','list_icon_size_mm'=>null],'Tenant without own profile does not inherit base');
$profile(['pdf_font_size_base'=>'10'],[]);
$check($capture->invoke(null,$pdo,3)===[],'Missing design values changed typography');
$profile(['pdf_font_size_offer_terms'=>'30'],[]);
try{$capture->invoke(null,$pdo,3);throw new RuntimeException('Out-of-range design value accepted');}catch(InvalidArgumentException){}
$_ENV['TENANT_DESIGN_PARAMETERS']='0';putenv('TENANT_DESIGN_PARAMETERS=0');
$profile(['pdf_font_size_offer_terms'=>'7'],[]);
$check($capture->invoke(null,$pdo,3)===[],'Disabled design parameters still applied');
$_ENV['TENANT_DESIGN_PARAMETERS']='1';putenv('TENANT_DESIGN_PARAMETERS=1');
$empty=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$check($capture->invoke(null,$empty,3)===[],'Missing profile table broke capture');

// 2) Ausgabe im Mandanten-PDF aus dem erfassten Stand (keine Live-Abfragen).
$terms=json_encode(['blocks'=>[
 ['type'=>'list','data'=>['style'=>'unordered','items'=>[['content'=>'Alle Preise verstehen sich als synthetische Nettopreise.','items'=>[]],['content'=>'Zweite synthetische Bedingung.','items'=>[]]]]],
 ['type'=>'paragraph','data'=>['text'=>'Synthetischer Bedingungsabsatz.']],
]],JSON_UNESCAPED_UNICODE);
$base=$stand;
$base['content']['offer_block_instances'][]=['id'=>8,'offer_id'=>7,'block_code'=>'terms.conditions','title'=>'Offert- und Übernahmebedingungen','content'=>$terms,'data_json'=>'{}','sort_order'=>5];
$base['payment_terms']=['tenant_id'=>1,'offer_id'=>7,'customer_id'=>9,'values'=>['content'=>'Synthetische Zahlungsbedingung: 30 Tage netto.','payment_terms_text'=>'30 Tage netto','invoice_cycle_text'=>'monatlich']];
$block=static function(string $html):string{$start=strpos($html,'Offert- und Übernahmebedingungen');return $start===false?'':substr($html,$start,4000);};
$withSettings=static fn(?array $typography):array=>$base+['pdf_settings'=>['tenant_id'=>1,'source'=>'tenant_design']+($typography===null?[]:['terms_typography'=>$typography])];
$calls=$guard->calls;
$old=$block($composer->compose($withSettings(null))['body_html']);
$new=$block($composer->compose($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2']))['body_html']);
$check($guard->calls===$calls,'Terms typography read live data');
$check($old!==''&&$new!=='','Terms block missing');
$check(!str_contains($old,'offer-terms-block')&&!str_contains($old,'font-size:7.00pt'),'Historical stand typography changed');
$check(str_contains($new,'offer-terms-block')&&str_contains($new,'font-size:7.00pt'),'Tenant terms font not applied');
$check(str_contains($new,'Alle Preise verstehen sich')&&str_contains($new,'Synthetischer Bedingungsabsatz'),'Terms content lost');
$check(Settings::listIconSize($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2']),true)===2.0,'Terms list icon not applied');
$check(Settings::listIconSize($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2']))===3.2,'General list icon changed');
$check(Settings::listIconSize($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>null]),true)===3.2,'Missing icon value changed default');
$check(Settings::termsFontSize($withSettings(['font_size_pt'=>null,'list_icon_size_mm'=>'2']))===null,'Missing font value changed default');
$check(Settings::termsFontSize($stand)===null,'Stand without settings changed');
// Andere Bausteine behalten ihre Schrift.
$notes=$composer->compose($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2']))['body_html'];
$check(str_contains(substr($notes,(int)strpos($notes,'Dieses Dokument enthält'),-1),'Dieses Dokument')&&substr_count($notes,'offer-terms-block')===1,'Other blocks changed to terms typography');
// Manipulierte oder fremde Stände werden abgelehnt.
foreach([['font_size_pt'=>'3','list_icon_size_mm'=>'2'],['font_size_pt'=>7,'list_icon_size_mm'=>'2'],['font_size_pt'=>'7']] as $bad){
 try{Settings::termsFontSize($withSettings($bad));throw new RuntimeException('Invalid captured terms accepted');}catch(DomainException){}
}
$foreign=$withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2']);$foreign['pdf_settings']['tenant_id']=9;
try{Settings::termsFontSize($foreign);throw new RuntimeException('Foreign settings accepted');}catch(DomainException){}
// Echtes PDF mit beiden Ständen.
$pdf=$renderer->render($sign($withSettings(['font_size_pt'=>'7','list_icon_size_mm'=>'2'])));
$check(str_starts_with($pdf,'%PDF-'),'No PDF output');
if($out=getenv('TERMS_PDF_OUTPUT')){file_put_contents($out.'/terms-tenant-7pt.pdf',$pdf);file_put_contents($out.'/terms-tenant-alt.pdf',$renderer->render($sign($withSettings(null))));}
echo "PASS: Mandanten-Bedingungstypografie aus Mandanten-Design, Grundwert/eigene Werte, Altstände unverändert, keine Live-Abfragen.\n";
