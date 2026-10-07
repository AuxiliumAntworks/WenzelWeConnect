<?php declare(strict_types=1);
if(!($leadAddressMapData['ready']??false))return;
?>
<section class="uk-margin-bottom" aria-label="Adresskarten im Lead">
<h3>Adresskarten</h3>
<?php if(isset($_GET['map_saved'])): ?><p role="status" class="uk-text-success">Die Kartenzuordnung wurde gespeichert.</p><?php endif; ?>
<?php if(isset($_GET['map_error'])): ?><p role="alert" class="uk-text-danger"><?= e((string)$_GET['map_error']) ?></p><?php endif; ?>
<?php if($leadAddressMapData['canEdit'] && $leadAddressMapData['available']): ?>
<form method="post" action="/system/leads/address-map" class="wc-actions uk-margin-bottom">
<?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="lead_id" value="<?= (int)$leadId ?>">
<label class="wc-field"><span>Gespeicherte Kundenkarte</span><select class="wc-select" name="map_id" required><option value="">Karte auswählen</option><?php foreach($leadAddressMapData['available'] as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e($item['title'].' · '.$item['created_at']) ?></option><?php endforeach; ?></select></label>
<button type="submit" class="wc-button wc-button--primary">Karte zuordnen</button>
</form>
<?php endif; ?>
<?php if(!$leadAddressMapData['assigned']): ?><p class="w-muted">Noch keine Adresskarte zugeordnet.</p><?php endif; ?>
<?php foreach($leadAddressMapData['assigned'] as $item): ?>
<div class="w-lead-document"><div><div class="w-lead-document-name"><?= e($item['title']) ?></div><div class="w-lead-document-meta"><?= e($item['created_at']) ?></div></div><div class="w-lead-document-actions">
<a class="wc-button wc-button--secondary wc-button--small" href="/system/tools/address-map?customer_id=<?= (int)$item['customer_id'] ?>&amp;map_id=<?= (int)$item['id'] ?>" target="_blank" rel="noopener"><span uk-icon="external-link"></span> Karte öffnen</a>
<form method="post" action="/system/tools/address-map/pdf" target="_blank" rel="noopener"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="map_id" value="<?= (int)$item['id'] ?>"><button type="submit" class="wc-button wc-button--secondary wc-button--small"><span uk-icon="file-pdf"></span> PDF</button></form>
<?php if($leadAddressMapData['canEdit']): ?><form method="post" action="/system/leads/address-map"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="lead_id" value="<?= (int)$leadId ?>"><input type="hidden" name="map_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="action" value="remove"><button type="submit" class="wc-button wc-button--secondary wc-button--small">Zuordnung entfernen</button></form><?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if($leadAddressMapData['canEdit'] && !empty($lead['customer_id'])): ?><p class="uk-margin-small-top"><a href="/system/tools/address-map?customer_id=<?= (int)$lead['customer_id'] ?>" target="_blank" rel="noopener">Kundenkarte erstellen oder bearbeiten <span uk-icon="external-link"></span></a></p><?php endif; ?>
</section>
