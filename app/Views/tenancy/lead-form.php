<?php
use App\Admin\Ui;
page_start($edit?'Lead bearbeiten':'Lead anlegen','Anfrage');
$action='/system/leads/'.($edit?'edit':'create').'?'.http_build_query(['tenant'=>$tenant]+($edit?['id'=>$id]:[]));
?>
<section class="wc-section">
<header class="wc-section__header"><h2 class="wc-section__title">Anfrage</h2></header>
<div class="wc-section__body">
<p class="wc-field__help">Neue Anfragen erhalten den Status „Offen“. Du wirst als zuständige Person eingetragen.</p>
<form method="post" action="<?= e($action) ?>" class="wc-stack wc-stack--vertical" data-tenant-lead-form>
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
<?= Ui::textField('subject','Betreff',(string)$lead['subject'],['required'=>true,'maxlength'=>255]) ?>
<label class="wc-field" for="tenant-lead-description"><span class="wc-field__label">Beschreibung</span>
<textarea id="tenant-lead-description" class="wc-textarea" name="description" rows="8" maxlength="10000"><?= e($lead['description']??'') ?></textarea></label>
<div class="wc-stack">
<?= Ui::button('Speichern','','primary','check',['type'=>'submit']) ?>
<?= Ui::button('Abbrechen',$edit?'/system/leads/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]):'/system/customers','secondary') ?>
</div>
</form>
</div>
</section>
<script src="/assets/admin/tenant-lead-form.js" defer></script>
<?php page_end(); ?>
