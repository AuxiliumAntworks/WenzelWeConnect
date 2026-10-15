<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_signature_test.php';
$text=new App\Tenancy\TenantOfferPdfText();
$dual=$combined;
foreach([17=>'Anna Innendienst',18=>'Berta Kundenbetreuung'] as $id=>$name){
 $dual['parties']['internal_contacts'][$id]['tenant_id']=1;
 $dual['parties']['internal_contacts'][$id]['name']=$name;
 $dual['parties']['internal_contacts'][$id]['function_title']=$id===17?'Kundenservice':'Sales Manager';
 $dual['parties']['internal_contacts'][$id]['mobile']=$id===17?'+43 664 111 22 33':'+43 664 444 55 66';
 $dual['parties']['internal_contacts'][$id]['email']=$id===17?'anna@example.invalid':'berta@example.invalid';
}
$rows=[];foreach(['unterschrift:60','name','funktion','mobil','email'] as $field)$rows[]='{mandant_innendienst_'.$field.'} | {mandant_aussendienst_'.$field.'}';
$content=implode("\n",$rows);
foreach([$content,json_encode(['blocks'=>array_map(static fn($row)=>['type'=>'paragraph','data'=>['text'=>$row]],$rows)])] as $input){
 $html=$text->render($input,$dual);
 documentAssert(substr_count($html,'width="50.0000%"')===10&&substr_count($html,'width:60mm')===2,'Captured pair layout lost');
 documentAssert(!str_contains($html,'WC_CONTACT_')&&!str_contains($html,'{mandant'),'Captured marker leak');
 documentAssert(strpos($html,'Anna Innendienst')<strpos($html,'Berta Kundenbetreuung'),'Captured role order changed');
}
foreach(['hash','missing','foreign_offer','foreign_contact','foreign_assignment','external'] as $case){
 $bad=$dual;
 if($case==='hash')$bad['assets']['images']['contacts'][17]['signature']['sha256']='bad';
 if($case==='missing')unset($bad['assets']['images']['contacts'][17]['signature']);
 if($case==='foreign_offer')$bad['content']['offer_contact_assignments'][0]['offer_id']=99;
 if($case==='foreign_contact')$bad['parties']['internal_contacts'][17]['tenant_id']=99;
 if($case==='foreign_assignment')$bad['content']['offer_contact_assignments'][0]['tenant_id']=99;
 if($case==='external'){
  $raw='<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/tracker"/></svg>';
  $bad['assets']['images']['contacts'][17]['signature']=['mime_type'=>'image/svg+xml','content_base64'=>base64_encode($raw),'size'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
 }
 try{$text->render('{mandant_innendienst_unterschrift:60}',$bad);throw new RuntimeException('Invalid processor image accepted: '.$case);}catch(DomainException){}
}
$none=$dual;$none['assets']['images']['contacts'][17]['signature']=null;
documentAssert(substr_count($text->render($content,$none),'<img')===1,'Processor absence selects sales image');
$none['content']['offer_contact_assignments']=[$none['content']['offer_contact_assignments'][1]];
documentAssert($text->render('{mandant_innendienst_unterschrift:60}',$none)==='','Missing processor replaced by sales');
$directory=getenv('TWO_CONTACT_ARTIFACTS');
foreach(['annual','daily'] as $kind){
 foreach(['normal','long','missing','optional-off'] as $case){
  $fixture=$dual;
  $fixture['content']['offer']['template_id']=101;
  $fixture['catalogs']['template'][101]=['id'=>101,'pdf_layout_key'=>$kind,'pdf_cover_intro_mode'=>$kind==='annual'?'separate':'combined'];
  $fixture['content']['offer_block_instances'][0]['content']=$case==='optional-off'?'Einleitung ohne optionale Kontaktgruppe.':"Vielen Dank für Ihre Anfrage.\n".$content."\nNachfolgender Text bleibt erhalten.";
  if($case==='long'){
   foreach([17,18] as $id){
    $fixture['parties']['internal_contacts'][$id]['name']=str_repeat($id===17?'Anna Mustername ':'Berta Beispielname ',5);
    $fixture['parties']['internal_contacts'][$id]['function_title']=str_repeat('Internationale Kundenbetreuung und Logistik ',4);
   }
  }
  if($case==='missing')foreach([17,18] as $id)$fixture['assets']['images']['contacts'][$id]['signature']=null;
  $output=$renderer->render($sign($fixture));
  documentAssert(str_starts_with($output,'%PDF-'),'Real template PDF missing');
  if($directory)file_put_contents($directory.'/'.$kind.'-'.$case.'.pdf',$output);
 }
}
$alias=str_replace('{mandant_','{{wenzel_',$content);$alias=str_replace('}','}}',$alias);
documentAssert(substr_count($text->render($alias,$dual),'width:60mm')===2,'Double braces / historical aliases lost');
documentAssert($guard->calls===0,'Captured processor graphics caused live queries');
echo "Captured optional contacts: annual/daily real PDFs, long names, absence, provenance, tamper rejection, aliases and zero live queries passed\n";
