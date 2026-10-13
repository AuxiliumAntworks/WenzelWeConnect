<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';
use App\Services\OfferSignatureImageVariable as Image;
use App\Views\OfferContentRenderer as Content;
function imageCheck(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN label TEXT');
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN description TEXT');
$token='{mandant_aussendienst_unterschrift:120}';
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'sales',0)");
$html=Content::htmlForPdf('Vorher '.$token.' nachher',textTestOffer(),10,null,null,104);
imageCheck(str_contains($html,'width:120mm')&&str_contains($html,'data:image/svg+xml;base64,'),'Missing proportional mm graphic');
imageCheck(!str_contains($html,'Sales signature')&&!str_contains($html,'Mit freundlichen'),'Graphic includes signature text');
imageCheck(strpos($html,'Vorher')<strpos($html,'<img')&&strpos($html,'<img')<strpos($html,'nachher'),'Inline placement changed');
foreach([1,60,120,200] as $width){
 $result=Content::htmlForPdf('{{mandant_aussendienst_unterschrift:'.$width.'}}',textTestOffer(),10,null,null,104);
 imageCheck(str_contains($result,'width:'.$width.'mm'),'Width lost');
}
imageCheck(str_contains(Content::htmlForPdf('{wenzel_aussendienst_unterschrift:60}',textTestOffer(),10,null,null,104),'width:60mm'),'Historical prefix missing');
if($out=getenv('SIGNATURE_IMAGE_FIXTURE'))file_put_contents($out,json_encode(['html'=>$html,'catalog'=>App\Services\EditorVariableCatalogService::items('offer-text')],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$catalog=App\Services\EditorVariableCatalogService::items('offer-text');
imageCheck(in_array($token,array_column($catalog,'token'),true),'Picker missing variable');
$contactPdo->exec("UPDATE wenzel_contacts SET signature_svg_path=NULL WHERE id=2");
foreach([
 $token=>'', "A\n$token\nB"=>"A\nB", "A\r\n$token\r\nB"=>"A\r\nB", "A $token B"=>'A  B',
 '<p>A</p><p><strong>'.$token.'</strong><br></p><p>B</p>'=>'<p>A</p><p>B</p>',
 '<p>A<br>'.$token.'<br>B</p>'=>'<p>A<br>B</p>',
 '<p>A<br>'.$token.'</p>'=>'<p>A</p>',
 '<p>'.$token.'<br>B</p>'=>'<p>B</p>',
 '<p>Label '.$token.'</p>'=>'<p>Label </p>',
 '<table><tr><td>'.$token.'</td><td>B</td></tr></table>'=>'<table><tr><td></td><td>B</td></tr></table>',
 '<p><img src="x">'.$token.'</p>'=>'<p><img src="x"></p>',
] as $input=>$expected){
 [$actual,$images]=Image::prepare($input,static fn()=>'');
 imageCheck($actual===$expected,'Empty output mismatch: '.json_encode([$input,$actual,$expected]));
}
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'A']],['type'=>'paragraph','data'=>['text'=>'<b>'.$token.'</b>']],['type'=>'paragraph','data'=>['text'=>'B']]]]);
$html=Content::htmlForPdf($editor,textTestOffer(),10,null,null,104);
if($out=getenv('SIGNATURE_IMAGE_FIXTURE')){ $fixture=json_decode(file_get_contents($out),true);$fixture['emptyHtml']=$html;file_put_contents($out,json_encode($fixture,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)); }
imageCheck($html==='<p>A</p><p>B</p>','Empty editor paragraph retained: '.$html);
imageCheck(Content::plainForPdf("A\n$token\nB",textTestOffer(),10,104)==="A\nB",'Plain fallback contains variable/empty line');
try{Image::prepare('<a href="'.$token.'">Link</a>',static fn()=>'source');throw new RuntimeException('Attribute placement accepted');}catch(DomainException){}
foreach([0,1001,999999999999999999] as $width){
 try{Image::prepare('{mandant_aussendienst_unterschrift:'.$width.'}',static fn()=>'');throw new RuntimeException('Invalid width accepted');}catch(DomainException){}
}
$mixed=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<img src="x">'.$token]]]]);
[$clean]=Image::prepare($mixed,static fn()=>'');
imageCheck(count(json_decode($clean,true)['blocks'])===1&&str_contains($clean,'<img'),'Neighbor image in editor paragraph removed');
// Missing sales graphic does not select an unrelated processor graphic.
imageCheck(!str_contains(Content::htmlForPdf($token,textTestOffer(),10,null,null,104),'<img'),'Missing sales graphic fell back to another person');
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10");
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,1,'processor',0)");
imageCheck(str_contains(Content::htmlForPdf($token,textTestOffer(),10,null,null,104),'width:120mm'),'Existing no-sales role fallback lost');
// Unrelated templates remain byte-identical and never ask for an image.
[$unchanged,$images]=Image::prepare('<p>Normal &amp; unverändert</p>',static function(){throw new RuntimeException('Unexpected source call');});
imageCheck($unchanged==='<p>Normal &amp; unverändert</p>'&&$images===[],'Unrelated template changed');
echo "signature image variables: widths, inline, optional line cleanup, catalog, fallback passed\n";
