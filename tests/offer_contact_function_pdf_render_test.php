<?php
declare(strict_types=1);
// Ausgabe der angebotsweisen Auswahl „Funktion in der Einleitung/Signatur“ im Wenzel- und Mandantenpfad.
require __DIR__.'/offer_intro_layout_pdf_test.php';
use App\Services\{OfferPdfIntroLayout,OfferPdfIntroduction,OfferContactFunctionPdfService as FunctionPdf,OfferPdfDocumentService};
$selection=static fn(bool $intro,bool $signature):string=>json_encode(['sales'=>1,'processor'=>1,FunctionPdf::KEY=>['intro'=>$intro,'signature'=>$signature]]);
$cover=App\Services\OfferPdfCoverLayout::values(['layout'=>'stacked']);
$contactPdo->exec("UPDATE wenzel_contacts SET name='Max Muster',function_title='Kundenbetreuung Nord',email='max@example.test',phone='+43 3136 000-10' WHERE id=2");
$contactPdo->exec("UPDATE wenzel_contacts SET name='Anna Beispiel',function_title='Leitung Disposition',email='anna@example.test',phone='+43 3136 000-20' WHERE id=1");
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='sales'; INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf) VALUES(10,2,'sales',1)");
$contacts=App\Services\OfferPdfDataService::coverContacts($offer);
[$processor,$sales]=$contacts;
contactRoleAssert(($processor['function_title']??'')==='Leitung Disposition','Fixture processor');

// 1) Wenzel-Pfad Einleitung (getrennte Seite): gruppiert und inline.
foreach(['grouped','inline'] as $contactLayout){
 $layout=OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>$contactLayout]);
 foreach([[true,true],[false,true]] as [$intro,$signature]){
  $o=$offer+['contact_pdf_roles_json'=>null];$o['contact_pdf_roles_json']=$selection($intro,$signature);
  $html=OfferPdfIntroduction::afterCover(['pageBreak'=>'<pagebreak />','introContentHtml'=>'<p>Einleitung</p>','introSeparate'=>true,'introLayout'=>$layout,'coverLayout'=>$cover,
   'offer'=>$o,'documentLabel'=>'Angebot','documentNumber'=>'A-1','salesContact'=>$sales,'processorContact'=>$processor,'processorLines'=>OfferPdfDocumentService::coverContactLines($processor)]);
  contactRoleAssert(str_contains($html,'Anna Beispiel'),$contactLayout.': processor name missing');
  contactRoleAssert(str_contains($html,'Leitung Disposition')===$intro,$contactLayout.': intro function switch ignored ('.($intro?'on':'off').')');
  contactRoleAssert(str_contains($html,'anna@example.test'),$contactLayout.': contact data lost');
 }
}
// Deckblatt-Kontaktzeilen bleiben unverändert (Nutzerentscheidung: nur Einleitung).
$o=$offer;$o['contact_pdf_roles_json']=$selection(false,false);
contactRoleAssert(OfferPdfDocumentService::coverContactLines($processor)===['Anna Beispiel, Leitung Disposition','anna@example.test, +43 3136 000-20'],'Cover lines changed');

// 2) Nativer Fallback der Einleitung.
foreach([true,false] as $intro){
 $pdf=new App\Pdf\SimplePdf();$o=$offer;$o['contact_pdf_roles_json']=$selection($intro,true);
 OfferPdfIntroduction::native($pdf,$o+['offer_number'=>'A-1'],OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>'grouped']),$cover,15,16,OfferPdfDocumentService::coverContactLines($processor),'Einleitung',false,null,'annual',$sales,$processor);
 contactRoleAssert(str_starts_with($pdf->output(),'%PDF-'),'Native intro failed');
}

// 3) Wenzel-Pfad Signatur über Platzhalter.
$o=$offer;
// Platzhalterweg: Die verknüpfte Fixture-Signatur („Author signature“) enthält keine Funktion und bleibt unverändert.
$o['contact_pdf_roles_json']=$selection(true,true);
$withFunction=App\Views\OfferContentRenderer::htmlForPdf('Vielen Dank.'."\n".'{{wenzel_signatur_innendienst}}',$o,10,null,null,null);
$o['contact_pdf_roles_json']=$selection(true,false);
$withoutFunction=App\Views\OfferContentRenderer::htmlForPdf('Vielen Dank.'."\n".'{{wenzel_signatur_innendienst}}',$o,10,null,null,null);
contactRoleAssert(str_contains($withFunction,'offer-signature')&&str_contains($withFunction,'Author signature'),'Legacy signature missing');
contactRoleAssert($withFunction===$withoutFunction,'Signature without function line changed');
// Zeilenlogik der Wenzel-Signatur: gepflegter Text und automatische Kontaktzeilen.
$custom=['id'=>0,'name'=>'Anna Beispiel','function_title'=>'Leitung Disposition','email'=>'anna@example.test','signature_text'=>"Mit freundlichen Grüßen\nAnna Beispiel\nLeitung Disposition\nLeitung Disposition Süd\nanna@example.test"];
$automatic=['id'=>0,'name'=>'Anna Beispiel','function_title'=>'Leitung Disposition','email'=>'anna@example.test','signature_text'=>''];
foreach([true,false] as $signature){
 foreach(['custom'=>$custom,'automatic'=>$automatic] as $kind=>$contact){
  $html=App\Views\OfferSignatureRenderer::textHtml($contact,$signature);
  contactRoleAssert(str_contains($html,'Anna Beispiel')&&str_contains($html,'anna@example.test'),$kind.': signature data lost');
  contactRoleAssert(str_contains($html,'Leitung Disposition<br>')===$signature,$kind.': signature switch ignored ('.($signature?'on':'off').')');
 }
 contactRoleAssert(str_contains(App\Views\OfferSignatureRenderer::textHtml($custom,$signature),'Leitung Disposition Süd'),'Non-matching signature line removed');
}
contactRoleAssert(App\Views\OfferSignatureRenderer::textHtml($custom)===App\Views\OfferSignatureRenderer::textHtml($custom,true),'Default signature changed');
// Performance: Auswahl aus geladener Angebotszeile ohne Abfrage; ohne Signaturplatzhalter wird sie gar nicht gelesen.
$o=$offer;$o['contact_pdf_roles_json']=$selection(false,false);$before=$contactPdo->queryCount;
FunctionPdf::fromOffer($o);contactRoleAssert($contactPdo->queryCount===$before,'Selection read caused queries');
unset($o['contact_pdf_roles_json']);
$before=$contactPdo->queryCount;App\Views\OfferContentRenderer::htmlForPdf('Nur Text ohne Signatur.',$o,10,null,null,null);$withoutColumn=$contactPdo->queryCount-$before;
$o['contact_pdf_roles_json']=null;
$before=$contactPdo->queryCount;App\Views\OfferContentRenderer::htmlForPdf('Nur Text ohne Signatur.',$o,10,null,null,null);
contactRoleAssert($contactPdo->queryCount-$before===$withoutColumn,'Text without signature reads selection');
// E-Mail-/Textvariablen bleiben unverändert (nur PDF).
$o['contact_pdf_roles_json']=$selection(false,false);
contactRoleAssert(in_array('Leitung Disposition',App\Views\OfferSignatureRenderer::displayLines($custom),true)&&in_array('Leitung Disposition',App\Views\OfferSignatureRenderer::displayLines($automatic),true),'Mail signature lines changed');

// 4) Mandantenpfad: Einleitung und Signatur aus dem erfassten Stand, ohne Live-Abfrage.
$intro=OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>'grouped']);
$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=?,pdf_intro_layout_json=? WHERE id=101')->execute([json_encode($cover),json_encode($intro)]);
$o=$offer;$o['template_id']=101;$o['valid_from']='2027-01-01';$o['valid_until']='2027-12-31';
$rows=pdfGenerationTestRows();$r=$rows;$r['blocks'][0]['content']=pdfGenerationTestText('Einleitung');
foreach([[true,true],[false,true],[true,false]] as [$introOn,$signatureOn]){
 $s=$baseStand;$s['content']['offer']=$o+['tenant_id'=>1,'contact_pdf_roles_json'=>$selection($introOn,$signatureOn)];
 $s['catalogs']['template'][101]=['id'=>101,'pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($cover),'pdf_intro_layout_json'=>json_encode($intro)];
 $s['content']['offer_contact_assignments'][]=['offer_id'=>10,'contact_id'=>2,'assignment_role'=>'sales','show_on_pdf'=>1];
 $s['parties']['internal_contacts']=[];
 foreach($contactPdo->query('SELECT * FROM wenzel_contacts WHERE id IN(1,2)')->fetchAll(PDO::FETCH_ASSOC) as $contact)$s['parties']['internal_contacts'][(int)$contact['id']]=array_replace($contact,['signature_user'=>null,'signature_text'=>(int)$contact['id']===1?"Mit freundlichen Grüßen\nAnna Beispiel\nLeitung Disposition\nLeitung Disposition Süd\nanna@example.test":'']);
 $b=$r['blocks'];foreach($b as &$v){$v['config_json']=json_encode($v['config_json']);$v['sort_order']=$v['id'];}unset($v);$s['content']['offer_block_instances']=$b;
 $before=$contactPdo->queryCount;
 $intro_html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 contactRoleAssert($contactPdo->queryCount===$before,'Tenant live reads');
 $introPart=substr($intro_html,(int)strpos($intro_html,'Kontaktperson für dieses Angebot:'),400);
 contactRoleAssert(str_contains($introPart,'Anna Beispiel'),'Tenant intro name missing');
 contactRoleAssert(str_contains($introPart,'Leitung Disposition')===$introOn,'Tenant intro switch ignored');
 $s['assets']['images']['contacts'][1]=['signature'=>null];
 $signatureHtml=(new App\Tenancy\TenantOfferPdfSignature())->render($s,'processor');
 contactRoleAssert(str_contains($signatureHtml,'Anna Beispiel')&&str_contains($signatureHtml,'anna@example.test'),'Tenant signature data lost');
 contactRoleAssert(str_contains($signatureHtml,'Leitung Disposition<br>')===$signatureOn,'Tenant signature switch ignored');
 contactRoleAssert(str_contains($signatureHtml,'Leitung Disposition Süd'),'Tenant non-matching line removed');
}
// 5) Funktions-Variablen im PDF-Text folgen dem Signatur-Schalter (Wenzel und Mandant).
$roleTitle=App\Services\OfferSignatureService::contactValue(App\Services\OfferSignatureService::contactForRole(10,'processor',null),'role_title');
contactRoleAssert($roleTitle!=='','Fixture role title');
$variableText=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Für Rückfragen stehen wir gerne zur Verfügung.']],['type'=>'paragraph','data'=>['text'=>'{mandant_innendienst_name}<br><small>{mandant_innendienst_funktion}</small>']]]],JSON_UNESCAPED_UNICODE);
foreach([true,false] as $signatureOn){
 $o=$offer;$o['contact_pdf_roles_json']=$selection(true,$signatureOn);
 $html=App\Views\OfferContentRenderer::htmlForPdf($variableText,$o,10,null,null,null);
 contactRoleAssert(str_contains($html,'Anna Beispiel'),'Legacy variable name lost');
 contactRoleAssert(str_contains($html,$roleTitle)===$signatureOn,'Legacy function variable ignores switch');
 contactRoleAssert(!str_contains($html,'<small></small>'),'Empty function line left behind');
 $plain=App\Views\OfferContentRenderer::plainForPdf($variableText,$o,10,null);
 contactRoleAssert(str_contains($plain,$roleTitle)===$signatureOn,'Legacy plain function variable ignores switch');
 $ts=$s;$ts['content']['offer']['contact_pdf_roles_json']=$selection(true,$signatureOn);
 $before=$contactPdo->queryCount;
 $tenantHtml=(new App\Tenancy\TenantOfferPdfText())->render($variableText,$ts);
 contactRoleAssert($contactPdo->queryCount===$before,'Tenant variable live reads');
 contactRoleAssert(str_contains($tenantHtml,'Anna Beispiel'),'Tenant variable name lost');
 contactRoleAssert(str_contains($tenantHtml,$roleTitle)===$signatureOn,'Tenant function variable ignores switch');
}
echo "offer_contact_function_pdf_render_test OK\n";
