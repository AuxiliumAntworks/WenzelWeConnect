<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$views=new App\Views\ViewRenderer();
foreach([1,'1',true] as $flag){
    $html=$views->render('customer-contacts/primary-badge',['contact'=>['is_primary'=>$flag]]);
    if(!str_contains($html,'Hauptkontakt') || !str_contains($html,'w-contact-role'))throw new RuntimeException('Primary contact badge missing');
    if(str_contains($html,'<form') || str_contains($html,'<button'))throw new RuntimeException('Badge must only display existing state');
}
foreach([[],['is_primary'=>0],['is_primary'=>'0'],['is_primary'=>null]] as $contact){
    if(trim($views->render('customer-contacts/primary-badge',compact('contact')))!=='')throw new RuntimeException('Regular contact incorrectly marked');
}
$view=file_get_contents(__DIR__.'/../app/Views/customers/show.php');
if(!str_contains($view,"render('customer-contacts/primary-badge', ['contact'=>\$r])") || !str_contains($view,"'</strong>'.\$primaryContactBadge."))throw new RuntimeException('Customer list must show badge alongside each contact name');
$offerView=file_get_contents(__DIR__.'/../app/Views/offers/show.php');
if(!str_contains($offerView,'>Hauptansprechpartner</span>') || str_contains($offerView,'>Hauptkontakt</span>'))throw new RuntimeException('Offer primary contact must be distinguished from customer primary contact');
echo "Customer and offer primary contact label tests passed.\n";
