<?php declare(strict_types=1);
page_start('Karte einem Lead zuordnen'); ?>
<div class="w-actionbar"><h2 class="w-card-title">Lead zuordnen</h2><a class="uk-button uk-button-default" href="<?= isset($map) ? '/system/customers/show?id='.(int)$map['customer_id'].'#customer-tab-documents' : '/system/tools/address-map' ?>"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a></div>
<section class="wc-section uk-margin-top"><div class="wc-section__body">
<?php if(isset($error)): ?><p role="alert" class="uk-text-danger"><?= e($error) ?></p>
<?php else: ?>
<h3><?= e($map['title']) ?></h3><p><?= e($map['customer_name']) ?> · <?= e($map['created_at']) ?></p>
<?php if($leads): ?>
<form method="post" action="/system/leads/address-map" class="wc-actions">
<?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="map_id" value="<?= (int)$map['id'] ?>">
<label class="wc-field"><span>Lead</span><select name="lead_id" class="wc-select" required><option value="">Lead auswählen</option><?php foreach($leads as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e($item['subject']) ?> · #<?= (int)$item['id'] ?></option><?php endforeach; ?></select></label>
<button type="submit" class="wc-button wc-button--primary">Karte zuordnen</button>
</form>
<?php else: ?><p>Für diesen Kunden gibt es keinen weiteren Lead, dem die Karte zugeordnet werden kann.</p><?php endif; ?>
<?php endif; ?>
</div></section>
<?php page_end(); ?>
