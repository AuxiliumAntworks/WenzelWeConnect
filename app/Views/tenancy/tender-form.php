<?php
use App\Admin\Ui;
page_start($edit?'Ausschreibung bearbeiten':'Ausschreibung anlegen','Ausschreibungen');
$action='/system/tenders/'.($edit?'edit':'create').'?'.http_build_query(['tenant'=>$tenant]+($edit?['id'=>$id]:[]));
?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Ausschreibung</h2></header><div class="wc-section__body">
<form method="post" action="<?= e($action) ?>" class="wc-stack wc-stack--vertical" data-tenant-tender-form data-tenant="<?= (int)$tenant ?>">
<?= csrf_field() ?>
<?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<input type="hidden" name="customer_id" id="tenant-tender-customer" value="<?= (int)($customer['id']??0) ?>">
<?php if($edit): ?><p>Unternehmen: <strong><?= e($customer['name']) ?></strong></p>
<?php else: ?>
<div data-tenant-tender-picker data-initial="<?= e(json_encode($customer,JSON_THROW_ON_ERROR)) ?>"><?= Ui::textField('customer_search','Unternehmen','',['id'=>'tenant-tender-customer-search','autocomplete'=>'off']) ?></div>
<?php endif; ?>
<div data-tenant-tender-person="contact" data-initial="<?= e(json_encode($contact,JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="customer_contact_id" value="<?= (int)($contact['id']??0) ?>">
<?= Ui::textField('contact_search','Ansprechpartner','',['autocomplete'=>'off']) ?></div>
<?= Ui::textField('title','Titel',(string)$row['title'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field" for="tender-description"><span class="wc-field__label">Beschreibung</span><textarea id="tender-description" class="wc-textarea" name="description" rows="8" maxlength="10000"><?= e($row['description']) ?></textarea></label>
<?php foreach(['status_code'=>['Status',$statuses],'priority_code'=>['Priorität',['low'=>'Niedrig','normal'=>'Normal','high'=>'Hoch','urgent'=>'Dringend']]] as $name=>[$label,$options]): ?>
<label class="wc-field" for="tender-<?= e($name) ?>"><span class="wc-field__label"><?= e($label) ?></span><select class="wc-select" id="tender-<?= e($name) ?>" name="<?= e($name) ?>" required>
<?php foreach($options as $value=>$text): ?><option value="<?= e($value) ?>"<?= $row[$name]===$value?' selected':'' ?>><?= e($text) ?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<?= Ui::textField('submission_deadline','Einreichfrist',empty($row['submission_deadline'])?'':substr(str_replace(' ','T',$row['submission_deadline']),0,16),['type'=>'datetime-local']) ?>
<p class="wc-field__help">Zeitzone: Europe/Vienna. Freigabe und Abgabe werden über ihre Fachabläufe dokumentiert.</p>
<div class="wc-stack"><?= Ui::button('Speichern','','primary','check',['type'=>'submit']) ?><?= Ui::button('Abbrechen','/system/tenders'.($edit?'/show?id='.$id.'&tenant='.$tenant:'?tenant='.$tenant),'secondary') ?></div>
</form></div></section>
<script src="/assets/admin/tenant-tender-form.js" defer></script>
<?php page_end(); ?>
