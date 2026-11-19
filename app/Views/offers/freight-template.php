<?php declare(strict_types=1);

page_start('Leere Frachtmatrix herunterladen', 'Excel-Vorlage für ein vorhandenes Zonenmodell erstellen');

$backUrl = $offerId > 0
    ? '/system/offers/freight/?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId
    : '/system/offers';

echo '<div class="w-actionbar"><div><h2 class="w-card-title">Leere Matrix herunterladen</h2><p class="w-card-subtitle">Zonenmodell und Lademittel auswählen und anschließend eine leere XLSX-Vorlage erzeugen.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="'.e($backUrl).'">Zurück</a></div></div>';

if (!empty($downloadError)) {
    echo '<div class="uk-alert-danger" uk-alert><strong>Vorlage konnte nicht erstellt werden.</strong><br>'.e((string)$downloadError).'</div>';
}
if (!$zoneModels) {
    echo '<div class="uk-alert-warning" uk-alert>Keine aktiven Zonenmodelle mit Zonen gefunden.</div>';
}
if (!$palletTypes) {
    echo '<div class="uk-alert-warning" uk-alert>Keine aktiven Lademittel gefunden.</div>';
}

echo '<section class="uk-card uk-card-default uk-card-body w-card">';
echo '<form method="get" action="/system/offers/freight-template" class="uk-grid-small uk-flex-bottom" uk-grid>';
echo '<input type="hidden" name="offer_id" value="'.(int)$offerId.'">';
echo '<input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'">';
echo '<input type="hidden" name="download" value="xlsx">';
echo '<div class="uk-width-1-1 uk-width-2-5@m"><label>Zonenmodell</label><select class="uk-select" name="template_zone_model_id" required><option value="">Zonenmodell wählen</option>';
foreach ($zoneModels as $model) {
    $modelId = (int)($model['id'] ?? 0);
    $label = trim((string)($model['country_code'] ?? '')).' · '.trim((string)($model['name'] ?? ('Modell '.$modelId)));
    $sender = trim((string)($model['sender_location_label'] ?? ''));
    if ($sender !== '') { $label .= ' · '.$sender; }
    $label .= ' · '.(int)($model['zone_count'] ?? 0).' Zonen';
    echo '<option value="'.$modelId.'"'.selected($selectedZoneModelId, $modelId).'>'.e($label).'</option>';
}
echo '</select></div>';
echo '<div class="uk-width-1-1 uk-width-1-4@m"><label>Lademittel</label><select class="uk-select" name="template_load_unit_code" required>';
foreach (\App\Services\LoadUnitOptionOrder::sortRows($palletTypes, [\App\Services\FreightMatrixCatalogService::class, 'palletTypeSelectLabel']) as $palletType) {
    $code = trim((string)($palletType['code'] ?? ''));
    if ($code === '') { continue; }
    echo '<option value="'.e($code).'"'.selected($selectedLoadUnit, $code).'>'.e(\App\Services\FreightMatrixCatalogService::palletTypeSelectLabel($palletType)).'</option>';
}
echo '</select></div>';
echo '<div class="uk-width-1-2 uk-width-1-6@m"><label>Preiszeilen</label><input class="uk-input" type="number" min="1" max="200" name="template_price_rows" value="'.(int)$priceRows.'"></div>';
echo '<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="template_weight_tiers" value="1"'.checked($weightTiers).'> Gewichtsspalten von/bis aktivieren <span class="w-small w-muted">(Paketpreisliste: jede Zeile verwendet 1 Lademittel)</span></label></div>';
echo '<div class="uk-width-1-1"><button class="uk-button w-primary"'.((!$zoneModels || !$palletTypes) ? ' disabled' : '').'><span uk-icon="download"></span> XLSX-Vorlage herunterladen</button></div>';
echo '</form></section>';

page_end();
