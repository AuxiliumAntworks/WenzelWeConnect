<?php
declare(strict_types=1);

use App\Services\FreightMatrixCatalogService;

\page_start('Preis-Matrizen', 'Schlanke Auswahl statt überladener Komplettmaske: erst filtern, dann genau eine Matrix bearbeiten.');
\alert_saved();
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Preis-Matrizen</h2><p class="w-card-subtitle">Matrixpflege in 3 Schritten: Zonenmodell finden, Matrix auswählen, Preise bearbeiten.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/zone-models"><span uk-icon="location"></span> Zonenmodelle</a><a class="uk-button uk-button-default" href="/system/settings/package-sizes"><span uk-icon="grid"></span> Lademittel</a><a class="uk-button uk-button-default" href="/system/settings/freight-import"><span uk-icon="upload"></span> Import</a><a class="uk-button w-primary" href="/system/settings/tariffs"><span uk-icon="plus"></span> Neue Matrix</a></div></div>';
echo '<form method="get" class="w-form-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
echo '<div class="uk-width-1-6@l"><label>Land</label><select class="uk-select" name="country"><option value="">Alle</option>';
foreach ($countries as $country) {
    $countryCode = (string)($country['country_code'] ?? '');
    if ($countryCode === '') { continue; }
    echo '<option value="'.\e($countryCode).'"'.\selected($filterCountry, $countryCode).'>'.\e($countryCode).'</option>';
}
echo '</select></div><div class="uk-width-1-4@l"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id"><option value="0">Alle</option>';
foreach ($zoneModels as $zoneModel) {
    $label = trim(($zoneModel['country_code'] ?? '').' · '.($zoneModel['name'] ?? '').(($zoneModel['sender_location_label'] ?? '') ? ' · '.$zoneModel['sender_location_label'] : ''));
    echo '<option value="'.(int)$zoneModel['id'].'"'.\selected($filterZoneModel, (int)$zoneModel['id']).'>'.\e($label).'</option>';
}
echo '</select></div><div class="uk-width-1-4@l"><label>Lademittel</label><select class="uk-select" name="loading_unit"><option value="">Alle</option>';
foreach (\App\Services\LoadUnitOptionOrder::sortRows($loadingUnits, static fn(array $row): string => (string)(($row['name'] ?? '') ?: ($row['code'] ?? ''))) as $loadingUnit) {
    $code = (string)($loadingUnit['code'] ?? '');
    if ($code === '') { continue; }
    $label = (string)($loadingUnit['name'] ?: $code);
    echo '<option value="'.\e($code).'"'.\selected($filterLoading, $code).'>'.\e($label).'</option>';
}
echo '</select></div><div class="uk-width-expand@l"><label>Suche</label><input class="uk-input" name="q" value="'.\e($q).'" placeholder="Matrix, Standort, Beschreibung"></div><div><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div><a class="uk-button uk-button-default" href="/system/settings/tariff-matrix">Reset</a></div></div></form>';
echo '<div class="uk-grid-small uk-child-width-1-1" uk-grid>';
if (!$sets) {
    echo '<div><div class="w-empty">Keine Matrix gefunden. Filter anpassen oder neue Matrix anlegen.</div></div>';
}
foreach ($sets as $set) {
    $loading = trim((string)($set['pallet_type_name'] ?: ($set['loading_equipment_name'] ?: ($set['pallet_type_code'] ?: $set['loading_equipment_code']))));
    $weight = FreightMatrixCatalogService::weightClassLabel($set);
    $zoneLabel = trim((string)($set['zone_model_name'] ?? ''));
    if (($set['zone_model_sender_location'] ?? '') !== '') { $zoneLabel .= ' · '.$set['zone_model_sender_location']; }
    echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand"><div class="w-small w-muted">'.\e((string)$set['country_code']).' · '.\e($zoneLabel ?: 'ohne Zonenmodell').'</div><h3 class="w-card-title uk-margin-remove">'.\e((string)$set['name']).'</h3><div class="w-small">'.\e($loading ?: 'Lademittel offen').' · '.\e($weight).' · '.\e((string)$set['currency']).'</div><div class="w-small w-muted">'.(int)$set['zone_count'].' Zonen · '.(int)$set['row_count'].' Zeilen · '.(int)$set['price_count'].' Preise</div></div><div class="uk-width-auto"><span class="uk-label '.(((int)$set['is_active'] === 1) ? 'w-badge-active' : 'w-badge-inactive').'">'.(((int)$set['is_active'] === 1) ? 'aktiv' : 'inaktiv').'</span></div><div class="uk-width-auto"><a class="uk-button w-primary uk-button-small" href="/system/settings/tariff-matrix?set_id='.(int)$set['id'].'"><span uk-icon="pencil"></span> Preise bearbeiten</a> <a class="uk-button uk-button-default uk-button-small" href="/system/settings/tariffs?edit='.(int)$set['id'].'">Stammdaten</a></div></div></div></div>';
}
echo '</div>';
\page_end();
