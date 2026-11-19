<?php
declare(strict_types=1);
// Mandanten-PDF-Weg: Grafiken am Ende des Bausteins „Unternehmen“ werden im Stand erfasst
// (Inhalt + SHA-256) und ohne Live-Lesezugriff gerendert (Nutzerauftrag 12.11.2026).
require __DIR__.'/tenant_offer_pdf_document_test.php';
use App\Services\OfferPdfCompanyGraphics as Graphics;

$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE tenant_company_contacts(tenant_id INTEGER PRIMARY KEY,central_json TEXT,branches_json TEXT)');
$central=['company_name'=>'Grafik & Partner GmbH','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country'=>'Österreich','email'=>'zentrale@example.invalid'];
$db->prepare('INSERT INTO tenant_company_contacts VALUES(1,?,?)')->execute([json_encode($central),'[]']);
$db->prepare('INSERT INTO tenant_company_contacts VALUES(2,?,?)')->execute([json_encode(['company_name'=>'Andere GmbH']),'[]']);
$block=['id'=>10,'offer_id'=>7,'block_code'=>'wenzel.contact_placeholder','title'=>'Firmenkontakt','sort_order'=>10,'structure_parent_id'=>11];
$adapter=new App\Tenancy\TenantOfferPdfCompanyContact();
$read=static function(int $tenant)use($db,$adapter,$block){$db->beginTransaction();try{return $adapter->capture($db,$tenant,['blocks'=>[$block]]);}finally{$db->rollBack();}};

// Ohne Migration 503: keine Grafiken, bisherige Erfassung unverändert.
App\Core\DatabaseSchema::forget($db);
$withoutTable=$read(1);
documentAssert($withoutTable['graphics']===[]&&$withoutTable['central']['company_name']===$central['company_name'],'Capture without graphics table changed');

$db->exec('CREATE TABLE tenant_company_contact_graphics(id INTEGER PRIMARY KEY,tenant_id INTEGER,file_name TEXT,mime_type TEXT,file_size INTEGER,sha256 TEXT,content BLOB,width_percent INTEGER,sort_order INTEGER,created_by INTEGER,created_at TEXT)');
App\Core\DatabaseSchema::forget($db);
$graphicPdf=new Mpdf\Mpdf(['format'=>[150,30],'margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0]);
$graphicPdf->WriteHTML('<div style="border:1mm solid #0a7d3b;height:26mm;font-size:14pt">MANDANT GRAFIK PDF</div>');$pdfBytes=$graphicPdf->Output('','S');
$svgBytes=Graphics::prepareUpload('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><rect width="100" height="20" fill="#dde"/><text x="4" y="14">MANDANT SVG</text></svg>','logo.svg')['bytes'];
$insert=$db->prepare('INSERT INTO tenant_company_contact_graphics(tenant_id,file_name,mime_type,file_size,sha256,content,width_percent,sort_order,created_by) VALUES(?,?,?,?,?,?,?,?,1)');
$insert->execute([1,'zwei.pdf',Graphics::MIME_PDF,strlen($pdfBytes),hash('sha256',$pdfBytes),$pdfBytes,80,2]);
$insert->execute([1,'eins.svg',Graphics::MIME_SVG,strlen($svgBytes),hash('sha256',$svgBytes),$svgBytes,30,1]);
$insert->execute([2,'fremd.svg',Graphics::MIME_SVG,strlen($svgBytes),hash('sha256',$svgBytes),$svgBytes,50,1]);
$captured=$read(1);
documentAssert(count($captured['graphics'])===2&&$captured['graphics'][0]['mime_type']===Graphics::MIME_SVG&&$captured['graphics'][1]['width_percent']===80,'Graphics order/tenant/width not captured');
documentAssert(count($read(2)['graphics'])===1,'Foreign tenant graphics captured');
// Nach der Erfassung geänderte Daten verändern den Stand nicht.
$db->exec("UPDATE tenant_company_contact_graphics SET width_percent=10 WHERE tenant_id=1");
documentAssert($captured['graphics'][1]['width_percent']===80,'Captured graphics changed');
$db->exec("UPDATE tenant_company_contact_graphics SET content=X'00' WHERE tenant_id=1 AND file_name='zwei.pdf'");
try{$read(1);throw new RuntimeException('Corrupted stored graphic accepted');}catch(DomainException){}

$company=$stand;$company['company_contact']=$captured;
$company['content']['offer_block_instances'][]=['id'=>11,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>9,'data_json'=>'{"contact_child_ids":[10]}'];
$company['content']['offer_block_instances'][]=$block;
$company['contact_presentation']=['tenant_id'=>$company['tenant_id'],'offer_id'=>$company['offer_id'],'default'=>['persons'=>[],'booking'=>[],'suppressed'=>['persons'=>true,'booking'=>true]],'blocks'=>[10=>['persons'=>[],'booking'=>[]]]];
$html=$composer->compose($company)['body_html'];
$companyPosition=strpos($html,'Grafik &amp; Partner GmbH');$svgPosition=strpos($html,'width:30%');$pdfPosition=strpos($html,'wc-company-graphic-pdf-'.hash('sha256',$pdfBytes));
documentAssert($companyPosition!==false&&$svgPosition>$companyPosition&&$pdfPosition>$svgPosition&&str_contains($html,'width:80%'),'Graphics missing or not at block end');

$paper=new Mpdf\Mpdf();$paper->WriteHTML('<p style="color:#cccccc">SYNTHETISCHES BRIEFPAPIER</p>');$paperBytes=$paper->Output('','S');
foreach(['plain'=>null,'letterhead'=>$paperBytes] as $case=>$letterhead){
    $variant=$company;
    if($letterhead!==null)$variant['assets']['letterhead']=['mime_type'=>'application/pdf','content_base64'=>base64_encode($letterhead),'size'=>strlen($letterhead),'sha256'=>hash('sha256',$letterhead)];
    $guard->calls=0;$output=$renderer->render($sign($variant));
    documentAssert($guard->calls===0,'Graphics rendering performed live reads: '.$case);
    $check=new Mpdf\Mpdf();$check->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($output));
    documentAssert(str_starts_with($output,'%PDF-'),'No PDF output: '.$case);
    if($path=getenv('TENANT_COMPANY_GRAPHICS_TEST_PDF'))file_put_contents(preg_replace('/\.pdf$/','-'.$case.'.pdf',$path),$output);
}
// Manipulierter Grafikinhalt im (neu signierten) Stand wird abgelehnt.
$bad=$company;$bad['company_contact']['graphics'][1]['content_base64']=base64_encode($pdfBytes.' ');
try{$renderer->render($sign($bad));throw new RuntimeException('Tampered graphic accepted');}catch(DomainException){}
// Ältere Stände ohne Grafikschlüssel bleiben darstellbar und unverändert.
$old=$company;unset($old['company_contact']['graphics']);
$oldHtml=$composer->compose($old)['body_html'];
documentAssert(!str_contains($oldHtml,'wenzel-company-graphic')&&str_contains($oldHtml,'Grafik &amp; Partner GmbH'),'Stand without graphics changed');
documentAssert(str_starts_with($renderer->render($sign($old)),'%PDF-'),'Stand without graphics failed');
echo "Tenant company graphics: tenant-bound capture, order/width, immutable stand, integrity, block-end output, letterhead and zero render reads passed.\n";
