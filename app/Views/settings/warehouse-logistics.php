<?php page_start('Lagerlogistik'); ?>
<div class="w-actionbar"><div><h1 class="w-page-title">Lagerlogistik</h1><p class="w-card-subtitle">Auswahlwerte für den Lagerlogistik-Baustein von <?= e($tenantName) ?> verwalten.</p></div></div>
<?php if(!empty($error)): ?><div class="uk-alert-danger" uk-alert><?= e($error) ?></div><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><div class="uk-alert-success" uk-alert>Lagerlogistik-Auswahlwerte wurden aktualisiert.</div><?php endif; ?>
<?php if(empty($configured)): ?><div class="uk-alert-warning" uk-alert>Für diesen Mandanten ist noch kein Lagerlogistik-Katalog gespeichert. Die angezeigten Modul-, Einheiten- und Lagerarten sind neutrale Ausgangswerte; Standorte und Leistungen werden nicht von Wenzel übernommen.</div><?php endif; ?>
<form method="post" class="w-form-panel" data-warehouse-settings-form novalidate><?= csrf_field() ?><input type="hidden" name="tenant_id" value="<?= (int)$tenantId ?>"><input type="hidden" name="revision" value="<?= (int)$revision ?>">
  <div data-location-section="internal"><input type="hidden" name="locations_payload" data-locations-payload><h2 class="w-section-title">Lagerstandorte und Auftragsmail</h2>
    <div class="wc-accordion-list" data-location-list>
      <?php $externalLocation=false; foreach($locations as $index=>$location) require __DIR__.'/warehouse-location-card.php'; ?>
    </div>
    <button type="button" class="uk-button uk-button-default uk-margin-top" data-add-location>Standort hinzufügen</button>
    <div class="uk-alert-danger uk-margin-top" role="alert" data-location-error hidden></div>
  </div>
  <div class="uk-margin-top" data-location-section="external"><input type="hidden" name="external_locations_payload" data-locations-payload><h2 class="w-section-title">Externe Lagerorte</h2>
    <div class="wc-accordion-list" data-location-list>
      <?php $externalLocation=true;foreach(($externalLocations??[]) as $externalIndex=>$location){$index='external-'.$externalIndex;require __DIR__.'/warehouse-location-card.php';}$externalLocation=false; ?>
    </div>
    <button type="button" class="uk-button uk-button-default uk-margin-top" data-add-location>Externen Lagerort hinzufügen</button>
    <div class="uk-alert-danger uk-margin-top" role="alert" data-location-error hidden></div>
  </div>
  <div class="uk-grid-small uk-margin-top" uk-grid>
    <div class="uk-width-1-2@m"><label>Inkludierte Services</label><textarea class="uk-textarea" data-editorjs="off" rows="10" name="services"><?= e(implode("\n",$services)) ?></textarea><div class="w-small w-muted">Ein Service pro Zeile.</div></div>
    <div class="uk-width-1-1"><hr><h3 class="w-section-title">Dropdowns im Lagermodul</h3></div>
    <div class="uk-width-1-1"><label>Modularten</label><textarea class="uk-textarea" data-editorjs="off" rows="9" name="module_types_text" spellcheck="false"><?= e($moduleTypesText) ?></textarea><div class="w-small w-muted">Format: <code>code | Bezeichnung | Hinweis</code>.</div></div>
    <div class="uk-width-1-1"><label>Einheiten / Berechnung</label><textarea class="uk-textarea" data-editorjs="off" rows="14" name="unit_options_text" spellcheck="false"><?= e($unitOptionsText) ?></textarea><div class="w-small w-muted">Format: <code>modul_code | einheit_code | Bezeichnung</code>.</div></div>
    <div class="uk-width-1-1"><label>Art der Lagerung</label><textarea class="uk-textarea" data-editorjs="off" rows="5" name="storage_types_text" spellcheck="false"><?= e($storageTypesText) ?></textarea><div class="w-small w-muted">Format: <code>Wert | Bezeichnung</code>.</div></div>
  </div><button class="uk-button w-primary uk-margin-top" data-save-settings disabled><span uk-icon="check"></span> Einstellungen speichern</button>
</form>
<template data-location-template="internal"><?php $index='__INDEX__';$location=['name'=>'','order_email'=>'','order_email_name'=>'','delivery_hours'=>App\Services\WarehouseDeliveryHours::normalize(null)];require __DIR__.'/warehouse-location-card.php'; ?></template>
<template data-location-template="external"><?php $externalLocation=true;$index='external-__INDEX__';$location=['name'=>'','address'=>'','delivery_hours'=>App\Services\WarehouseDeliveryHours::normalize(null)];require __DIR__.'/warehouse-location-card.php';$externalLocation=false; ?></template>
<section class="wc-section uk-margin-top"><header class="wc-section__header"><h2 class="wc-section__title">Änderungshistorie</h2></header><div class="wc-section__body"><p class="w-small w-muted">Letzte 20 Speicherungen für <?= e($tenantName) ?> · Serverzeit.</p>
<?php if(empty($history)): ?><p class="w-muted">Noch keine Änderungen über diese Mandantenpflege.</p><?php else: ?><ul><?php foreach($history as $event): ?><li><?= e($event['occurred_at']) ?> · Benutzer #<?= (int)$event['actor_id'] ?> · Lagerlogistik-Katalog gespeichert</li><?php endforeach; ?></ul><?php endif; ?>
</div></section>
<script defer src="/assets/admin/warehouse-location-settings.js?v=<?= e(substr((string)hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/warehouse-location-settings.js'),0,12)) ?>"></script>
<?php page_end(); ?>
