<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: {mandant.name} im Mandanten-PDF aus dem erfassten Stand, ohne Live-Lesezugriffe.
require __DIR__.'/tenant_offer_pdf_document_test.php';

use App\Tenancy\{TenantOfferPdfTenantName, TenantOfferPdfText};

// Erfassung: Firmenname der Mandantenzentrale; fehlende Firmendaten ergeben leer statt Fremdwert.
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY,code TEXT,name TEXT)');
$db->exec('CREATE TABLE tenant_company_contacts (tenant_id INTEGER,central_json TEXT,branches_json TEXT,pdf_title TEXT,page_break_mode TEXT,revision INTEGER)');
$db->exec("INSERT INTO app_tenants VALUES (1,'one','Kurzname'),(2,'two','Ohne Firmendaten'),(3,'bad','Defekt')");
$db->prepare("INSERT INTO tenant_company_contacts VALUES (1,?,'[]','Kontakt','none',1)")->execute([json_encode(['company_name'=>'Muster <Logistik> & Co GmbH'])]);
$db->exec("INSERT INTO tenant_company_contacts VALUES (3,'{kaputt','[]','Kontakt','none',1)");
$capture=new TenantOfferPdfTenantName();
documentAssert($capture->capture($db,1)===['tenant_id'=>1,'company_name'=>'Muster <Logistik> & Co GmbH'],'Captured central company name');
documentAssert($capture->capture($db,2)['company_name']==='','Tenant without company data must stay empty');
documentAssert($capture->capture($db,3)['company_name']==='','Broken company data must not block the PDF');
try{$capture->capture($db,0);throw new RuntimeException('Invalid tenant accepted');}catch(DomainException){}

$named=$stand;$named['tenant_name']=$capture->capture($db,1);
$text=new TenantOfferPdfText();
documentAssert($text->render('Bedingungen der {mandant.name} / {{mandant_name}} / {wenzel.name}',$named)==='Bedingungen der '.implode(' / ',array_fill(0,3,'Muster &lt;Logistik&gt; &amp; Co GmbH')),'Plain text replacement (escaped HTML)');
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Es gelten die Bedingungen der <b>{mandant.name}</b>.']]]]);
$html=$text->render($editor,$named);
documentAssert(str_contains($html,'Muster &lt;Logistik&gt; &amp; Co GmbH')&&!str_contains($html,'<Logistik>'),'Editor.js value escaped');

// Fremder Mandant im Stand wird abgewiesen; ältere Stände ohne Erfassung verhalten sich wie bisher.
$foreign=$named;$foreign['tenant_name']['tenant_id']=2;
try{$text->render('{mandant.name}',$foreign);throw new RuntimeException('Foreign tenant name accepted');}catch(DomainException $e){documentAssert(str_contains($e->getMessage(),'Mandantennamenstand'),'Unexpected error: '.$e->getMessage());}
try{$text->render('{mandant.name}',$stand);throw new RuntimeException('Old stand silently resolved');}catch(DomainException $e){documentAssert(str_contains($e->getMessage(),'noch nicht angeschlossen'),'Old stand behaviour changed: '.$e->getMessage());}
documentAssert($text->render('Ohne Variable',$stand)==='Ohne Variable','Texts without the variable unchanged');

// Vollständiges PDF mit Variable im Textbaustein; keine Live-Abfrage beim Rendern.
$before=$guard->calls;
$named['content']['offer_block_instances'][3]['content']='Offert- und Übernahmebedingungen der {mandant.name}.';
$pdf=$renderer->render($sign($named));
documentAssert(str_starts_with($pdf,'%PDF-'),'PDF with tenant name failed');
documentAssert($guard->calls===$before,'Tenant name rendering performed live queries');
echo "tenant_offer_pdf_tenant_name_test: ok\n";
