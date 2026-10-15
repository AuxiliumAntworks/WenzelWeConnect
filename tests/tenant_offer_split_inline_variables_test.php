<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_variables_test.php';
$splitStand=$signed;
$splitStand['parties']['internal_contacts'][17]['function_title']='Disposition & Beratung';
$splitStand['parties']['internal_contacts'][17]['email']='processor@example.test';
$split='<small>{mandan</small><small>t_innendienst_funktion}</small><br><small>{mandant_inne</small><small>ndienst_email}</small>';
$whole='<small>{mandant_innendienst_funktion}</small><br><small>{mandant_innendienst_email}</small>';
$document=static fn(string $v):string=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$v]]]],JSON_THROW_ON_ERROR);
$html=$text->render($document($split),$splitStand);
documentAssert($html===$text->render($document($whole),$splitStand),'Captured split variables differ from intact variables');
documentAssert(str_contains($html,'<small>Disposition &amp; Beratung</small><br><small>processor@example.test</small>'),'Captured output/formatting missing');
$unsafe=$splitStand;$unsafe['parties']['internal_contacts'][17]['function_title']='<script>unsafe</script>';
$safe=$text->render($document($split),$unsafe);
documentAssert(!str_contains($safe,'<script>')&&str_contains($safe,'&lt;script&gt;'),'Split variable bypasses escaping');
$foreign=$splitStand;$foreign['parties']['internal_contacts'][17]['tenant_id']=2;
try{$text->render($document($split),$foreign);throw new RuntimeException('Foreign contact accepted');}catch(DomainException){}
documentAssert($guard->calls===0,'Captured split variables performed live reads');
echo "Captured split inline variables: intact-output equivalence, typography, escaping, tenant guard and zero live reads passed.\n";
