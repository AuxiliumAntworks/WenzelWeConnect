<?php use App\Admin\Ui; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Status ändern</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p class="wc-field__help">Vorbereitende Status für noch nicht versendete oder zur Freigabe vorgelegte Angebote. Versand-, Freigabe- und Abschlussstatus folgen mit den zugehörigen Fachabläufen.</p>
<?php if(isset($_GET['status_saved'])): Ui::alertSaved(); endif; ?>
<form method="post" action="/system/offers/status-update" class="wc-stack">
<?= csrf_field() ?><?php foreach($statusFields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<label class="wc-field" for="tenant-offer-status"><span class="wc-field__label">Angebotsstatus</span><select class="wc-select" name="status" id="tenant-offer-status"><?php foreach($statusOptions as $key=>$label): ?><option value="<?= e($key) ?>" <?= $offer['status']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<?= Ui::button('Status speichern','','secondary','check',['type'=>'submit']) ?></form>
</div></section>
