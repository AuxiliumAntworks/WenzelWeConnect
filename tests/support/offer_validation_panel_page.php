<?php
declare(strict_types=1);
// Synthetische Testseite: rendert die echte Teilansicht app/Views/offers/validation-panel.php (Nutzerauftrag 10.11.2026).
require __DIR__.'/../../app/bootstrap.php';
if(!function_exists('csrf_field')){function csrf_field():string{return '<input type="hidden" name="_csrf" value="test">';}}
$mode=$argv[1]??'red-one';$edit=($argv[2]??'edit')==='edit';
$issue=static fn(string $level,string $title,string $message,string $url='',string $label='Öffnen',array $meta=[]):array=>array_merge(['level'=>$level,'title'=>$title,'message'=>$message,'action_url'=>$url,'action_label'=>$label,'module'=>'base'],$meta);
$contactRed=$issue('red','Kunden-Ansprechpartner fehlt','Für ein sendefähiges Angebot muss ein Ansprechpartner beim Kunden ausgewählt sein.','/system/offers/edit?id=7','Ansprechpartner wählen');
$contactHint=$issue('yellow','Kunden-Ansprechpartner fehlt','Das Angebot ist ohne Ansprechpartner beim Kunden gespeichert.','/system/offers/edit?id=7','Ansprechpartner wählen');
$green=$issue('green','Kunde vorhanden','Kunde: Muster GmbH');
$issues=match($mode){
 'red-one'=>[$green,$contactRed],
 'hint-only'=>[$green,$contactHint],
 'green'=>[$green],
 'many'=>[
  $issue('yellow','Gültigkeit abgelaufen','Das Gültig-bis-Datum liegt in der Vergangenheit.','/system/offers/edit?id=7','Datum prüfen'),
  $contactRed,
  $issue('red','Pflichtbaustein fehlt: Frachtkosten','Für dieses Angebot ist mindestens ein Baustein der Gruppe „Frachtkosten“ erforderlich.','','',['action_type'=>'load_group','group_code'=>'freight_costs']),
  $issue('red','Pflichtbaustein fehlt: Zoll','Für Destinationen außerhalb der EU muss ein Zollbaustein enthalten sein.','','',['action_type'=>'load_group','group_code'=>'customs']),
  $issue('yellow','Wenzel-Ansprechpartner nicht sichtbar','Im Angebot/PDF ist kein interner Ansprechpartner sichtbar.','/system/offers/edit?id=7','Ansprechpartner prüfen'),
  $issue('yellow','Treibstoffzuschlags-Staffel fehlt','Im Baustein „Treibstoffzuschläge“ ist keine verwertbare Staffel definiert.','/system/offers/blocks','Baustein pflegen'),
  $issue('yellow','Baustein ohne verwertbaren Inhalt: Intermodal Relation Hamburg – Wien – Budapest mit sehr langem Bausteintitel zur Prüfung des Umbruchs','Der Baustein ist eingefügt, enthält aber noch keine Relation mit Preis, Laufzeit und Abfahrtstagen. Bitte vor dem Versand ergänzen oder als übersprungen markieren.','','',['action_type'=>'load_group','group_code'=>'intermodal']),
  $issue('yellow','Buchungskontakt fehlt','Für Intermodal-Angebote sollte ein Buchungskontakt angegeben sein.','/system/offers/edit?id=7','Kontakt wählen'),
  $issue('yellow','Kundenblock auf Deckblatt fehlt','Das Deckblatt enthält keinen Kundenblock.','','',['action_type'=>'load_group','group_code'=>'cover_customer']),
  $green,
 ],
 // Nutzerauftrag 10.11.2026: Leistungsgruppenmodus – Zoll je Gruppe, angebotsweiter Zoll, Basisbaustein.
 // Nutzerauftrag 12.11.2026: Bausteinnummer wie in der Spalte „Nr.“ vor dem Titel.
 'block-numbers'=>[
  $issue('red','Reguläre Frachtkosten falsch eingeordnet','Reguläre Frachtkosten müssen als Unterbaustein unter „Logistik-Leistungen“ liegen.','/system/offers/block-edit/?offer_id=7&id=3','Baustein bearbeiten',['block_id'=>3]),
  $issue('red','Reguläre Frachtkosten falsch eingeordnet','Reguläre Frachtkosten müssen als Unterbaustein unter „Logistik-Leistungen“ liegen.','/system/offers/block-edit/?offer_id=7&id=4','Baustein bearbeiten',['block_id'=>4]),
  $issue('yellow','Pflichtbaustein nicht abgeschlossen: Deckblatt','Der Baustein ist noch nicht als fertig markiert.','/system/offers/block-edit/?offer_id=7&id=1','Baustein bearbeiten',['block_id'=>1]),
  $contactRed,
 ],
 'groups'=>[
  $issue('red','Zollbaustein fehlt: Komplettladung Skandinavien','Die Leistungsgruppe „Komplettladung Skandinavien“ enthält eine Relation außerhalb der EU. Der Zollbaustein ist für diese Leistungsgruppe verpflichtend. Betroffene Nicht-EU-Länder: NO.','','Zollbaustein hinzufügen',['action_type'=>'load_group','group_code'=>'customs','target_group_id'=>101]),
  $issue('red','Zollbaustein fehlt','Mindestens ein Lade- oder Entladeland liegt außerhalb der EU. Der Zollbaustein ist deshalb verpflichtend. Betroffene Nicht-EU-Länder: CH.','','Zollbaustein hinzufügen',['action_type'=>'load_group','group_code'=>'customs']),
  $issue('red','Kontakt-Überbaustein fehlt','Die globale Mindeststruktur verlangt den Hauptbaustein „Kontakt“.','','Baustein hinzufügen',['action_type'=>'load_group','group_code'=>'contact_group']),
 ],
};
$red=count(array_filter($issues,fn($i)=>$i['level']==='red'));$yellow=count(array_filter($issues,fn($i)=>$i['level']==='yellow'));
$status=$red?'red':($yellow?'yellow':'green');
$check=['status'=>$status,'ready'=>$status==='green','issues'=>$issues,'red_count'=>$red,'yellow_count'=>$yellow,'green_count'=>count($issues)-$red-$yellow,'module_labels'=>['Basis','Intermodal'],
 'summary'=>match($status){'red'=>'Aktive Prüfmodule: Basis + Intermodal. Es gibt blockierende Punkte.','yellow'=>'Aktive Prüfmodule: Basis + Intermodal. Das Angebot enthält noch Hinweise.',default=>'Aktive Prüfmodule: Basis + Intermodal. Die Mindestanforderungen sind erfüllt.'}];
$o=['id'=>7];
$issueGroupCandidates=['freight_costs'=>[['id'=>11,'name'=>'Frachtmatrix Standard','default_display_number'=>'3.1']],'customs'=>[['id'=>21,'name'=>'Zoll Schweiz','default_display_number'=>'5.1'],['id'=>22,'name'=>'Zoll Großbritannien','default_display_number'=>'5.2']],'intermodal'=>[]];
if($mode==='groups'){
 $issueGroupCandidates=['customs'=>[['id'=>43,'name'=>'Zoll','requires_service_group'=>true,'service_group_kinds_allowed'=>[]]],'contact_group'=>[['id'=>60,'name'=>'Kontakt','requires_service_group'=>false,'service_group_kinds_allowed'=>[]]]];
 $serviceGroupUi=['canEdit'=>$edit,'revision'=>str_repeat('b',64),'targets'=>[
  ['id'=>101,'is_enabled'=>1,'service_group_kind'=>'ftl','title'=>'Komplettladung Skandinavien','block_code'=>'logistics.services'],
  ['id'=>102,'is_enabled'=>1,'service_group_kind'=>'piece_goods','title'=>'Stückgut Österreich und Deutschland mit langem Gruppennamen','block_code'=>'logistics.services']]];
 $serviceGroupForms=null;
}
if($mode==='block-numbers'){
 $blockInstances=[
  ['id'=>1,'block_code'=>'wenzel.cover','code'=>'wenzel.cover','display_number'=>'','is_enabled'=>1],
  ['id'=>2,'block_code'=>'logistics.services','code'=>'logistics.services','display_number'=>'2','is_enabled'=>1],
  ['id'=>3,'block_code'=>'wenzel.freight_matrix','code'=>'wenzel.freight_matrix','block_type'=>'freight_matrix','display_number'=>'3','is_enabled'=>1],
  ['id'=>4,'block_code'=>'wenzel.terms','code'=>'wenzel.terms','display_number'=>'4','is_enabled'=>1],
 ];
}
$canOfferAction=static fn(string $action):bool=>$edit;
$tenantOpen=static fn(string $path):bool=>$mode!=='many';
$tenantClosed='Im aktuellen Mandanten noch nicht freigegeben';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container" style="padding-top:16px">';
require __DIR__.'/../../app/Views/offers/validation-panel.php';
echo '</main></body></html>';
