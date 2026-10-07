<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_variables_test.php';
$phones=$fixture;
foreach($phones['content']['offer_contact_assignments'] as &$assignment){$assignment['show_on_pdf']=1;$assignment['show_on_offer']=1;}unset($assignment);
$phones['parties']['internal_contacts'][17]['phone']='';
$phones['parties']['internal_contacts'][17]['mobile']='+43 664 987';
$map=$variables->values($phones);
documentAssert($map['user.phone']==='+43 664 987' && $map['user.mobile']==='+43 664 987','Existing offer mobile fallback lost');
$phones['parties']['internal_contacts'][17]['phone']='+43 316 123';
$map=$variables->values($phones);
documentAssert($map['user.phone']==='+43 316 123' && $map['user.mobile']==='+43 664 987','Separate offer phone values wrong');
$html=$text->render('{user.phone} / {{user.mobile}}',$phones);
documentAssert(str_contains($html,'+43 316 123 / +43 664 987'),'Offer PDF text does not resolve aliases');
documentAssert($guard->calls===0,'Phone variables performed live database reads');
echo "Offer phone and mobile variables: passed\n";

$phones['parties']['internal_contacts'][17]['phone']='';
$html=$text->render("Vorher\nTelefon: {user.phone.cl}\nNachher",$phones);
documentAssert(str_contains($html,'Telefon: +43 664 987') && !str_contains($html,'.cl}'),'Clear-line removed populated mobile fallback');
$phones['parties']['internal_contacts'][17]['mobile']='';
$content=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorher']],['type'=>'paragraph','data'=>['text'=>'Mobil: {user.mobile.cl}']],['type'=>'paragraph','data'=>['text'=>'Nachher']]]]);
$html=$text->render($content,$phones);
documentAssert(!str_contains($html,'Mobil:') && str_contains($html,'Nachher') && substr_count($html,'<p')===2,'PDF clear-line paragraph remained');
documentAssert($guard->calls===0,'Clear-line performed live reads');
echo "Offer clear-line output and existing mobile fallback: passed\n";
