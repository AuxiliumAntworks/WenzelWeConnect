<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\TrustedNetworkService;

page_start('Tarifmatrizen', 'Tarifsets anlegen, aktivieren und zur Matrix-Pflege öffnen.'); alert_saved();
    if (($_GET['error'] ?? '') === 'used') {
        echo '<div class="uk-alert-warning" uk-alert>Diese Tarifmatrix wird bereits in Frachtpositionen verwendet und wurde nicht gelöscht.</div>';
    }
    if (($_GET['error'] ?? '') === 'loading_unit_required') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte ein aktives Lademittel aus den Einstellungen wählen. Freie Lademittel sind für Frachtkosten nicht mehr zulässig.</div>';
    }

    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Tarifmatrix-Übersicht</h2><p class="w-card-subtitle">Je Land und Zonenmodell können Lademittel inkl. Abmessung, Gewicht und Zonenpreise sauber gepflegt werden.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/zone-models">Zonenmodelle</a><a class="uk-button uk-button-default" href="/system/settings/package-sizes">Lademittel</a><a class="uk-button uk-button-default" href="/system/offers/matrix-admin">Matrix-Verwaltung</a><a class="uk-button uk-button-default" href="/system/offers/tariff-matrix">Matrix-Pflege</a></div></div>';
    if ($tariffFilterZoneModelId > 0) { echo '<div class="uk-alert-primary" uk-alert>Gefiltert nach Zonenmodell-ID <strong>'.(int)$tariffFilterZoneModelId.'</strong>. <a href="/system/settings/tariffs">Filter entfernen</a></div>'; }

    echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="action" value="save_tariff_set"><input type="hidden" name="id" value="'.(int)$base['id'].'">';
    echo '<h2 class="w-card-title">'.($edit?'Tarifmatrix bearbeiten':'Tarifmatrix anlegen').'</h2><p class="w-card-subtitle">Grunddaten der Matrix. Reihenfolge: Land → Zonenmodell → Lademittel → Gewicht. Preise selbst werden danach unter „Matrix-Pflege“ erfasst.</p>';
    echo '<div class="uk-margin"><label>Name *</label><input class="uk-input" name="name" value="'.e($base['name']).'" required></div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-3"><label>Land</label>'.\App\Views\CountrySelectRenderer::select($countryOptions, 'country_code', (string)$base['country_code'], true).'</div>';
    echo '<div class="uk-width-1-3"><label>Basis</label><select class="uk-select" name="tariff_basis">';
    foreach(['PAL'=>'PAL','LDM'=>'LDM','KG'=>'KG','custom'=>'custom'] as $k=>$l) echo '<option value="'.e($k).'"'.selected($base['tariff_basis'],$k).'>'.e($l).'</option>';
    echo '</select></div>';
    echo '<div class="uk-width-1-3"><label>Währung</label><input class="uk-input" name="currency" maxlength="3" value="'.e($base['currency']).'"></div>';
    echo '<div class="uk-width-1-1"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id"><option value="0">Neues/individuelles Zonenmodell über Name unten</option>';
    $currentZmCountry = null;
    foreach ($zoneModelOptionsForTariffs as $zm) {
        $zmCountry = strtoupper((string)($zm['country_code'] ?? ''));
        if ($zmCountry !== $currentZmCountry) {
            if ($currentZmCountry !== null) { echo '</optgroup>'; }
            $currentZmCountry = $zmCountry;
            echo '<optgroup label="'.e($zmCountry ?: 'ohne Land').'">';
        }
        $label = trim((string)($zm['name'] ?? ''));
        if (($zm['sender_location_label'] ?? '') !== '') { $label .= ' · '.(string)$zm['sender_location_label']; }
        $label .= ' · '.((int)($zm['matrix_count'] ?? 0)).' Matrizen';
        if ((int)($zm['is_active'] ?? 1) !== 1) { $label .= ' · inaktiv'; }
        echo '<option value="'.(int)$zm['id'].'"'.selected((int)($base['zone_model_id'] ?? 0), (int)$zm['id']).'>'.e($label).'</option>';
    }
    if ($currentZmCountry !== null) { echo '</optgroup>'; }
    echo '</select><div class="w-small w-muted">Vollständige Liste aller Zonenmodelle, nach Land gruppiert. Damit sind auch Modelle sichtbar, die noch keine Matrix haben oder aktuell inaktiv sind.</div></div>';
    echo '<div class="uk-width-1-2"><label>Name neues Zonenmodell</label><input class="uk-input" name="zone_model_name" value="'.e($base['zone_model_name'] ?? '').'" placeholder="z.B. Ab Graz / Premstätten"></div>';
    echo '<div class="uk-width-1-2"><label>Standort-/Absenderhinweis</label><input class="uk-input" name="zone_model_sender_location" value="'.e(($base['zone_model_sender_location'] ?? '') ?: ($base['country_scope'] ?? '')).'" placeholder="z.B. Logistikstandort Premstätten"></div>';
    echo '<div class="uk-width-1-1"><label>Geltungsbereich / historische Notiz</label><input class="uk-input" name="country_scope" value="'.e($base['country_scope'] ?? '').'"></div>';
    echo '<div class="uk-width-1-1"><label>Lademittel</label><select class="uk-select js-packmittel-select" name="pallet_type_code" required><option value="">Lademittel aus Einstellungen wählen …</option>';
    foreach (\App\Services\LoadUnitOptionOrder::sortRows($palletTypeOptionsForTariffs, [\App\Services\FreightMatrixCatalogService::class, 'palletTypeSelectLabel']) as $pt) {
        echo '<option value="'.e($pt['code']).'" data-name="'.e($pt['name']).'" data-length="'.e((string)$pt['length_cm']).'" data-width="'.e((string)$pt['width_cm']).'"'.selected((string)($base['pallet_type_code'] ?? ''), (string)$pt['code']).'>'.e(\App\Services\FreightMatrixCatalogService::palletTypeSelectLabel($pt)).'</option>';
    }
    echo '</select><div class="w-small w-muted">Lademittel werden ausschließlich unter <a href="/system/settings/package-sizes">Einstellungen → Lademittel</a> gepflegt. Freie Eingaben sind hier bewusst gesperrt.</div></div>';
    echo '<div class="uk-width-1-2"><label>Lademittelname</label><input class="uk-input js-packmittel-name" name="pallet_type_name" value="'.e($base['pallet_type_name'] ?? '').'" readonly></div>';
    echo '<div class="uk-width-1-4"><label>Länge cm</label><input class="uk-input js-packmittel-length" type="number" step="0.01" name="pallet_length_cm" value="'.e((string)($base['pallet_length_cm'] ?? '')).'" readonly></div>';
    echo '<div class="uk-width-1-4"><label>Breite cm</label><input class="uk-input js-packmittel-width" type="number" step="0.01" name="pallet_width_cm" value="'.e((string)($base['pallet_width_cm'] ?? '')).'" readonly></div>';
    echo '<div class="uk-width-1-2"><label>Gewicht von kg</label><input class="uk-input" type="number" step="0.01" name="max_weight_from_kg" value="'.e((string)($base['max_weight_from_kg'] ?? 0)).'"></div>';
    echo '<div class="uk-width-1-2"><label>Gewicht bis kg</label><input class="uk-input" type="number" step="0.01" name="max_weight_to_kg" value="'.e((string)($base['max_weight_to_kg'] ?? $base['max_weight_kg'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-2"><label>Gültig ab</label><input class="uk-input" type="date" name="valid_from" value="'.e((string)($base['valid_from'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-2"><label>Gültig bis</label><input class="uk-input" type="date" name="valid_to" value="'.e((string)($base['valid_to'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="4">'.e($base['description'] ?? '').'</textarea></div>';
    echo '<div class="uk-width-1-2"><label><input class="uk-checkbox" type="checkbox" name="is_default"'.checked((bool)$base['is_default']).'> Standardmatrix</label></div>';
    echo '<div class="uk-width-1-2"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$base['is_active']).'> aktiv</label></div>';
    echo '</div><div class="uk-margin"><button class="uk-button w-primary uk-width-1-1">Speichern</button></div>';
    if ($edit) echo '<a class="uk-button uk-button-default uk-width-1-1" href="/system/settings/tariffs">Neue Matrix anlegen</a>';
    echo '</form></div>';
    echo '<script>(function(){const sel=document.querySelector(".js-packmittel-select"); if(!sel){return;} const n=document.querySelector(".js-packmittel-name"), l=document.querySelector(".js-packmittel-length"), w=document.querySelector(".js-packmittel-width"); function sync(){const o=sel.options[sel.selectedIndex]; if(!o){return;} if(n){n.value=o.dataset.name||"";} if(l){l.value=o.dataset.length||"";} if(w){w.value=o.dataset.width||"";}} sel.addEventListener("change",sync); sync();})();</script>';

    echo '<div class="uk-width-2-3@m"><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Matrix</th><th>Definition</th><th>Umfang</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach($sets as $s) {
        $definition = trim(($s['country_code'] ?: '—').' · '.($s['pallet_type_name'] ?: $s['tariff_basis']).' · '.($s['max_weight_from_kg'] ?? 0).'–'.($s['max_weight_to_kg'] ?? $s['max_weight_kg'] ?? 'offen').' kg');
        echo '<tr><td><strong>'.e($s['name']).'</strong><div class="w-small w-muted">'.e(editorjs_plain_text($s['description'] ?? '')).'</div></td><td>'.e($definition).'<div class="w-small w-muted">'.e(($s['valid_from'] ?: 'ohne Start').' bis '.($s['valid_to'] ?: 'offen')).'</div></td><td>'.(int)$s['zone_count'].' Zonen<br><span class="w-small w-muted">'.(int)$s['row_count'].' Preiszeilen</span></td><td>'.($s['is_default']?'<span class="uk-label w-badge-active">Standard</span> ':'').($s['is_active']?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>').'</td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/settings/tariff-matrix?set_id='.(int)$s['id'].'">Matrix</a><a class="uk-button uk-button-default uk-button-small" href="/system/settings/tariffs?edit='.(int)$s['id'].'">Bearbeiten</a><form method="post" class="uk-display-inline" onsubmit="return confirm(\'Tarifmatrix wirklich löschen?\');">'.csrf_field().'<input type="hidden" name="action" value="delete_tariff_set"><input type="hidden" name="id" value="'.(int)$s['id'].'"><button class="uk-button uk-button-default uk-button-small" type="submit">Löschen</button></form></div></td></tr>';
    }
    if (!$sets) echo '<tr><td colspan="5"><div class="w-empty">Noch keine Tarifmatrix vorhanden.</div></td></tr>';
    echo '</tbody></table></div></div></div>';

    page_end();
