<?php declare(strict_types=1);
if(!($addressMapsReady??false))return;
// Paket C-II-d (D12, 12.11.2026): the map tool is not released for further tenants; shown disabled like on the customer page.
$mapsToolOpen=\App\Http\TenantAreaBoundary::opens('/system/tools/address-map');
$mapsToolClosed=$mapsToolOpen?'':' disabled title="Im aktuellen Mandanten noch nicht freigegeben"';
?>
<section class="wc-card uk-margin-top">
<div class="wc-card__header"><div><h3 class="wc-card__title">Adresskarten im Angebots-PDF</h3><p class="wc-card__subtitle">Gespeicherte Kundenkarten als zusätzliche Seiten mit Standortliste und Angebotsbriefpapier.</p></div></div>
<div class="wc-card__body">
<?php if(isset($_GET['map_saved'])): ?><p role="status">Die Kartenauswahl wurde gespeichert.</p><?php endif; ?>
<?php if(isset($_GET['map_error'])): ?><p class="uk-text-danger" role="alert"><?= e((string)$_GET['map_error']) ?></p><?php endif; ?>
<?php if(\App\Auth\Auth::can('customers.view')): ?>
<div class="wc-actions uk-margin-bottom"><?php if($mapsToolOpen): ?><a class="wc-button wc-button--secondary" href="/system/tools/address-map?customer_id=<?= (int)$documentOffer['customer_id'] ?>" target="_blank" rel="noopener"><span uk-icon="location"></span> Kundenkarten öffnen</a><?php else: ?><button class="wc-button wc-button--secondary" type="button"<?= $mapsToolClosed ?>><span uk-icon="lock"></span> Kundenkarten öffnen</button><?php endif; ?></div>
<?php if(\App\Auth\Auth::can('offers.edit')): ?>
<form method="post" action="/system/offers/address-map" class="wc-actions uk-margin-bottom">
<?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$offerId ?>">
<label class="wc-field"><span>Kundenkarte</span><select class="wc-select" name="map_id" required><option value="">Karte auswählen</option><?php $used=array_column($offerAddressMaps,'id');foreach($customerAddressMaps as $savedMap):if(in_array($savedMap['id'],$used))continue; ?><option value="<?= (int)$savedMap['id'] ?>"><?= e($savedMap['title'].' · '.$savedMap['created_at']) ?></option><?php endforeach; ?></select></label>
<button class="wc-button wc-button--primary" type="submit">Ins Angebots-PDF übernehmen</button>
</form>
<?php endif;endif; ?>
<?php if(!$offerAddressMaps): ?><p>Noch keine Karte ausgewählt.</p><?php endif; ?>
<?php foreach($offerAddressMaps as $savedMap): ?>
<div class="wc-actions uk-margin-small-bottom"><strong><?= e($savedMap['title']) ?></strong><span><?= e($savedMap['created_at']) ?></span>
<?php if(\App\Auth\Auth::can('customers.view')): ?><?php if($mapsToolOpen): ?><a class="wc-button wc-button--secondary" href="/system/tools/address-map?customer_id=<?= (int)$savedMap['customer_id'] ?>&amp;map_id=<?= (int)$savedMap['id'] ?>" target="_blank" rel="noopener">Karte ansehen</a><?php else: ?><button class="wc-button wc-button--secondary" type="button"<?= $mapsToolClosed ?>><span uk-icon="lock"></span> Karte ansehen</button><?php endif; ?>
<?php if(\App\Auth\Auth::can('offers.edit')): ?><form method="post" action="/system/offers/address-map"><?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$offerId ?>"><input type="hidden" name="map_id" value="<?= (int)$savedMap['id'] ?>"><input type="hidden" name="action" value="remove"><button class="wc-button wc-button--secondary" type="submit">Aus Angebot entfernen</button></form><?php endif;endif; ?>
</div>
<?php endforeach; ?>
</div></section>
