<?php
use App\Admin\Ui;
page_start($edit?'Lead bearbeiten':'Lead anlegen','Lead');
$action='/system/leads/'.($edit?'edit':'create').'?'.http_build_query(['tenant'=>$tenant]+($edit?['id'=>$id]:[]));
?>
<section class="wc-section">
<header class="wc-section__header"><h2 class="wc-section__title">Lead</h2></header>
<div class="wc-section__body">
<p class="wc-field__help">Art, Bearbeitungsstand und nächste Schritte festhalten. Termine gelten in der Zeitzone Europe/Vienna; eine Outlook-Einladung wird hier nicht versendet.</p>
<form method="post" action="<?= e($action) ?>" class="wc-stack wc-stack--vertical" data-tenant-lead-form data-tenant="<?= (int)$tenant ?>">
<?= csrf_field() ?>
<?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<input type="hidden" name="customer_id" id="tenant-lead-customer" value="<?= (int)($customer['id']??0) ?>">
<?php if($edit): ?>
<p>Unternehmen: <strong><?= e($customer['name']) ?></strong></p>
<?php else: ?>
<div data-tenant-lead-picker data-tenant="<?= (int)$tenant ?>" data-initial="<?= e(json_encode($customer,JSON_THROW_ON_ERROR)) ?>">
<?= Ui::textField('customer_search','Unternehmen','',['id'=>'tenant-lead-customer-search','autocomplete'=>'off']) ?>
</div>
<?php endif; ?>
<?php foreach(['responsible'=>['Zuständig','responsible_user_id',$responsible],'contact'=>['Ansprechpartner','customer_contact_id',$contact]] as $kind=>[$label,$name,$initial]): ?>
<div data-tenant-lead-person="<?= e($kind) ?>" data-initial="<?= e(json_encode($initial,JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="<?= e($name) ?>" value="<?= (int)($initial['id']??0) ?>">
<?= Ui::textField($kind.'_search',$label,'',['autocomplete'=>'off']) ?>
</div>
<?php endforeach; ?>
<?php if(!empty($contactsEnabled)): ?>
<div data-tenant-lead-more-contacts data-initial="<?= e(json_encode($additionalContacts??[],JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="<?= e(\App\Services\LeadContactService::MARKER) ?>" value="1">
<input type="hidden" data-tenant-lead-more-value value="">
<?= Ui::textField('more_contact_search','Weitere Ansprechpartner','',['autocomplete'=>'off']) ?>
<div data-tenant-lead-more-list aria-live="polite"></div>
</div>
<?php endif; ?>
<?php foreach(['lead_type_code' =>['Art',$types,'request'],'status_code'=>['Status',$statuses,'open']] as $name=>[$label,$options,$default]): ?>
<label class="wc-field" for="tenant-lead-<?= e($name) ?>"><span class="wc-field__label"><?= e($label) ?></span>
<select class="wc-select" id="tenant-lead-<?= e($name) ?>" name="<?= e($name) ?>" required>
<?php foreach($options as $value=>$text): ?><option value="<?= e($value) ?>"<?= ($lead[$name]??$default)===$value?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?>
</select></label>
<?php endforeach; ?>
<?= Ui::textField('subject','Betreff',(string)$lead['subject'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field" for="tenant-lead-description"><span class="wc-field__label">Beschreibung</span>
<textarea id="tenant-lead-description" class="wc-textarea" name="description" rows="8" maxlength="10000"><?= e($lead['description']??'') ?></textarea></label>
<?php foreach(['start_at'=>'Beginn','end_at'=>'Ende','follow_up_at'=>'Wiedervorlage'] as $name=>$label): ?>
<?= Ui::textField($name,$label,empty($lead[$name])?'':substr(str_replace(' ','T',$lead[$name]),0,16),['type'=>'datetime-local']) ?>
<?php endforeach; ?>
<?= Ui::textField('location','Ort',(string)($lead['location']??''),['maxlength'=>255]) ?>
<label class="wc-field" for="tenant-lead-result"><span class="wc-field__label">Ergebnis / nächster Schritt</span>
<textarea id="tenant-lead-result" class="wc-textarea" name="result_text" rows="4" maxlength="10000"><?= e($lead['result_text']??'') ?></textarea></label>
<label class="wc-field" for="tenant-lead-entry"><span class="wc-field__label">Neue Verlaufsnotiz</span>
<textarea id="tenant-lead-entry" class="wc-textarea" name="entry_text" rows="4" maxlength="10000"></textarea>
<span class="wc-field__help">Wird beim Speichern als zusätzlicher Eintrag im Verlauf abgelegt.</span></label>
<div class="wc-stack">
<?= Ui::button('Speichern','','primary','check',['type'=>'submit']) ?>
<?= Ui::button('Abbrechen',$edit?'/system/leads/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]):'/system/customers','secondary') ?>
</div>
</form>
</div>
</section>
<script src="/assets/admin/tenant-lead-form.js?v=<?= e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/tenant-lead-form.js'), 0, 12)) ?>" defer></script>
<?php page_end(); ?>
