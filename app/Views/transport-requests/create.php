<?php
declare(strict_types=1);
use App\Services\InternalTransportRequestFields as Fields;
use App\Services\PublicRequestFormatter;
page_start('Interne Transportanfrage', 'Kunde auswählen, Transportdaten erfassen und intern zur Bearbeitung senden.');
$value = static fn(string $key, string $default=''): string => is_scalar($input[$key] ?? $default) ? (string)($input[$key] ?? $default) : $default;
$field = static function(string $name, string $label, string $type='text', array $options=[], bool $required=false, ?string $preset=null) use ($value): void {
    $v = $preset ?? $value($name);
    $id = 'itr-'.preg_replace('/[^a-z0-9_-]/i', '-', $name);
    echo '<label class="wc-field" for="'.e($id).'"><span>'.e($label).($required?' *':'').'</span>';
    $attrs = ' id="'.e($id).'" name="'.e($name).'"'.($required?' required data-required="1"':'');
    if ($type === 'select') {
        echo '<select class="wc-select"'.$attrs.'><option value="">Bitte auswählen</option>';
        foreach ($options as $key=>$caption) { echo '<option value="'.e((string)$key).'"'.((string)$key===$v?' selected':'').'>'.e((string)$caption).'</option>'; }
        echo '</select>';
    } elseif ($type === 'textarea') {
        echo '<textarea class="wc-textarea"'.$attrs.' rows="3" maxlength="10000">'.e($v).'</textarea>';
    } else {
        $integer = str_ends_with($name, '[quantity]') || in_array($name, ['vehicle_count','container_count','unit_count','storage_places'], true);
        $numeric = ' min="'.($integer?'1':($name==='goods_value'?'0':'0.001')).'" max="10000000" step="'.($integer?'1':'any').'"';
        echo '<input class="wc-input" type="'.e($type).'"'.$attrs.' value="'.e($v).'"'.($type==='number'?$numeric:' maxlength="255"').'>';
    }
    echo '</label>';
};
$renderItem = static function(string $index, array $item) use ($field, $packages): void {
    $v = static fn(string $key, string $default=''): string => is_scalar($item[$key] ?? $default) ? (string)($item[$key] ?? $default) : $default;
    echo '<fieldset class="wc-section itr-item" data-load-item><legend>Ladungsposition</legend><div class="wc-section__body"><div class="itr-grid">';
    foreach (['quantity'=>['Anzahl Colli','number','1'],'package_type'=>['Lademittel','select',''],'weight_per_colli_kg'=>['Gewicht je Colli (kg)','number',''],'length_cm'=>['Länge je Colli (cm)','number',''],'width_cm'=>['Breite je Colli (cm)','number',''],'height_cm'=>['Höhe je Colli (cm)','number',''],'loading_meter'=>['Lademeter dieser Position','number',''],'custom_label'=>['Bezeichnung Sonderformat','text',''],'stackable'=>['Stapelbar','select','unknown'],'dangerous_goods'=>['Gefahrgut','select','0'],'un_number'=>['UN-Nummer','text',''],'goods_description'=>['Warenbeschreibung / Gefahrgutklasse / Verpackungsgruppe','text','']] as $key=>[$label,$type,$default]) {
        $options = match($key) { 'package_type'=>$packages, 'stackable'=>['yes'=>'Ja','no'=>'Nein','unknown'=>'Noch offen'], 'dangerous_goods'=>['0'=>'Nein','1'=>'Ja'], default=>[] };
        $field('load_items['.$index.']['.$key.']', $label, $type, $options, in_array($key,['quantity','package_type','weight_per_colli_kg','stackable'],true), $v($key,$default));
    }
    echo '</div><div class="wc-actions"><button class="wc-button wc-button--ghost" type="button" data-remove-item>Position entfernen</button></div></div></fieldset>';
};
?>
<link rel="stylesheet" href="/assets/admin/internal-transport-request.css?v=2">
<div class="wc-actions uk-margin-bottom"><a class="wc-button wc-button--secondary" href="/system/leads">Zur Leadübersicht</a></div>
<?php if (is_array($result)): ?>
<section class="wc-section"><div class="wc-section__body">
<h2>Anfrage <?= e($result['token']) ?> gespeichert</h2>
<?php if ($result['mail_sent']): ?><p role="status">Die Anfrage wurde gespeichert und an den ausgewählten internen Empfänger gesendet.</p>
<?php else: ?><div role="alert" class="uk-alert-warning">Die Anfrage ist gespeichert, aber die E-Mail konnte nicht versendet werden. Bitte die Anfrage öffnen und den Versand im Mailprotokoll prüfen. Nicht erneut als neue Anfrage erfassen.</div><?php endif; ?>
<div class="wc-actions"><a class="wc-button wc-button--primary" href="/system/leads/show?id=<?= (int)$result['lead_id'] ?>">Anfrage bearbeiten</a><a class="wc-button wc-button--secondary" href="/system/transport-requests/create">Weitere Anfrage</a></div>
</div></section>
<?php page_end(); return; endif; ?>
<?php if ($errors): ?><div class="uk-alert-danger" role="alert" tabindex="-1" id="itr-errors"><strong>Bitte die Eingaben prüfen:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="/system/transport-requests/create" id="internal-transport-request" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="form_token" value="<?= e($formToken) ?>">
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__heading">Kunde und interner Empfänger</h2></div><div class="wc-section__body">
<div class="itr-grid">
<div class="wc-field itr-customer-picker"><label class="uk-hidden" for="itr-customer-search">Unternehmen *</label><input class="wc-input" id="itr-customer-search" type="search" autocomplete="off" required value="<?= e($customer['name'] ?? '') ?>"><input type="hidden" name="customer_id" value="<?= (int)($customer['id'] ?? 0) ?>"></div>
<?php $recipientOptions=[]; foreach ($recipients as $r) { $recipientOptions[$r['id']]=$r['name'].' · '.$r['email']; } $field('recipient_id','Interner Empfänger (Wenzel-Ansprechpartner)','select',$recipientOptions,true); ?>
<?php $contactOptions=[]; foreach ($customer['contacts'] ?? [] as $r) { $contactOptions[$r['id']]=implode(' · ',array_filter([$r['name'],$r['email'],$r['phone']])); } $field('customer_contact_id','Ansprechpartner beim Kunden','select',$contactOptions); ?>
<?php $field('contact_name','Kontaktname (ohne Stammdaten-Ansprechpartner)'); $field('email','Kontakt-E-Mail','email',[],false,$value('email',(string)($customer['email']??''))); $field('phone','Kontakttelefon','text',[],false,$value('phone',(string)($customer['phone']??''))); ?>
<?php $field('service_type','Transportart','select',Fields::MODES,true,$value('service_type','general_cargo')); ?>
</div><p class="wc-field__help">Der interne Empfänger wird als verantwortlicher Bearbeiter des Leads eingetragen. Auswählbar sind aktive Wenzel-Ansprechpartner mit E-Mail und eindeutigem aktivem Benutzerkonto. Die Anfrage wird ausschließlich intern gesendet. Pflichtfelder sind mit * markiert.</p>
</div></section>
<?php foreach (['pickup'=>'Abholung / Absender','delivery'=>'Zustellung / Warenempfänger'] as $prefix=>$title): ?>
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__heading"><?= e($title) ?></h2><button class="wc-button wc-button--ghost" type="button" data-customer-address="<?= e($prefix) ?>">Kundenadresse übernehmen</button></div><div class="wc-section__body itr-grid">
<?php
foreach (['company'=>'Firma / Standort','street'=>'Straße / Hausnummer','zip'=>'PLZ','city'=>'Ort'] as $key=>$label) { $field($prefix.'_'.$key,$label); }
$field($prefix.'_country','Land','select',$countries);
$field($prefix.'_date','Gewünschtes Datum','date');
$field($prefix.'_time_window','Zeitfenster / Öffnungszeiten');
$field($prefix.'_equipment','Ausstattung vor Ort','select',PublicRequestFormatter::equipmentOptions());
if ($prefix==='delivery') { $field('delivery_customer_type','Empfängerart','select',['company'=>'Unternehmen','private'=>'Privatperson'],false,$value('delivery_customer_type','company')); $field('delivery_phone','Telefon Warenempfänger'); $field('delivery_aviso_type','Aviso','select',['none'=>'Kein Aviso','driver'=>'Fahreraviso','depot'=>'Depotaviso'],false,$value('delivery_aviso_type','none')); }
?>
</div></section>
<?php endforeach; ?>
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__heading">Ladung und Ware</h2></div><div class="wc-section__body">
<div data-transport-modes="general_cargo ltl sea air rail_intermodal warehouse other">
<p class="wc-field__help">Gewicht und Maße je Colli erfassen. Für Bund und Sonderformat sind alle Maße erforderlich; bei Gefahrgut die UN-Nummer. Bei FCL die Ware hier und die Container unten erfassen.</p>
<div id="itr-items" class="wc-stack wc-stack--vertical"><?php $items=is_array($input['load_items']??null)?array_slice(array_values($input['load_items']),0,50):[[]]; foreach ($items ?: [[]] as $i=>$item) { $renderItem((string)$i,is_array($item)?$item:[]); } ?></div>
<div class="wc-actions"><button class="wc-button wc-button--secondary" type="button" id="itr-add-item">Weitere Ladungsposition</button><output id="itr-totals" aria-live="polite"></output></div>
</div>
<div class="itr-grid uk-margin-top"><?php $field('goods_description','Ware / allgemeine Beschreibung','textarea'); $field('goods_value','Warenwert (EUR)','number'); $field('frequency','Regelmäßigkeit','select',['once'=>'Einmalig','daily'=>'Täglich','weekly'=>'Wöchentlich','monthly'=>'Monatlich','irregular'=>'Unregelmäßig']); $field('target_price','Zielpreis / Budget und Währung'); $field('current_forwarder','Aktueller Dienstleister'); ?></div>
</div></section>
<?php foreach (Fields::sections() as $key=>[$title,$modes,$fields]): ?>
<section class="wc-section" data-transport-modes="<?= e(implode(' ',$modes)) ?>"><div class="wc-section__header"><h2 class="wc-section__heading"><?= e($title) ?></h2></div><div class="wc-section__body itr-grid">
<?php foreach ($fields as $name=>$definition) { $field($name,$definition[0],$definition[1],$definition[2]??[],!empty($definition[3])); } ?>
</div></section>
<?php endforeach; ?>
<section class="wc-section"><div class="wc-section__body"><?php $field('notes','Weitere Hinweise / interne Bemerkungen','textarea'); ?><div class="wc-actions uk-margin-top"><button class="wc-button wc-button--primary" type="submit">Anfrage speichern und intern senden</button><a class="wc-button wc-button--ghost" href="/system/leads">Abbrechen</a></div><p class="wc-field__help" id="itr-submit-status" role="status"></p></div></section>
</form>
<template id="itr-item-template"><?php $renderItem('__INDEX__',[]); ?></template>
<script id="itr-customer-data" type="application/json"><?= json_encode($customer, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<script src="/assets/admin/internal-transport-request.js?v=4-system1" defer></script>
<?php page_end(); ?>
