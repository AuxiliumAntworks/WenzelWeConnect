<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$svg=App\Services\SvgSanitizer::sanitize('<svg xmlns="http://www.w3.org/2000/svg" width="240" height="60" viewBox="0 0 240 60"><path d="M10 45 L35 10 L30 45 L60 20 L55 40 L110 30 L150 40 L220 15" fill="none" stroke="#16395b" stroke-width="2"/></svg>');
$signed=$stand;
$signed['parties']['internal_contacts']=[17=>['id'=>17,'name'=>'Testperson','signature_user'=>null,'signature_text'=>"Mit freundlichen Grüßen\nTestperson & Team\nSynthetische Funktion\ntest@example.invalid",'signature_height_mm'=>12,'signature_offset_y_mm'=>3]];
$signed['content']['offer_contact_assignments']=[['offer_id'=>7,'contact_id'=>17,'assignment_role'=>'processor','show_on_pdf'=>0]];
$signed['assets']['images']['contacts']=[17=>['signature'=>['mime_type'=>'image/svg+xml','size'=>strlen($svg),'sha256'=>hash('sha256',$svg),'content_base64'=>base64_encode($svg)]]];
$signed['content']['offer_block_instances'][0]['content']="Vielen Dank für Ihre Anfrage.\n{wenzel.signatur.innendienst}";
$service=new App\Tenancy\TenantOfferPdfSignature();$html=$service->render($signed,'processor');
documentAssert(str_contains($html,'Testperson &amp; Team')&&str_contains($html,'data:image/svg+xml;base64,')&&str_contains($html,'height:12.00mm'),'Signature text/graphic lost');
documentAssert(substr_count($html,'Mit freundlichen Grüßen')===1,'Duplicate greeting');
documentAssert($service->render($signed,'sales')===$html,'Explicit processor fallback lost');
$rich=new App\Tenancy\TenantOfferPdfRichText();
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorher']],['type'=>'paragraph','data'=>['text'=>'{{wenzel_signature_processor}}']],['type'=>'paragraph','data'=>['text'=>'Nachher']]]]);
$rendered=$rich->render($editor,$signed);
$tableSignature=json_encode(['blocks'=>[
 ['type'=>'paragraph','data'=>['text'=>'A | B']],
 ['type'=>'paragraph','data'=>['text'=>'C | D']],
 ['type'=>'paragraph','data'=>['text'=>'{{wenzel_signature_processor}}']],
 ['type'=>'paragraph','data'=>['text'=>'E | F | G']],
]]);
$tableSignatureHtml=$rich->render($tableSignature,$signed);
$capturedText=new App\Tenancy\TenantOfferPdfText();
$beforeTable=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'A | B']],['type'=>'paragraph','data'=>['text'=>'C | D']]]]);
$afterTable=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'E | F | G']]]]);
documentAssert($tableSignatureHtml===$capturedText->render($beforeTable,$signed).$service->render($signed,'processor').$capturedText->render($afterTable,$signed),'Mini tables merged across or displaced a captured signature');
documentAssert(strpos($rendered,'Vorher')<strpos($rendered,'offer-signature')&&strpos($rendered,'offer-signature')<strpos($rendered,'Nachher'),'Editor signature order');
$pdf=$renderer->render($sign($signed));documentAssert(str_starts_with($pdf,'%PDF-'),'Signature PDF failed');
foreach(['missing_contact','missing_text','missing_image','bad_image','foreign_offer','inline','active_svg'] as $case){
 $bad=$signed;
 if($case==='missing_contact')$bad['content']['offer_contact_assignments']=[];
 if($case==='missing_text')unset($bad['parties']['internal_contacts'][17]['signature_text']);
 if($case==='missing_image')unset($bad['assets']['images']['contacts'][17]);
 if($case==='bad_image')$bad['assets']['images']['contacts'][17]['signature']['sha256']='bad';
 if($case==='foreign_offer')$bad['content']['offer_contact_assignments'][0]['offer_id']=8;
 if($case==='inline')$bad['content']['offer_block_instances'][0]['content']='Vorher {wenzel.signatur.innendienst} nachher';
 if($case==='active_svg'){$raw='<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';$bad['assets']['images']['contacts'][17]['signature']=['mime_type'=>'image/svg+xml','size'=>strlen($raw),'sha256'=>hash('sha256',$raw),'content_base64'=>base64_encode($raw)];}
 try{$renderer->render($sign($bad));throw new RuntimeException('Bad signature accepted: '.$case);}catch(DomainException){}
}
$without=$signed;$without['assets']['images']['contacts'][17]['signature']=null;
documentAssert(!str_contains($service->render($without,'processor'),'data:image'),'Absent optional graphic became an image');
documentAssert($guard->calls===0,'Signature caused live queries');
if($path=getenv('TENANT_SIGNATURE_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured role signatures: explicit assignments, hidden contact block, fallback, text escaping, SVG integrity, Editor paragraphs and zero reads passed.\n";
$combined=$signed;$combined['content']['offer_contact_assignments'][0]['show_on_pdf']=1;
$combined['parties']['internal_contacts'][17]['signature_user']=['user_id'=>41,'tenant_id'=>1,'contact_id'=>17,'text'=>"Verknüpfter Benutzer\nInnendienst"];
$combined['parties']['internal_contacts'][18]=['id'=>18,'name'=>'Zweiter Kontakt','signature_text'=>"Kundenbetreuer\nZweite Testperson",'signature_user'=>null,'signature_height_mm'=>7,'signature_offset_y_mm'=>1];
$combined['content']['offer_contact_assignments'][]=['offer_id'=>7,'contact_id'=>18,'assignment_role'=>'sales','show_on_pdf'=>1];
$combined['assets']['images']['contacts'][18]=$signed['assets']['images']['contacts'][17];
$combined['content']['offer_block_instances'][0]['content']="Vielen Dank.\n{wenzel.signature}";
$combinedHtml=$service->render($combined,'combined');
documentAssert(str_contains($combinedHtml,'Verknüpfter Benutzer')&&!str_contains($combinedHtml,'Testperson &amp; Team'),'Linked user precedence lost');
documentAssert(substr_count($combinedHtml,'Mit freundlichen Grüßen')===1&&str_contains($combinedHtml,'offer-signature-two-layer')&&str_contains($combinedHtml,'height:7.00mm'),'Combined signature layout lost');
$combinedPdf=$renderer->render($sign($combined));
$dedup=$combined;$dedup['content']['offer_contact_assignments'][1]['contact_id']=17;
documentAssert(substr_count($service->render($dedup,'combined'),'Verknüpfter Benutzer')===1,'Contact printed twice');
$hidden=$combined;$hidden['content']['offer_contact_assignments'][1]['show_on_pdf']=0;
documentAssert(!str_contains($service->render($hidden,'combined'),'Zweite Testperson'),'Hidden combined contact printed');
$bad=$combined;$bad['parties']['internal_contacts'][17]['signature_user']['tenant_id']=2;
try{$service->render($bad,'combined');throw new RuntimeException('Foreign user signature accepted');}catch(DomainException){}
// 27.11.2026 (Nutzerentscheidung „Verfasser, nur lesend“): Ohne Innendienst-Zuordnung nutzt die Innendienst-Signatur den in
// der Vorbereitung erfassten Verfasser; ohne erfassten Verfasser bleibt der Abbruch, ein nicht erfasster Kontakt wird abgelehnt.
$author=$signed;$author['content']['offer_contact_assignments']=[];$author['signature_author_contact_id']=17;
documentAssert($service->render($author,'processor')===$html,'Read-only author fallback differs from processor signature');
documentAssert($service->render($author,'sales')===$html,'Sales signature lost author fallback');
$noAuthor=$author;unset($noAuthor['signature_author_contact_id']);
try{$service->render($noAuthor,'processor');throw new RuntimeException('Signature without contact accepted');}catch(DomainException){}
$foreignAuthor=$author;$foreignAuthor['signature_author_contact_id']=999;
try{$service->render($foreignAuthor,'processor');throw new RuntimeException('Uncaptured author accepted');}catch(DomainException){}
documentAssert($guard->calls===0,'Combined signature performed live reads');
if($path=getenv('TENANT_SIGNATURE_TEST_PDF'))file_put_contents($path,$combinedPdf);
echo "Combined signatures: linked-user precedence, visibility, deduplication, shared graphic baseline and foreign provenance rejection passed.\n";
