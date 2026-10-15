<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';
use App\Views\OfferContentRenderer as Content;
use App\Services\OfferSignatureImageVariable as Image;
function twoCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$contactPdo->exec('ALTER TABLE global_text_variables ADD COLUMN label TEXT');
$contactPdo->exec('ALTER TABLE global_text_variables ADD COLUMN description TEXT');
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,1,'processor',0),(10,2,'sales',0)");
$contactPdo->exec("UPDATE wenzel_contacts SET name='Anna Innendienst',function_title='Kundenservice',mobile='+43 664 111 22 33',email='anna@example.test' WHERE id=1");
$contactPdo->exec("UPDATE wenzel_contacts SET name='Berta Kundenbetreuung',function_title='Sales Manager',mobile='+43 664 444 55 66',email='berta@example.test' WHERE id=2");
// Distinct graphics prove role-specific resolution and preserve proportional sizes.
file_put_contents($signatureFixtureDirectory.'/right.svg','<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 15"><path d="M5 10 L30 3 L60 10 L95 3" fill="none" stroke="#333"/></svg>');
$rows=[];
foreach(['unterschrift:60','name','funktion','mobil','email'] as $field) $rows[]='{mandant_innendienst_'.$field.'} | {mandant_aussendienst_'.$field.'}';
$input=implode("\n",$rows);
$html=Content::htmlForPdf($input,textTestOffer(),10,null,null,104);
$check=static function(string $html):void {
 twoCheck(substr_count($html,'width="50.0000%"')===10,'Contact columns not equal / not five rows');
 twoCheck(substr_count($html,'width:60mm')===2,'Both graphics must be 60 mm');
 twoCheck(!str_contains($html,'WC_CONTACT_')&&!str_contains($html,'WC_SIGNATURE_')&&!str_contains($html,'{mandant'),'Internal marker or placeholder exposed');
 twoCheck(strpos($html,'Anna Innendienst')<strpos($html,'Berta Kundenbetreuung'),'Roles swapped');
};$check($html);
$dom=new DOMDocument();@$dom->loadHTML($html);$imgs=$dom->getElementsByTagName('img');
twoCheck($imgs->item(0)->getAttribute('src')!==$imgs->item(1)->getAttribute('src'),'Both roles use the same image');
foreach([true,false] as $separate){
 $blocks=$separate?array_map(static fn($row)=>['type'=>'paragraph','data'=>['text'=>$row]],$rows):[['type'=>'paragraph','data'=>['text'=>implode('<br>',$rows)]]];
 $editor=json_encode(['blocks'=>$blocks]);$check(Content::htmlForPdf($editor,textTestOffer(),10,null,null,104));
}
$formatted=str_replace('{mandant_innendienst_name}','<b>{mandant_innendienst_name}</b>',$input);
$check(Content::htmlForPdf($formatted,textTestOffer(),10,null,null,104));
$neighbor=Content::htmlForPdf("Label | Wert\n".$input."\nAndere | Angaben",textTestOffer(),10,null,null,104);
twoCheck(substr_count($neighbor,'width="25.0000%"')===2&&substr_count($neighbor,'width="50.0000%"')===10,'Adjoining ordinary table layout changed');
$plain=Content::plainForPdf($input,textTestOffer(),10,104);
twoCheck(str_contains($plain,'Anna Innendienst')&&str_contains($plain,'Berta Kundenbetreuung')&&!str_contains($plain,'unterschrift'),'Plain fallback loses values or exposes image tokens');
twoCheck(!preg_match('/^\s*\|\s*$/m',$plain),'Plain fallback leaves an empty graphics separator');
$catalog=App\Services\EditorVariableCatalogService::items('offer-text');
twoCheck(in_array('{mandant_innendienst_unterschrift:60}',array_column($catalog,'token'),true),'Processor image not in variable picker');
$full=$html;
$contactPdo->exec('UPDATE wenzel_contacts SET signature_svg_path=NULL WHERE id=1');
$one=Content::htmlForPdf($input,textTestOffer(),10,null,null,104);
twoCheck(substr_count($one,'<img')===1&&str_contains($one,'Anna Innendienst')&&substr_count($one,'width="50.0000%"')===10,'Missing left image shifts data');
$contactPdo->exec('UPDATE wenzel_contacts SET signature_svg_path=NULL WHERE id=2');
$empty=Content::htmlForPdf($input,textTestOffer(),10,null,null,104);
twoCheck(!str_contains($empty,'<img')&&substr_count($empty,'<tr>')===4,'Both absent graphics must remove only their row');
$single=Content::htmlForPdf('{mandant_innendienst_name}',textTestOffer(),10,null,null,104);
twoCheck($single==='Anna Innendienst','Optional table added to single contact');
foreach(['{mandant_innendienst_unterschrift:0}','{mandant_innendienst_unterschrift:1001}','<a href="{mandant_innendienst_unterschrift:60}">x</a>'] as $bad){
 try{Image::prepare($bad,static fn()=>'');throw new RuntimeException('Invalid processor token accepted');}catch(DomainException){}
}
if($directory=getenv('TWO_CONTACT_ARTIFACTS')){
 if(!is_dir($directory))mkdir($directory,0700,true);
 $native=new App\Pdf\SimplePdf();$nativeTop=20.0;
 $native->positionedParagraph(20,170,$nativeTop,$plain,10,14);
 file_put_contents($directory.'/kontakte-native.pdf',$native->output());
 file_put_contents($directory.'/fixture.json',json_encode(['html'=>$full,'one'=>$one,'empty'=>$empty,'catalog'=>$catalog,'input'=>$input],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
 $pdf=new Mpdf\Mpdf(['tempDir'=>$directory.'/mpdf','margin_left'=>20,'margin_right'=>20]);
 foreach(['Jahresofferte'=>$full,'Tagespreisofferte'=>$full,'Eine Unterschrift fehlt'=>$one,'Beide Unterschriften fehlen'=>$empty] as $title=>$body){
  if($pdf->page>0)$pdf->AddPage();
  $pdf->WriteHTML('<style>body{font:10pt dejavusans;}h1{font-size:15pt;}</style><h1>'.$title.'</h1><p>Synthetischer Prüffall. Vielen Dank für Ihre Anfrage.</p>'.$body.'<p>Nachfolgender Einleitungstext bleibt erhalten.</p>');
 }
 $pdf->Output($directory.'/kontakte.pdf','F');
}
echo "Optional intro contacts: both roles, equal columns, aliases, paragraphs/BR, empty images, picker, fallback and neighboring tables passed\n";
