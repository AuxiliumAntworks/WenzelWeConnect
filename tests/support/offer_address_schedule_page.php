<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
function db_column_exists(string $table,string $column):bool{return false;}
function page_start(string $title,string $subtitle=''):void{echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body><main class="uk-container"><h1>'.e($title).'</h1>';}
function page_end():void{echo '</main></body></html>';}
if(($argv[1]??'')==='create'){
    $customer=['id'=>1,'name'=>'Firma Ä'];$input=['customer_id'=>1];$error='';$contactId=0;$branches=[];
    require __DIR__.'/../../app/Views/offers/customer-contact-create.php';return;
}
page_start('Angebot anlegen');
echo '<form id="offer-form"><label>Projekttitel<input class="uk-input" name="title" value="Ungespeicherter Entwurf"></label><input name="internal_note" value="Notiz erhalten"><input name="mail_message_id" value="original-mail">';
$offer=['customer_id'=>1,'customer_contact_id'=>0];$id=0;$customers=[['id'=>1,'name'=>'Firma Ä']];$contacts=[];$hasCustomerAddress=true;$branchAddresses=[['id'=>11,'label'=>'Ladestelle','name'=>'Depot'],['id'=>12,'label'=>'Ohne Zeiten','name'=>'Depot 2']];$addressScheduleHints=[0=>'Montag: 08:00–12:00 Uhr',11=>"Dienstag: 06:00–09:00, 13:00–16:00 Uhr\nFreitag: 08:00–10:00 Uhr"];
$addressScheduleHints[0] = \App\Services\OfferAddressScheduleService::summary(['default_loading_schedule_json'=>'{"mon":[{"from":"08:00","to":"12:00"}]}', 'default_loading_note'=>"Voranmeldung nötig\n<script>window.loadingNoteExecuted=true</script>"]);
$source=file_get_contents(__DIR__.'/../../app/Views/offers/form.php');
// Stand 26.11.2026: Abschnitte als globale Section; Helferdefinition aus form.php mit übernehmen.
$helperStart=strpos($source,"    \$offerSectionOpen=static fn");$helperEnd=strpos($source,"\n",strpos($source,"    \$offerSectionClose="));eval(substr($source,$helperStart,$helperEnd-$helperStart));
$start=strpos($source,"    echo \$offerSectionOpen('Unternehmen'");
$end=strpos($source,"    echo '</div><div class=\"w-offer-party-actions\"",$start);
$end=strpos($source,"\n",$end);
eval(substr($source,$start,$end-$start));
echo '<button type="submit" id="save">Speichern</button></form><script src="/assets/admin/offer-create-livesearch.js?v=1432-system1" defer></script>';
page_end();
