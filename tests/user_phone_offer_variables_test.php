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
