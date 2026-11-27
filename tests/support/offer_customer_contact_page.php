<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
function db_column_exists(string $table,string $column):bool{return false;}
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>';}
function page_end():void{echo '</main></body></html>';}
if(in_array($argv[1]??'',['create','created','failed','missing'],true)){
    $customer=($argv[1]??'')==='missing'?null:['id'=>1,'name'=>'Firma Ä'];$input=['customer_id'=>1];$error='';$contactId=($argv[1]??'')==='created'?469:0;$branches=[];
    if(($argv[1]??'')==='failed'){$failure='Keine Berechtigung für dieses Unternehmen.';}
    require __DIR__.'/../../app/Views/offers/customer-contact-create.php';return;
}
page_start('Angebot anlegen');
echo '<form id="offer-form"><label>Projekttitel<input class="uk-input" name="title" value="Ungespeicherter Entwurf"></label><input name="internal_note" value="Notiz erhalten"><input name="mail_message_id" value="original-mail">';
$offer=['customer_id'=>1,'customer_contact_id'=>0];$id=0;$customers=[['id'=>1,'name'=>'Firma Ä']];$contacts=[];$branchAddresses=[];
$source=file_get_contents(__DIR__.'/../../app/Views/offers/form.php');
// Stand 26.11.2026: Abschnitte als globale Section; Helferdefinition aus form.php mit übernehmen.
$helperStart=strpos($source,"    \$offerSectionOpen=static fn");$helperEnd=strpos($source,"\n",strpos($source,"    \$offerSectionClose="));eval(substr($source,$helperStart,$helperEnd-$helperStart));
$start=strpos($source,"    echo \$offerSectionOpen('Unternehmen'");
$end=strpos($source,"    echo '</div><div class=\"w-offer-party-actions\"",$start);
$end=strpos($source,"\n",$end);
eval(substr($source,$start,$end-$start));
echo '<button type="submit" id="save">Speichern</button></form><script src="/assets/admin/offer-create-livesearch.js?v=1432-system1" defer></script>';
page_end();
