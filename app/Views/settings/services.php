<?php declare(strict_types=1);
page_start('Leistungen', 'Zentrale Datenbasis für Laufzeiten, Zusatzleistungen und Zuschläge.'); alert_saved();
if (($_GET['error'] ?? '') === 'title') { echo '<div class="uk-alert-danger" uk-alert>Bitte eine Bezeichnung erfassen.</div>'; }
if (($_GET['error'] ?? '') === 'service_type') { echo '<div class="uk-alert-danger" uk-alert>Bitte Laufzeit, Zusatzleistung oder Zuschläge auswählen.</div>'; }
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Zentrale Leistungen</h2><p class="w-card-subtitle">Leistungen werden als Laufzeit, Zusatzleistung oder Zuschläge gepflegt. Zuschläge erscheinen im PDF in einer eigenen Tabelle.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/offers/blocks">Bausteine</a><a class="uk-button uk-button-default" href="/system/settings/sectors"><span uk-icon="thumbnails"></span> Sparten</a><a class="uk-button uk-button-default" href="/system/settings/service-parameters">Parametertexte</a><a class="uk-button uk-button-default" href="/system/settings/service-categories"><span uk-icon="tag"></span> Kategorien</a></div></div>';
$pieceGoodsScopeError = ($_GET['error'] ?? '') === 'piece_goods_scope' ? '<div class="uk-alert-danger" role="alert" id="service-piece-goods-scope-help">Bitte einen gültigen Teilbereich für eine Stückgut-Zusatzleistung oder einen Zuschlag auswählen.</div>' : '';
$pieceGoodsScopeField = '';
if (!empty($pieceGoodsScopeReady)) {
    $scopeOptions = '';
    foreach (\App\Services\OfferServicePieceGoodsScope::options() as $value => $label) {
        $scopeOptions .= '<option value="'.e($value).'"'.selected($edit['piece_goods_scope'] ?? 'standard', $value).'>'.e($label).'</option>';
    }
    $pieceGoodsScopeField = '<div class="wc-form-grid uk-margin-small-top"><div class="wc-field wc-form-grid__full"><label for="service-piece-goods-scope">Teilbereich Stückgut</label><select class="uk-select" id="service-piece-goods-scope" name="piece_goods_scope" aria-describedby="service-piece-goods-scope-help">'.$scopeOptions.'</select>'.($pieceGoodsScopeError ?: '<div class="w-small w-muted" id="service-piece-goods-scope-help">Gilt für Zusatzleistungen und Zuschläge mit Frachtart Stückgut. Im Paketbereich gelten nur ausdrücklich zugeordnete Leistungen.</div>').'</div></div>';
}
$parameterTexts = \App\Services\OfferServiceParameterTexts::current();
$linkOptions = '<option value="0">Keine Verknüpfung</option>';
foreach ($allRows as $linkRow) {
    if ((int)($linkRow['id'] ?? 0) === (int)($edit['id'] ?? 0)) { continue; }
    $sel = ((int)($edit['linked_service_option_id'] ?? 0) === (int)($linkRow['id'] ?? 0)) ? ' selected' : '';
    $linkOptions .= '<option value="'.(int)$linkRow['id'].'"'.$sel.'>'.e((string)$linkRow['title']).'</option>';
}
$activeFilterParams = array_filter([
    'freight_type' => $filterFreightType,
    'type_category' => $filterServiceType,
    'sector' => $filterSector,
    'q' => $filterSearch,
], static fn(string $value): bool => $value !== '');
$filteredListUrl = $servicesReturnPath.($activeFilterParams ? '?'.http_build_query($activeFilterParams) : '');
echo '<style>
.w-services-shell{display:grid;grid-template-columns:minmax(0,1fr) minmax(340px,390px);gap:18px;align-items:start}
.w-services-panel{background:#fff;border:1px solid rgba(17,20,41,.10);border-radius:14px;box-shadow:0 10px 28px rgba(17,20,41,.045);overflow:hidden}
.w-services-head{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:14px;padding:16px 18px;border-bottom:1px solid rgba(17,20,41,.08);background:#fff}
.w-services-head h3{margin:0;font-size:1.08rem;line-height:1.25}.w-services-head p{margin:4px 0 0;color:#667085;font-size:13px;line-height:1.35}
.w-services-tools{display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap}.w-services-tools .uk-button{white-space:nowrap}
.w-services-filters{padding:14px 18px;border-bottom:1px solid rgba(17,20,41,.08);background:#fbfcfd}.w-services-filters label{font-size:12px;font-weight:800;color:#555e6c}
.w-services-metrics{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0;border-bottom:1px solid rgba(17,20,41,.08);background:#fafbfc}
.w-services-metric{padding:12px 14px;border-right:1px solid rgba(17,20,41,.07)}.w-services-metric:last-child{border-right:0}.w-services-metric span{display:block;font-size:11px;font-weight:850;text-transform:uppercase;letter-spacing:.04em;color:#6d7480}.w-services-metric strong{display:block;margin-top:2px;font-size:21px;line-height:1.1;color:#111429}
.w-services-table-wrap{overflow-x:visible}.w-services-table{width:100%;table-layout:fixed;margin:0}.w-services-table thead th{font-size:11px;text-transform:uppercase;letter-spacing:.055em;color:#747b87;font-weight:850;background:#f6f7f9;border-bottom:1px solid rgba(17,20,41,.11);padding:10px 12px;white-space:normal}.w-services-table tbody td{padding:13px 12px;vertical-align:top;border-top:1px solid rgba(17,20,41,.075);overflow-wrap:anywhere}.w-services-table tbody tr:hover td{background:#fbfcfd}.w-services-table tbody tr.is-inactive td{background:#fafafa;color:#8a909a}.w-services-title{font-weight:850;color:#111429;line-height:1.25}.w-services-description{margin-top:4px;color:#606875;font-size:12px;line-height:1.35;max-width:520px}.w-services-badges{display:flex;flex-wrap:wrap;gap:5px;margin-top:7px}.w-services-badge{display:inline-flex;align-items:center;border-radius:999px;padding:3px 8px;font-size:11px;font-weight:750;border:1px solid rgba(17,20,41,.10);background:#f7f8fa;color:#343b48;white-space:normal;line-height:1.25}.w-services-badge.is-category{background:#eef5ff;border-color:#d7e8ff;color:#153b67}.w-services-badge.is-sector{background:rgba(130,188,33,.10);border-color:rgba(130,188,33,.22)}.w-services-badge.is-muted{background:#f1f2f4;color:#6f7682}.w-services-badge.is-active{background:rgba(130,188,33,.14);border-color:rgba(130,188,33,.28);color:#315500}.w-services-badge.is-disabled{background:#eceef1;color:#7e858f}.w-services-price{font-weight:850;color:#111429;line-height:1.3}.w-services-small{margin-top:4px;font-size:12px;color:#6d7480;line-height:1.35}.w-services-action{text-align:right;white-space:nowrap}.w-services-action .uk-button{border-radius:999px}.w-services-empty{padding:34px;text-align:center;color:#6d7480}.w-service-mobile-card{display:none}
.w-services-formcol{min-width:0}.w-services-formcol .w-form-panel{position:sticky;top:16px;border-radius:14px;padding:0;overflow:hidden}.w-services-form-head{padding:16px 18px;border-bottom:1px solid rgba(17,20,41,.08);background:#fff}.w-services-form-body{padding:16px 18px}.w-services-form-section{border-top:1px solid rgba(17,20,41,.08);padding-top:14px;margin-top:14px}.w-services-form-section:first-child{border-top:0;padding-top:0;margin-top:0}.w-services-section-title{font-size:12px;font-weight:900;text-transform:uppercase;letter-spacing:.055em;color:#667085;margin:0 0 10px}.w-services-form-actions{position:sticky;bottom:0;background:#fff;border-top:1px solid rgba(17,20,41,.08);padding:12px 18px;box-shadow:0 -8px 20px rgba(17,20,41,.04)}
@media(max-width:1320px){.w-services-shell{grid-template-columns:1fr}.w-services-formcol .w-form-panel{position:static}.w-services-metrics{grid-template-columns:repeat(3,minmax(0,1fr))}.w-services-metric:nth-child(3){border-right:0}.w-services-metric:nth-child(n+4){border-top:1px solid rgba(17,20,41,.07)}}@media(max-width:760px){.w-services-table-wrap{display:none}.w-service-mobile-card{display:block;padding:13px 14px;border-top:1px solid rgba(17,20,41,.08)}.w-service-mobile-card:first-of-type{border-top:0}.w-service-mobile-top{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.w-services-head{grid-template-columns:1fr}.w-services-panel{overflow:hidden}.w-services-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.w-services-metric,.w-services-metric:nth-child(3){border-right:1px solid rgba(17,20,41,.07);border-top:1px solid rgba(17,20,41,.07)}.w-services-metric:nth-child(1),.w-services-metric:nth-child(2){border-top:0}.w-services-metric:nth-child(2n){border-right:0}}
</style>';
echo '<div class="w-services-shell"><div class="w-services-panel"><div class="w-services-head"><div><h3>Leistungsdatenbank</h3><p>'.count($rows).' von '.count($allRows).' Einträgen · sortiert nach Status, Sortierung und Bezeichnung</p></div><div class="w-services-tools"><a class="uk-button uk-button-default uk-button-small" href="'.e($filteredListUrl).'"><span uk-icon="refresh"></span> Liste aktualisieren</a></div></div>';
echo '<form method="get" action="'.e($servicesReturnPath).'" class="w-services-filters"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
echo '<div class="uk-width-1-1"><label for="service-search">Freitextsuche</label><input class="uk-input" type="search" id="service-search" name="q" value="'.e($filterSearch).'" maxlength="240" placeholder="Leistungen durchsuchen …" aria-describedby="service-search-help"><div class="w-small w-muted" id="service-search-help">Bezeichnung, Beschreibung, Laufzeit und zusätzlicher Preistext. Mehrere Wörter grenzen die Suche ein.</div></div>';
echo '<div class="uk-width-1-1 uk-width-1-4@m"><label>Frachtart</label><select class="uk-select" name="freight_type"><option value="">Alle Frachtarten</option>';
foreach ($serviceCategories as $category) {
    $code = trim((string)($category['code'] ?? ''));
    if ($code === '') { continue; }
    echo '<option value="'.e($code).'"'.selected($filterFreightType, $code).'>'.e((string)($category['name'] ?? $code)).'</option>';
    if ($code === 'piece_goods' && !empty($pieceGoodsScopeReady)) {
        echo '<option value="__parcel"'.selected($filterFreightType, '__parcel').'>Nur Paket</option>';
    }
}
echo '<option value="__none"'.selected($filterFreightType, '__none').'>Ohne Frachtart</option></select></div>';
echo '<div class="uk-width-1-1 uk-width-1-4@m"><label>Typkategorie</label><select class="uk-select" name="type_category"><option value="">Alle Typkategorien</option>';
foreach (\App\Services\OfferServiceCatalogService::typeOptions() as $typeCode => $typeLabel) {
    echo '<option value="'.e($typeCode).'"'.selected($filterServiceType, $typeCode).'>'.e($typeLabel).'</option>';
}
echo '</select></div>';
echo '<div class="uk-width-1-1 uk-width-1-4@m"><label>Sparte</label><select class="uk-select" name="sector"><option value="">Alle Sparten</option><option value="__all"'.selected($filterSector, '__all').'>Für alle Sparten</option>';
foreach ($serviceSectors as $sector) {
    $sectorCode = trim((string)($sector['code'] ?? ''));
    if ($sectorCode === '') { continue; }
    echo '<option value="'.e($sectorCode).'"'.selected($filterSector, $sectorCode).'>'.e((string)($sector['name'] ?? $sectorCode)).'</option>';
}
echo '</select></div>';
echo '<div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div class="uk-width-auto@m"><a class="uk-button uk-button-default" href="'.e($servicesReturnPath).'"><span uk-icon="refresh"></span> Zurücksetzen</a></div>';
echo '</div></form>';
echo '<div class="w-services-metrics"><div class="w-services-metric"><span>Gesamt</span><strong>'.(int)$serviceStats['total'].'</strong></div><div class="w-services-metric"><span>Aktiv</span><strong>'.(int)$serviceStats['active'].'</strong></div><div class="w-services-metric"><span>Laufzeiten</span><strong>'.(int)$serviceStats['transit_time'].'</strong></div><div class="w-services-metric"><span>Zusatzleistungen</span><strong>'.(int)$serviceStats['additional_service'].'</strong></div><div class="w-services-metric"><span>Stückgut</span><strong>'.(int)$serviceStats['piece_goods'].'</strong></div><div class="w-services-metric"><span>Teil- und Komplettladung</span><strong>'.((int)$serviceStats['ltl'] + (int)$serviceStats['ftl']).'</strong></div></div>';
if ($rows) {
    echo '<div class="w-services-table-wrap"><table class="uk-table uk-table-small w-services-table"><thead><tr><th style="width:46%">Leistung</th><th style="width:24%">Preislogik</th><th style="width:20%">Gültigkeit</th><th style="width:10%" class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $serviceType = \App\Services\OfferServiceCatalogService::typeFromRow($row);
        $serviceTypeBadge = '<span class="w-services-badge is-active">'.e(\App\Services\OfferServiceCatalogService::typeOptions()[$serviceType] ?? $serviceType).'</span>';
        $categoryCodes = \App\Services\OfferServiceCatalogService::categoryCodesFromDb($row['category_codes_json'] ?? '', $row['category_code'] ?? null);
        $service = ['transit_time'=>$row['transit_time'] ?? '', 'category_code'=>$categoryCodes[0] ?? '', 'category_codes'=>$categoryCodes, 'price_texts'=>$row['price_texts'] ?? null, 'price_mode'=>$row['price_mode'] ?? 'absolute','price_value'=>$row['price_value'] ?? '', 'minimum_value'=>$row['minimum_value'] ?? '', 'linked_service_option_id'=>(int)($row['linked_service_option_id'] ?? 0), 'price_note'=>(string)($row['price_note'] ?? ''), 'scale_rows'=>\App\Services\OfferServiceOptionsService::scaleRowsNormalize($row['scale_json'] ?? []), 'countries'=>\App\Services\OfferServiceCatalogService::countriesFromDb($row['countries_json'] ?? '')];
        $description = trim(\App\Views\OfferServiceOptionsRenderer::descriptionPlain((string)($row['description'] ?? '')));
        if (mb_strlen($description) > 210) { $description = mb_substr($description, 0, 207).'…'; }
        $sectorNames = $serviceSectorNames[(int)$row['id']];
        $sectorBadges = '';
        if (!$sectorNames) { $sectorBadges = '<span class="w-services-badge is-muted">alle Sparten</span>'; }
        else { foreach ($sectorNames as $sectorName) { $sectorBadges .= '<span class="w-services-badge is-sector">'.e($sectorName).'</span>'; } }
        if (\App\Services\OfferServiceOptionsService::isAdditionalType($row) && in_array('piece_goods', $categoryCodes, true) && array_key_exists('piece_goods_scope', $row)) {
            $sectorBadges .= '<span class="w-services-badge">'.e(\App\Services\OfferServicePieceGoodsScope::options()[\App\Services\OfferServicePieceGoodsScope::normalize($row['piece_goods_scope'])]).'</span>';
        }
        $categoryBadge = '';
        if (!$categoryCodes) { $categoryBadge = '<span class="w-services-badge is-muted">Keine Kategorie</span>'; }
        else { foreach ($categoryCodes as $categoryCode) { $categoryBadge .= '<span class="w-services-badge is-category">'.e(\App\Services\OfferServiceCatalogService::categoryLabel($categoryCode)).'</span>'; } }
        $scalePreview = \App\Views\OfferServiceOptionsRenderer::scalePreview($service);
        $runtimeLabel = \App\Views\OfferServiceOptionsRenderer::runtimeLabel($service);
        $priceLabel = \App\Views\OfferServiceOptionsRenderer::priceLabel(\App\Services\OfferServiceParameterTexts::capture($service, $parameterTexts));
        $countriesLabel = \App\Views\OfferServiceOptionsRenderer::countriesLabel($service, $countries);
        $statusBadge = ((int)$row['is_active'] ? '<span class="w-services-badge is-active">aktiv</span>' : '<span class="w-services-badge is-disabled">inaktiv</span>');
        $rowClass = ((int)$row['is_active'] ? '' : ' class="is-inactive"');
        $editUrl = $servicesReturnPath.'?'.http_build_query(array_merge($activeFilterParams, ['edit'=>(int)$row['id']]));
        echo '<tr'.$rowClass.'><td><div class="w-services-title">'.e((string)$row['title']).'</div>'.($description !== '' ? '<div class="w-services-description">'.e($description).'</div>' : '').'<div class="w-services-badges">'.$serviceTypeBadge.$categoryBadge.$sectorBadges.'</div><div class="w-services-small">Sortierung: '.(int)($row['sort_order'] ?? 100).' · '.$statusBadge.'</div></td><td><div class="w-services-price">'.e($priceLabel).'</div><div class="w-services-small">Laufzeit: '.e($runtimeLabel).'</div>'.($scalePreview !== '' ? '<div class="w-services-small">Staffel: '.e($scalePreview).'</div>' : '').(!empty($row['price_note']) ? '<div class="w-services-small">'.e((string)$row['price_note']).'</div>' : '').'</td><td><div class="w-services-small">'.e($countriesLabel).'</div></td><td class="w-services-action"><a class="uk-button uk-button-default uk-button-small" href="'.e($editUrl).'" title="Bearbeiten" uk-tooltip><span uk-icon="pencil"></span></a></td></tr>';
    }
    echo '</tbody></table></div>';
    foreach ($rows as $row) {
        $serviceType = \App\Services\OfferServiceCatalogService::typeFromRow($row);
        $serviceTypeBadge = '<span class="w-services-badge is-active">'.e(\App\Services\OfferServiceCatalogService::typeOptions()[$serviceType] ?? $serviceType).'</span>';
        $categoryCodes = \App\Services\OfferServiceCatalogService::categoryCodesFromDb($row['category_codes_json'] ?? '', $row['category_code'] ?? null);
        $service = ['transit_time'=>$row['transit_time'] ?? '', 'category_code'=>$categoryCodes[0] ?? '', 'category_codes'=>$categoryCodes, 'price_texts'=>$row['price_texts'] ?? null, 'price_mode'=>$row['price_mode'] ?? 'absolute','price_value'=>$row['price_value'] ?? '', 'minimum_value'=>$row['minimum_value'] ?? '', 'linked_service_option_id'=>(int)($row['linked_service_option_id'] ?? 0), 'price_note'=>(string)($row['price_note'] ?? ''), 'scale_rows'=>\App\Services\OfferServiceOptionsService::scaleRowsNormalize($row['scale_json'] ?? []), 'countries'=>\App\Services\OfferServiceCatalogService::countriesFromDb($row['countries_json'] ?? '')];
        $description = trim(\App\Views\OfferServiceOptionsRenderer::descriptionPlain((string)($row['description'] ?? '')));
        if (mb_strlen($description) > 180) { $description = mb_substr($description, 0, 177).'…'; }
        $sectorNames = $serviceSectorNames[(int)$row['id']];
        $sectorBadges = '';
        if (!$sectorNames) { $sectorBadges = '<span class="w-services-badge is-muted">alle Sparten</span>'; }
        else { foreach ($sectorNames as $sectorName) { $sectorBadges .= '<span class="w-services-badge is-sector">'.e($sectorName).'</span>'; } }
        if (\App\Services\OfferServiceOptionsService::isAdditionalType($row) && in_array('piece_goods', $categoryCodes, true) && array_key_exists('piece_goods_scope', $row)) {
            $sectorBadges .= '<span class="w-services-badge">'.e(\App\Services\OfferServicePieceGoodsScope::options()[\App\Services\OfferServicePieceGoodsScope::normalize($row['piece_goods_scope'])]).'</span>';
        }
        $categoryBadge = '';
        if (!$categoryCodes) { $categoryBadge = '<span class="w-services-badge is-muted">Keine Kategorie</span>'; }
        else { foreach ($categoryCodes as $categoryCode) { $categoryBadge .= '<span class="w-services-badge is-category">'.e(\App\Services\OfferServiceCatalogService::categoryLabel($categoryCode)).'</span>'; } }
        $statusBadge = ((int)$row['is_active'] ? '<span class="w-services-badge is-active">aktiv</span>' : '<span class="w-services-badge is-disabled">inaktiv</span>');
        $editUrl = $servicesReturnPath.'?'.http_build_query(array_merge($activeFilterParams, ['edit'=>(int)$row['id']]));
        echo '<div class="w-service-mobile-card"><div class="w-service-mobile-top"><div><div class="w-services-title">'.e((string)$row['title']).'</div>'.$statusBadge.'</div><a class="uk-button uk-button-default uk-button-small" href="'.e($editUrl).'"><span uk-icon="pencil"></span></a></div>'.($description !== '' ? '<div class="w-services-description">'.e($description).'</div>' : '').'<div class="w-services-badges uk-margin-small-top">'.$serviceTypeBadge.$categoryBadge.$sectorBadges.'</div><div class="w-services-small"><strong>Aufpreis:</strong> '.e(\App\Views\OfferServiceOptionsRenderer::priceLabel(\App\Services\OfferServiceParameterTexts::capture($service, $parameterTexts))).'<br><strong>Laufzeit:</strong> '.e(\App\Views\OfferServiceOptionsRenderer::runtimeLabel($service)).'<br><strong>Länder:</strong> '.e(\App\Views\OfferServiceOptionsRenderer::countriesLabel($service, $countries)).'</div></div>';
    }
} else {
    echo '<div class="w-services-empty">'.($allRows ? 'Keine Leistungen entsprechen den gewählten Filtern.' : 'Noch keine Leistungen vorhanden.').'</div>';
}
$serviceTypeOptions = '';
foreach (\App\Services\OfferServiceCatalogService::typeOptions() as $serviceTypeCode => $serviceTypeLabel) {
    $serviceTypeOptions .= '<option value="'.e($serviceTypeCode).'"'.selected(\App\Services\OfferServiceCatalogService::typeFromRow($edit), $serviceTypeCode).'>'.e($serviceTypeLabel).'</option>';
}
echo '</div><div class="w-services-formcol"><form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="custom_parameters_present" value="1">'.'<input type="hidden" name="id" value="'.(int)($edit['id'] ?? 0).'"><div class="w-services-form-head"><h2 class="w-card-title">'.((int)($edit['id'] ?? 0) ? 'Leistung bearbeiten' : 'Leistung anlegen').'</h2><p class="w-card-subtitle">'.((int)($edit['id'] ?? 0) ? 'Änderungen gelten für die zentrale Leistungsdatenbank.' : 'Neue Leistung mit Kategorien, Preislogik und Gültigkeit erfassen.').'</p></div><div class="w-services-form-body"><div class="w-services-form-section"><div class="w-services-section-title">Basis</div><label>Bezeichnung *</label><input class="uk-input" name="title" required value="'.e((string)($edit['title'] ?? '')).'"><label class="uk-margin-small-top">Typkategorie *</label><select class="uk-select" name="service_type" required>'.$serviceTypeOptions.'</select><div class="w-small w-muted uk-margin-small-top">Laufzeiten stehen im Baustein Laufzeiten; Zusatzleistungen und Zuschläge im Baustein Zusatzleistungen.</div><label class="uk-margin-small-top">Beschreibung</label><textarea class="uk-textarea" data-editorjs="on" rows="4" name="description"'.\App\Services\EditorVariableCatalogService::attributes(\App\Services\OfferServiceDestinationVariables::editorItems()).'>'.e((string)($edit['description'] ?? '')).'</textarea><label class="uk-margin-small-top">Frachtarten</label><div class="uk-grid-small uk-child-width-1-2@s" uk-grid>'.$categoryCheckboxes.'</div><div class="w-small w-muted uk-margin-small-top">Mehrfachauswahl möglich. Zusätzlich werden Leistungen nach Typkategorie, Frachtart und Empfängerland gefiltert.</div>'.$pieceGoodsScopeField.'</div><div class="w-services-form-section"><div class="w-services-section-title">Sparten</div><div class="uk-grid-small uk-child-width-1-2@s" uk-grid>';
foreach ($serviceSectors as $sector) {
    $sectorCode = (string)($sector['code'] ?? '');
    if ($sectorCode === '') { continue; }
    echo '<label><input class="uk-checkbox" type="checkbox" name="sector_codes[]" value="'.e($sectorCode).'"'.(isset($selectedServiceSectors[$sectorCode]) ? ' checked' : '').'> '.e((string)($sector['name'] ?? $sectorCode)).'</label>';
}
echo '</div><div class="w-small w-muted uk-margin-small-top">Keine Auswahl = Leistung gilt für alle Sparten. Die Sparten werden zentral unter <a href="/system/settings/sectors">Einstellungen → Sparten</a> gepflegt.</div></div><div class="w-services-form-section"><div class="w-services-section-title">Preislogik</div><label>Laufzeit</label><input class="uk-input" name="transit_time" value="'.e((string)($edit['transit_time'] ?? '')).'" placeholder="z.B. 24/48h, 1–2 Werktage, gemäß Vereinbarung"><div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-2"><label>Parameter</label><select class="uk-select" name="price_mode">'.\App\Views\OfferServiceOptionsRenderer::priceModeOptionsHtml((string)($edit['price_mode'] ?? 'absolute')).'</select></div><div class="uk-width-1-2"><label>Aufpreis</label><input class="uk-input" name="price_value" value="'.e(\App\Services\OfferServiceOptionsService::priceToTwoDecimals($edit['price_value'] ?? '')).'" placeholder="z.B. 25,00 oder 8,5"><div class="w-small w-muted uk-margin-small-top">Bei „auf Anfrage möglich“ bleibt dieser Wert leer.</div></div><div class="uk-width-1-2"><label>Mindestwert</label><input class="uk-input" name="minimum_value" value="'.e(\App\Services\OfferServiceOptionsService::priceToTwoDecimals($edit['minimum_value'] ?? '')).'" placeholder="z.B. 25,00"><div class="w-small w-muted uk-margin-small-top">Nur bei „% der Frachtkosten“, „% Aufschlag auf die Frachtkosten“, „% vom Warenwert“, „% des einzuhebenden Betrags“ und eigenen Prozentparametern relevant.</div></div><div class="uk-width-1-2"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)($edit['sort_order'] ?? 100)).'"></div>'.(!empty($relationCalculationReady) ? '<div class="uk-width-1-1"><label for="service-relation-calculation">Berechnung (Intermodal)</label><select class="uk-select" id="service-relation-calculation" name="'.e(\App\Services\IntermodalServiceSurcharge::KEY).'" aria-describedby="service-relation-calculation-help">'.\App\Views\OfferServiceOptionsRenderer::relationCalculationOptionsHtml($edit[\App\Services\IntermodalServiceSurcharge::KEY] ?? '').'</select><div class="w-small w-muted uk-margin-small-top" id="service-relation-calculation-help">Nur für Zuschläge der Frachtart Intermodal: „je Relation berechnen“ weist den Betrag je Relation und Preisvariante in der Zuschlagstabelle aus (Basis: Relationspreis; nur bei %- und €-Parametern). Vorgabe, im Angebot je Zuschlag änderbar.</div></div>' : '').'<div class="uk-width-1-1"><label>Zusätzlich verweist auf</label><select class="uk-select" name="linked_service_option_id">'.$linkOptions.'</select><div class="w-small w-muted uk-margin-small-top">Für kombinierte Leistungen, z.B. B2C: 25 % Frachtaufschlag zzgl. bestehender Avisogebühr.</div></div><div class="uk-width-1-1"><label>Zusätzlicher Preistext</label><input class="uk-input" name="price_note" value="'.e((string)($edit['price_note'] ?? '')).'" placeholder="z.B. zzgl. Avisogebühr"></div><div class="uk-width-1-1"><label>Staffel-Datenbasis</label><textarea class="uk-textarea" data-editorjs="off" rows="5" name="scale_rows_text" placeholder="z.B. Standard | 24/48h | kein Aufpreis | Hinweis">'.e(\App\Services\OfferServiceOptionsService::scaleRowsToText($edit['scale_json'] ?? [])).'</textarea><div class="w-small w-muted uk-margin-small-top">Eine Zeile je Staffel: Bezeichnung | Laufzeit | Aufpreis/Hinweis | optionaler Hinweis.</div></div></div></div><div class="w-services-form-section"><div class="w-services-section-title">Gültigkeit</div><div class="uk-margin-small-bottom"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked(!empty($edit['is_active'])).'> aktiv</label></div><label>Gültig für Länder</label><div class="w-country-checkbox-filter js-country-checkbox-filter"><div class="uk-margin-small-bottom"><button type="button" class="uk-button uk-button-default" data-country-select-eu>Alle EU-Länder auswählen</button></div><input class="uk-input uk-form-small w-country-filter-input" type="search" placeholder="Land suchen / filtern ..." autocomplete="off"><div class="uk-grid-small uk-child-width-1-2@s uk-margin-small-top w-country-checkbox-grid" uk-grid>';
foreach ($countries as $code=>$label) {
    $code = (string)$code;
    echo '<label><input class="uk-checkbox" type="checkbox" name="countries[]" value="'.e($code).'"'.(isset($selectedCountries[strtoupper($code)]) ? ' checked' : '').'> '.e((string)$label).'</label>';
}
echo '</div></div><div class="w-small w-muted uk-margin-small-top">Keine Auswahl = gilt für alle Länder. Die Aufpreise werden vom zentralen Preisbearbeitungstool berücksichtigt.</div></div></div><div class="w-services-form-actions"><button class="uk-button w-primary uk-width-1-1"><span uk-icon="check"></span> Speichern</button>';
if ((int)($edit['id'] ?? 0) > 0) { echo '<div class="uk-margin-small-top"><button class="uk-button uk-button-default uk-width-1-1" name="action" value="delete" onclick="return confirm(\'Leistung deaktivieren?\')" type="submit"><span uk-icon="ban"></span> Deaktivieren</button></div>'; }
echo '</div></form></div></div>';
page_end();
