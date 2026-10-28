<?php
use App\Services\FreightConverterDocumentTemplates as Documents;
use App\Services\FreightConverterTemplates as Templates;
\page_back_action('/system/tools/freight-converter/templates','Zurück zu den Vorlagen');
\page_start($revision?'Vorlage · '.$definition['name']:'Neue Vorlage aus Dokument','Dokument erkennen, Feldzuordnungen prüfen und Vorlage speichern.');
$asset=static fn(string $name):string=>'/assets/admin/'.$name.'?v='.hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/'.$name);
$editable=$canManage&&$ready;
?>
<link rel="stylesheet" href="<?= e($asset('freight-converter-templates.css')) ?>">
<link rel="stylesheet" href="<?= e($asset('company-picker.css')) ?>">
<div class="freight-templates" data-document-template data-signed="<?= e(json_encode($signed,JSON_THROW_ON_ERROR)) ?>" data-csrf="<?= e(csrf_token()) ?>" data-definition="<?= e(json_encode($definition,JSON_THROW_ON_ERROR)) ?>" data-revision="<?= $revision ?>" data-editable="<?= $editable?'1':'0' ?>" data-mapping-module="<?= e($asset('freight-converter-mapping.js')) ?>">
<?php if(!$ready): ?><div class="uk-alert-warning">Dokumentvorlagen benötigen Migration 471.</div><?php endif; ?>
<?php if(($_GET['saved']??'')==='1'): ?><div class="uk-alert-success" role="status">Vorlage gespeichert. Sie steht beim nächsten Öffnen des Konverters zur Verfügung.</div><?php endif; ?>
<div class="uk-alert-danger" id="document-error" role="alert" hidden></div>
<form data-document-template-form novalidate>
<?php if($editable): ?>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__title">Beispieldokument</h2></div><div class="wc-section__body">
<div class="freight-template-grid"><label class="wc-field" for="document-file"><span class="wc-field__label"><?= $revision?'Weiteres Dokument zum Prüfen':'Dokument hochladen *' ?></span><input class="uk-input" id="document-file" type="file" accept=".pdf,.xlsx,.xls,.xlsm,.csv,.tsv" aria-describedby="document-file-error"><span id="document-file-error" class="wc-field__error" hidden></span></label>
<p>PDF mit Textinhalt, Excel oder CSV · maximal 25 MB. Bildscans benötigen eine Textschicht. Originaldateien werden am Server abgelegt.</p></div>
<p id="document-status" role="status"></p>
<div class="wc-actions"><button class="uk-button uk-button-default" id="document-propose" type="button" disabled>Zuordnungen neu vorschlagen</button></div>
<details class="wc-accordion uk-margin-top" id="document-source" hidden><summary class="wc-accordion__summary"><span class="wc-accordion__title">Ausgelesener Dokumentinhalt</span></summary><div class="wc-accordion__body"><pre id="document-source-text"></pre></div></details>
</div></section>
<?php endif; ?>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__title">Vorlagenwerte</h2></div><div class="wc-section__body"><div class="freight-template-grid">
<?php foreach(['name'=>'Bezeichnung','signatur'=>'Erkennungsbegriffe (mindestens einer)','auftraggeberGp'=>'Frachtzahler · Geschäftspartnernummer'] as $key=>$label): ?>
<label class="wc-field" for="document-<?= e($key) ?>"><span class="wc-field__label"><?= e($label) ?><?= in_array($key,['name','signatur'],true)?' *':'' ?></span><input class="uk-input" id="document-<?= e($key) ?>" value="<?= e($definition[$key]) ?>" maxlength="<?= $key==='auftraggeberGp'?12:500 ?>"<?= $key==='auftraggeberGp'?' inputmode="numeric"':' required' ?><?= $editable?'':' readonly' ?> aria-describedby="document-<?= e($key) ?>-error"><span class="wc-field__error" id="document-<?= e($key) ?>-error" hidden></span></label>
<?php endforeach; ?>
<div class="wc-field freight-template-customer"><label for="document-customer-search">Kunde aus WeConnect</label><input class="uk-input" id="document-customer-search" type="search" maxlength="200" value="<?= e($customer['name']??'') ?>"<?= $editable?'':' readonly' ?> aria-describedby="document-customer-search-error"><input type="hidden" id="document-customerId" value="<?= e($definition['customerId']) ?>" data-company-picker-hint="Nur Kundenverknüpfung; die Frachtzahlernummer bleibt unverändert." data-customer-initial="<?= e(json_encode($customer,JSON_THROW_ON_ERROR)) ?>"><span class="wc-field__error" id="document-customer-search-error" hidden></span></div>
<label class="wc-field" for="document-quelle"><span class="wc-field__label">Quellformat</span><input class="uk-input" id="document-quelle" value="<?= $definition['quelle']==='pdf'?'PDF':'Excel / Tabelle' ?>" readonly><span>Wird aus dem hochgeladenen Dokument übernommen.</span></label>
<label class="wc-field" for="document-modus"><span class="wc-field__label">PDF-Aufträge</span><select class="uk-select" id="document-modus"<?= $editable?'':' disabled' ?>><option value="dokument">Ein Auftrag je Dokument</option><option value="seite">Ein Auftrag je Seite</option></select><span>Für Tabellen entspricht jede Datenzeile einem Auftrag.</span></label>
<label class="wc-field" for="document-headerrow"><span class="wc-field__label">Tabellen-Kopfzeile</span><input class="uk-input" id="document-headerrow" type="number" min="1" max="100" value="<?= (int)$definition['headerrow'] ?>"<?= $editable?'':' readonly' ?> aria-describedby="document-headerrow-error"><span class="wc-field__error" id="document-headerrow-error" hidden></span></label>
<label class="wc-field" for="document-sheetIndex"><span class="wc-field__label">Tabellenblatt (Position)</span><input class="uk-input" id="document-sheetIndex" type="number" min="1" max="50" value="<?= (int)$definition['sheetIndex'] ?>"<?= $editable?'':' readonly' ?> aria-describedby="document-sheetIndex-error"><span class="wc-field__error" id="document-sheetIndex-error" hidden></span></label>
</div></div></section>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__title">Feldzuordnungen und Vorschau</h2></div><div class="wc-section__body">
<p>Automatische Vorschläge sind ungeprüft. Quellen sind Spaltenüberschriften oder Beschriftungen im PDF; mehrere Quellen werden mit | getrennt. Feste Werte gelten für alle künftigen Aufträge dieser Vorlage. Die Vorschau zeigt den ersten Auftrag.</p>
<datalist id="document-candidates"></datalist><div class="freight-template-grid">
<?php foreach(Documents::KEYS as $key): ?>
<fieldset class="uk-fieldset uk-margin-top" data-rule="<?= e($key) ?>"><legend class="uk-legend"><?= e(Templates::label($key)) ?> <span class="wc-badge wc-badge--neutral" id="document-origin-<?= e($key) ?>"></span></legend><div class="wc-stack wc-stack--vertical">
<label class="wc-field" for="document-rule-<?= e($key) ?>-art"><span class="wc-field__label">Übernahme</span><select class="uk-select" id="document-rule-<?= e($key) ?>-art"<?= $editable?'':' disabled' ?>><option value="leer">Leer lassen</option><option value="source">Aus dem Dokument</option><option value="fest">Fester Wert</option></select><span></span></label>
<label class="wc-field" for="document-rule-<?= e($key) ?>"><span class="wc-field__label">Quelle / fester Wert</span><input class="uk-input" id="document-rule-<?= e($key) ?>" list="document-candidates" maxlength="500"<?= $editable?'':' readonly' ?> aria-describedby="document-rule-<?= e($key) ?>-error"><span class="wc-field__error" id="document-rule-<?= e($key) ?>-error" hidden></span></label>
<label class="wc-field" for="document-rule-<?= e($key) ?>-zeilen"><span class="wc-field__label">PDF-Folgezeilen</span><select class="uk-select" id="document-rule-<?= e($key) ?>-zeilen"<?= $editable?'':' disabled' ?>><?php for($i=1;$i<=6;$i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?></select><span>Nur für Werte unter einer PDF-Beschriftung.</span></label>
<div class="wc-field"><span class="wc-field__label">Wert im Beispieldokument</span><output id="document-preview-<?= e($key) ?>">—</output><span></span></div>
</div></fieldset>
<?php endforeach; ?></div>
<?php if($editable): ?><div class="wc-actions uk-margin-top"><button class="uk-button uk-button-primary" id="document-save" type="submit">Geprüfte Vorlage speichern</button></div><?php endif; ?>
</div></section></form></div>
<script src="<?= e($asset('company-picker.js')) ?>" defer></script>
<script src="/vendor/freight-converter/xlsx-0.20.3.min.js" defer></script>
<script type="module" src="<?= e($asset('freight-converter-document-template.js')) ?>"></script>
<?php \page_end(); ?>
