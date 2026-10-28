<?php
use App\Services\FreightConverterTemplates as Templates;
\page_back_action($selected?'/system/tools/freight-converter/templates':'/system/tools/freight-converter',$selected?'Zurück zu den Vorlagen':'Zurück zum Konverter');
\page_start($selected?'Vorlage · '.$selected['name']:'Frachtdaten-Vorlagen','Gemeinsame Vorlagen für den Wenzel-Mandanten.');
$version=hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/freight-converter-templates.css');
$renderValues=static function(mixed $node,string $prefix='') use (&$renderValues): void {
    if(is_array($node)) {foreach($node as $key=>$value)$renderValues($value,$prefix===''?Templates::label((string)$key):$prefix.' › '.Templates::label((string)$key));if(!$node)echo '<p>Keine zusätzlichen Regeln.</p>';}
    else echo '<div class="freight-template-rule"><dt>'.e($prefix).'</dt><dd>'.e(is_bool($node)?($node?'Ja':'Nein'):(string)$node).'</dd></div>';
};
?>
<link rel="stylesheet" href="/assets/admin/freight-converter-templates.css?v=<?= e($version) ?>">
<link rel="stylesheet" href="/assets/admin/company-picker.css?v=<?= e(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/company-picker.css')) ?>">
<div class="freight-templates">
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if(($_GET['saved']??'')==='1' && $error===''): ?><div class="uk-alert-success" role="status">Vorlage gespeichert. Neu geöffnete Konverter verwenden diese Version; bereits geladene Aufträge bleiben unverändert.</div><?php endif; ?>
<?php if(!$catalog['ready']): ?><div class="uk-alert-warning" role="status">Die Vorlagen sind sichtbar. Zum Speichern muss Migration 470 installiert sein.</div><?php endif; ?>
<?php if(!$selected):
// Sort this display copy only; converter recognition keeps its original precedence.
$displayTemplates=$catalog['templates'];
usort($displayTemplates,static fn(array $a,array $b): int =>
    \App\Services\PersonNameService::compareLabels($a['name'],$b['name']) ?: strcmp($a['id'],$b['id']));
?>
<div class="w-actionbar"><?php if($catalog['canManage']): ?><a class="uk-button uk-button-default" href="/system/tools/freight-converter/templates/document"><span uk-icon="upload" aria-hidden="true"></span> Neue Vorlage aus Dokument</a><?php endif; ?><h2 class="w-card-title"><?= count($catalog['templates']) ?> Vorlagen</h2><span><?= $catalog['canManage']?'Anzeigen und bearbeiten':'Lesender Zugriff' ?></span></div>
<div class="freight-template-grid uk-margin-top">
<?php foreach($displayTemplates as $template): $customerLinked=($template['customerId']??'')!==''; $customerLinkLabel=$customerLinked?'Mit WeConnect-Unternehmen verknüpft':'Kein WeConnect-Unternehmen verknüpft'; ?>
<article class="wc-section"><div class="wc-section__header"><h2 class="wc-section__title"><?= e($template['name']) ?></h2><span class="wc-badge wc-badge--neutral" data-customer-link="<?= $customerLinked?'linked':'unlinked' ?>" tabindex="0" role="img" aria-label="<?= e($customerLinkLabel) ?>" title="<?= e($customerLinkLabel) ?>" uk-tooltip="<?= e($customerLinkLabel) ?>"><span uk-icon="<?= $customerLinked?'link':'ban' ?>" aria-hidden="true"></span></span>
<a class="wc-button wc-button--secondary wc-button--icon freight-template-action" href="/system/tools/freight-converter/templates<?= !empty($template['custom'])?'/document':'' ?>?id=<?= e(rawurlencode($template['id'])) ?>" aria-label="<?= $catalog['canManage']?'Anzeigen / bearbeiten':'Anzeigen' ?> · <?= e($template['name']) ?>" uk-tooltip="<?= $catalog['canManage']?'Anzeigen / bearbeiten':'Anzeigen' ?>"><span uk-icon="<?= $catalog['canManage']?'pencil':'eye' ?>" aria-hidden="true"></span></a>
</div><div class="wc-section__body">
<p><?= e($template['quelle']==='pdf'?'PDF':'Excel / Tabelle') ?> · <?= !empty($template['allgemein'])?'Allgemeine Vorlage':'Kundenvorlage' ?> · Version <?= (int)$template['_revision'] ?></p>
<p><?= e($template['signatur']?:($template['signaturAlle']??'Manuelle Auswahl bei unbekannten Kunden')) ?></p>
</div></article>
<?php endforeach; ?></div>
<?php else: $editable=$catalog['canManage'] && $catalog['ready']; ?>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__title">Vorlagenwerte</h2></div><div class="wc-section__body">
<p>Version <?= (int)$selected['_revision'] ?><?= $selected['_updated_at']?' · Gespeichert: '.e(date('d.m.Y H:i',strtotime($selected['_updated_at']))):' · Mitgelieferte Ausgangswerte' ?>. Änderungen gelten für alle Wenzel-Benutzer beim nächsten Öffnen des Konverters.</p>
<p>Ohne Zeitangabe verwendet der Export bekannte Öffnungszeiten, sonst 08:00–16:00. Absender und Empfänger werden bei fehlenden eigenen Angaben aus Lade- und Entladestelle übernommen.</p>
<p>Erkennungsbegriffe mit Komma, Semikolon oder | trennen. Feste Werte werden unabhängig vom Inhalt der Quelldatei übernommen. Spezialparser und Ausleseregeln sind unten einsehbar.</p>
<?php if(array_key_exists('auftraggeberGp',$selected)): ?><p>Die Geschäftspartnernummer wird als Frachtzahler in Vorschau und CSV verwendet. Leer: keine feste Vorlagennummer. Bei Vorlagen mit wechselndem Auftraggeber bleibt die bisherige Ermittlung aus dem Auftrag erhalten. Bereits als Nummer vorliegende Auftraggeber und persönliche GP-Korrekturen bleiben vorrangig.</p><?php endif; ?>
<?php if(($selected['quelle']??'')==='ergaenzung'): ?><p>Diese Excel-Vorlage ergänzt passende Pengg-PDF-Aufträge. Eine hier eingetragene Nummer gilt nur für zugeordnete Aufträge; ein leeres Feld übernimmt deren Frachtzahler.</p><?php endif; ?>
<?php if(!empty($selected['_legacyGpLookup'])): ?><p>Diese ältere Vorlage enthält einen geänderten Auftraggeber ohne eigene Nummer. Bis zum Speichern bleibt die bisherige Namenszuordnung erhalten. Bitte die gewünschte Geschäftspartnernummer prüfen.</p><?php endif; ?>
<form method="post" action="/system/tools/freight-converter/templates?id=<?= e(rawurlencode($selected['id'])) ?>" data-freight-template-form novalidate>
<?= \csrf_field() ?><input type="hidden" name="context" value="<?= e($signed['context']) ?>"><input type="hidden" name="signature" value="<?= e($signed['signature']) ?>">
<div class="freight-template-grid">
<?php foreach(\App\Services\FreightConverterTemplateFields::display($selected) as $key=>$field): $fieldId='template-'.$key; $value=$field['displayValue']??(is_string($values[$key]??null)?$values[$key]:''); ?>
<?php if(($field['type']??'')==='customer'): ?>
<div class="wc-field freight-template-customer">
<label for="template-customer-search">Kunde aus WeConnect</label>
<input class="uk-input" type="search" id="template-customer-search" name="customer_search" maxlength="200" value="<?= e($customerSearch) ?>"<?= $editable?'':' readonly' ?> aria-describedby="template-customer-search-error"<?= isset($errors[$key])?' aria-invalid="true"':'' ?>>
<input type="hidden" id="template-customerId" name="values[customerId]" value="<?= e($value) ?>" data-company-picker-hint="Verknüpft die Vorlage mit dem Kunden. Die Frachtzahlernummer bleibt unverändert." data-customer-initial="<?= e(json_encode($selectedCustomer,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) ?>">
<span class="wc-field__error" id="template-customer-search-error"<?= isset($errors[$key])?'':' hidden' ?>><?= e($errors[$key]??'') ?></span>
</div>
<?php else: ?>
<label class="wc-field<?= !empty($field['wide'])?' freight-template-wide':'' ?>"<?= isset($field['output'])?' data-output-field="'.e($field['output']).'"':'' ?> for="<?= e($fieldId) ?>"><span class="wc-field__label"><?= e($field['label']) ?><?= $field['required']?' *':'' ?><?php if(isset($field['status'])&&$field['status']!=='Fester Wert'): ?> <span class="wc-badge wc-badge--neutral"><?= e($field['status']) ?></span><?php endif; ?></span>
<input class="uk-input" id="<?= e($fieldId) ?>" <?= empty($field['disabled'])?'name="values['.e($key).']"':'disabled' ?> value="<?= e($value) ?>" maxlength="<?= (int)($field['maxlength']??500) ?>"<?= isset($field['inputmode'])?' inputmode="'.e($field['inputmode']).'"':'' ?><?= $field['required']?' required':'' ?><?= $editable?'':' readonly' ?> aria-describedby="<?= e($fieldId) ?>-error"<?= isset($errors[$key])?' aria-invalid="true"':'' ?>>
<span class="wc-field__error" id="<?= e($fieldId) ?>-error"<?= isset($errors[$key])?'':' hidden' ?>><?= e($errors[$key]??'') ?></span></label>
<?php endif; endforeach; ?></div>
<?php if($editable): ?><div class="wc-actions uk-margin-top"><button class="uk-button uk-button-primary" name="action" value="save">Vorlage speichern</button><button class="uk-button uk-button-default" name="action" value="reset" formnovalidate>Ausgangswerte wiederherstellen</button></div><?php endif; ?>
</form></div></section>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__title">Ausleseregeln und Spezialverarbeitung</h2></div><div class="wc-section__body">
<p>Diese Regeln gehören zur Konverterlogik und sind hier schreibgeschützt. Quelle: <?= e($selected['quelle']) ?> · Modus: <?= e($selected['modus']) ?> · Kennung: <?= e($selected['id']) ?>.</p>
<div class="wc-accordion-list">
<?php foreach($selected as $key=>$value): if(in_array($key,['id','name','quelle','modus','signatur','signaturAlle','_revision','_updated_at','auftraggeberGp','customerId','_legacyGpLookup'],true))continue; ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="file-text" aria-hidden="true"></span><span class="wc-accordion__heading"><span class="wc-accordion__title"><?= e(Templates::label($key)) ?></span></span><span class="wc-accordion__chevron" aria-hidden="true">⌄</span></summary><div class="wc-accordion__body"><dl><?php $renderValues($value); ?></dl></div></details>
<?php endforeach; ?></div></div></section>
<?php endif; ?></div>
<script src="/assets/admin/company-picker.js?v=<?= e(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/company-picker.js')) ?>" defer></script>
<script src="/assets/admin/freight-converter-templates.js?v=<?= e(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/freight-converter-templates.js')) ?>" defer></script>
<?php \page_end(); ?>
