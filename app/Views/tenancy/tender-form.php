<?php
use App\Admin\Ui;
if(empty($embedded))page_start($edit?'Ausschreibung bearbeiten':'Ausschreibung anlegen','Ausschreibungen');
$action='/system/tenders/'.($edit?'edit':'create').'?'.http_build_query(['tenant'=>$tenant]+($edit?['id'=>$id]:[]));
?>
<link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css">
<link rel="stylesheet" href="/assets/admin/tenant-tender-form.css?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tenant-tender-form.css'),0,16)) ?>">
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Ausschreibung</h2></header><div class="wc-section__body">
<form method="post" action="<?= e($action) ?>" class="wc-stack wc-stack--vertical" data-tender-status-form data-current-status="<?= e($row['status_code']) ?>" data-tenant-tender-form data-tenant="<?= (int)$tenant ?>">
<?= csrf_field() ?>
<?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<input type="hidden" name="customer_id" id="tenant-tender-customer" value="<?= (int)($customer['id']??0) ?>">
<div class="wc-form-grid">
<div data-tenant-tender-picker data-initial="<?= e(json_encode($customer,JSON_THROW_ON_ERROR)) ?>"><?= Ui::textField('customer_search','Unternehmen *','',['id'=>'tenant-tender-customer-search','autocomplete'=>'off']) ?></div>
<div data-tenant-tender-contacts data-multiple="<?= !empty($contactsReady)?'1':'0' ?>" data-initial="<?= e(json_encode($contacts??[],JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="customer_contact_id" value="<?= (int)($row['customer_contact_id']??0) ?>">
<?php if(!empty($contactsReady)): ?><input type="hidden" name="customer_contact_ids[]" value=""><?php endif; ?>
<?= Ui::textField('contact_search','Ansprechpartner','',['autocomplete'=>'off']) ?>
<div data-tender-selected-contacts aria-live="polite"></div>
<p class="wc-field__help">Nur Ansprechpartner des gewählten Unternehmens.<?= !empty($contactsReady)?' Mehrfachauswahl möglich; der erste Kontakt ist der Hauptansprechpartner.':'' ?></p>
</div>
</div>
<div class="wc-form-grid wc-tender-form-pair">
<div class="wc-stack wc-stack--vertical">
<?= Ui::textField('title','Titel',(string)$row['title'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field" for="tender-description"><span class="wc-field__label">Beschreibung</span><textarea id="tender-description" class="wc-textarea" name="description" rows="8" maxlength="10000"><?= e($row['description']) ?></textarea></label>
<label class="wc-field" for="tender-category"><span class="wc-field__label">Kategorie</span><select class="wc-select" id="tender-category" name="category_code">
<?php foreach($categories as $value=>$text): ?><option value="<?= e($value) ?>"<?= (string)($row['category_code']??'')===(string)$value?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
</div>
<div class="wc-stack wc-stack--vertical">
<div data-tender-processor data-initial="<?= e(json_encode($processor??['id'=>0,'name'=>''],JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="processor_contact_id" value="<?= (int)($processor['id']??0) ?>">
<?= Ui::textField('processor_search','Innendienst','',['autocomplete'=>'off']) ?>
</div>
<?= Ui::textField('submission_deadline','Einreichfrist',empty($row['submission_deadline'])?'':substr(str_replace(' ','T',$row['submission_deadline']),0,16),['type'=>'datetime-local']) ?>
<div class="wc-form-grid">
<?php if(!empty($embedded)): ?><input type="hidden" name="priority_code" value="<?= e($row['priority_code']) ?>"><?php endif; ?>
<?php foreach(['status_code'=>['Status',$statuses],'priority_code'=>['Priorität',['low'=>'Niedrig','normal'=>'Normal','high'=>'Hoch','urgent'=>'Dringend']]] as $name=>[$label,$options]): if(!empty($embedded)&&$name==='priority_code')continue; ?>
<label class="wc-field<?= !empty($embedded)?' wc-form-grid__full':'' ?>" for="tender-<?= e($name) ?>"><span class="wc-field__label"><?= e($label) ?></span><select class="wc-select" id="tender-<?= e($name) ?>" name="<?= e($name) ?>" required>
<?php foreach($options as $value=>$text): ?><option value="<?= e($value) ?>"<?= $row[$name]===$value?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
</div>
<?php require __DIR__.'/tender-status-reason.php'; ?>
</div>
</div>
<?php if(isset($submissionData)): ?>
<div class="wc-form-grid wc-form-grid--pickers">
<div><label class="wc-field" for="tender-submission-type"><span class="wc-field__label">Art der Abgabe</span><select class="wc-select" id="tender-submission-type" name="submission_type" data-tender-submission-type>
<?php foreach([''=>'Bitte wählen','portal'=>'Portal','mail'=>'Mail','other'=>'Sonstiges'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $submissionData['submission_type']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
</select></label></div>
<div data-tender-mail-field><?= Ui::textField('submission_email','E-Mail-Adresse für die Abgabe',(string)$submissionData['submission_email'],['id'=>'tender-submission-email','type'=>'email','maxlength'=>254,'autocomplete'=>'off']) ?></div>
</div>
<?php endif; ?>
<?php if(isset($portalData)): ?>
<div class="wc-form-grid" data-tender-portal-fields>
<label class="wc-field" for="tender-portal-id"><span class="wc-field__label">Portal des Unternehmens</span><select class="wc-select" id="tender-portal-id" name="portal_id" data-tender-portal-select>
<option value="0">Portal manuell erfassen</option>
<?php foreach(($portals??[]) as $portal): ?><option value="<?= (int)$portal['id'] ?>" data-url="<?= e($portal['url']) ?>"<?= (int)($portalData['portal_id']??0)===(int)$portal['id']?' selected':'' ?><?= empty($portal['is_active'])&&(int)($portalData['portal_id']??0)!==(int)$portal['id']?' disabled':'' ?>><?= e($portal['name'].(empty($portal['is_active'])?' (inaktiv)':'')) ?></option><?php endforeach; ?>
</select><span class="wc-field__help" data-tender-portal-help>Vorhandenes Portal verknüpfen oder neue Portaldaten eingeben. Neue Einträge werden beim Speichern dem Unternehmen und dieser Ausschreibung zugeordnet.</span></label>
<?= Ui::textField('tender_link','Link zur Ausschreibung',(string)$portalData['tender_link'],['type'=>'url','maxlength'=>2048]) ?>
<?= Ui::textField('portal_username','Benutzername Portal',(string)$portalData['portal_username'],['autocomplete'=>'off','maxlength'=>255,'data-tender-manual-input'=>'1']) ?>
<?= Ui::textField('portal_password','Passwort Portal','',['type'=>'password','autocomplete'=>'new-password','maxlength'=>4096,'data-tender-manual-input'=>'1']) ?>
<?php if($portalData['has_password']): ?><div data-tender-manual-portal><p class="wc-field__help">Passwort ist verschlüsselt gespeichert. Leer lassen, um es beizubehalten.</p><label><input type="checkbox" class="uk-checkbox" name="clear_portal_password" value="1"> Gespeichertes Passwort entfernen</label></div><?php endif; ?>
</div>
<?php endif; ?>
<p class="wc-field__help" data-status-stop>Bei „Nicht angeboten“ werden offene Preisanfragen und Freigaben beendet sowie aktive Kundenlinks widerrufen. Dokumente und Nachweise bleiben erhalten. Ein bereits gestarteter Versand kann nicht zurückgerufen werden.</p>
<p class="wc-field__help">Zeitzone: Europe/Vienna. Freigabe und Abgabe werden über ihre Fachabläufe dokumentiert.</p>
<div class="wc-stack"><?= Ui::button('Speichern','','primary','check',['type'=>'submit']) ?><?= Ui::button('Abbrechen','/system/tenders'.($edit?'/show?id='.$id.'&tenant='.$tenant:'?tenant='.$tenant),'secondary') ?></div>
</form></div></section>
<script src="/assets/admin/tenant-tender-form.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tenant-tender-form.js'),0,16)) ?>" defer></script>
<script src="/assets/admin/tender-status.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-status.js'),0,16)) ?>" defer></script>
<?php if(empty($embedded))page_end(); ?>
