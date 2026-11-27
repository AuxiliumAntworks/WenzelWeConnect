<?php
declare(strict_types=1);
// Synthetische Testseite: rendert den echten Empfängerbereich aus app/Views/offers/form.php (Nutzerauftrag 09.11.2026).
require __DIR__.'/../../app/bootstrap.php';
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
if(!function_exists('checked')){function checked(bool $state):string{return $state?' checked':'';}}
function db_column_exists(string $table,string $column):bool{return false;}
$mode=$argv[1]??'on';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>Angebot anlegen</h1>';
echo '<form id="offer-form"><input name="title" value="Entwurf">';
$offerContactOptional=$mode!=='off';$fixedOfferCompany=null;$hasCustomerAddress=true;
$offer=['customer_id'=>1,'customer_contact_id'=>0];$id=$mode==='edit-none'?5:0;
$customers=[['id'=>1,'name'=>'ALFRED TALKE GmbH & Co KG']];$contacts=[];$branchAddresses=[];
$source=file_get_contents(__DIR__.'/../../app/Views/offers/form.php');
// Stand 26.11.2026: Abschnitte als globale Section; Helferdefinition aus form.php mit übernehmen.
$helperStart=strpos($source,"    \$offerSectionOpen=static fn");$helperEnd=strpos($source,"\n",strpos($source,"    \$offerSectionClose="));eval(substr($source,$helperStart,$helperEnd-$helperStart));
$start=strpos($source,"    echo \$offerSectionOpen('Unternehmen'");
$end=strpos($source,"    echo '</div><div class=\"w-offer-party-actions\"",$start);
$end=strpos($source,"\n",$end);
$offerContactStart=strpos($source,"    \$offerContactOptional = !empty(\$offerContactOptional);");
if($start===false||$end===false||$offerContactStart===false||$offerContactStart<$start||$offerContactStart>$end)throw new RuntimeException('Empfängerbereich im Formular nicht gefunden.');
eval(substr($source,$start,$end-$start));
echo '<button type="submit" id="save">Speichern</button></form><script src="/assets/admin/offer-create-livesearch.js" defer></script></main></body></html>';
