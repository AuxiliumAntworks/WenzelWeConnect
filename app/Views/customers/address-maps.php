<?php declare(strict_types=1);
$customerAddressMaps=$customerAddressMaps??[];
?>
<section class="uk-margin-top" aria-label="Gespeicherte Adresskarten">
<?php if(isset($_GET['map_deleted'])): ?><p role="status" class="uk-text-success">Die Karte und ihre Rohdaten wurden gelöscht.</p><?php endif; ?>
<?php if(isset($_GET['map_delete_error'])): ?><p role="alert" class="uk-text-danger"><?= e((string)$_GET['map_delete_error']) ?></p><?php endif; ?>
<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px">
<div><h4 class="uk-margin-remove">Adresskarten <span class="uk-badge"><?= count($customerAddressMaps) ?></span></h4><p class="w-small w-muted uk-margin-small-top">Gespeicherte Kartenstände mit Standortliste. In Angeboten und Leads unter „Dokumente“ auswählbar.</p></div>
<a class="uk-button uk-button-default uk-button-small" href="/system/tools/address-map?customer_id=<?= (int)$id ?>" target="_blank" rel="noopener"><span uk-icon="location"></span> Adresskarten öffnen</a>
</div>
<?php if($customerAddressMaps): ?>
<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Karte</th><th>Gespeichert</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
<?php foreach($customerAddressMaps as $customerMap): ?>
<tr id="customer-address-map-<?= (int)$customerMap['id'] ?>"><td><strong><?= e($customerMap['title']) ?></strong></td><td><?= e(date('d.m.Y H:i:s',strtotime($customerMap['created_at']))) ?></td><td class="uk-text-right"><div class="w-table-actions">
<a class="uk-button uk-button-default uk-button-small" href="/system/tools/address-map?customer_id=<?= (int)$id ?>&amp;map_id=<?= (int)$customerMap['id'] ?>" target="_blank" rel="noopener">Karte öffnen</a>
<form method="post" action="/system/tools/address-map/pdf" target="_blank" rel="noopener"><?= csrf_field() ?><input type="hidden" name="map_id" value="<?= (int)$customerMap['id'] ?>"><button type="submit" class="uk-button uk-button-default uk-button-small"><span uk-icon="file-pdf"></span> PDF</button></form>
<?php if(!empty($permissions['customers.edit'])): ?>
<a class="uk-button uk-button-default uk-button-small" href="/system/tools/address-map/lead?map_id=<?= (int)$customerMap['id'] ?>">Lead zuordnen</a>
<form method="post" action="/system/tools/address-map/delete" onsubmit="return confirm('Karte mit Standorttabelle dauerhaft löschen? In Angeboten oder Leads verwendete Karten können nicht gelöscht werden.');">
<?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$id ?>"><input type="hidden" name="map_id" value="<?= (int)$customerMap['id'] ?>">
<button type="submit" class="wc-button wc-button--danger wc-button--small"><span uk-icon="trash"></span> Karte löschen</button>
</form>
<?php endif; ?>
</div></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php else: ?><p class="w-small w-muted">Noch keine Adresskarte bei diesem Kunden gespeichert.</p><?php endif; ?>
</section>
