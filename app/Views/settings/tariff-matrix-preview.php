<?php
declare(strict_types=1);

use App\Services\FreightMatrixParser;
// Nutzerentscheidung 09.11.2026: tiers with Palettenpreise are prices per load unit, not shipment totals.
$isPalletTier = ($preview['schema'] ?? '') === 'pallet_tier_text_zones' && ($preview['price_basis'] ?? '') !== 'FP';

\page_back_action('/system/settings/tariff-matrix?set_id='.(int)$setId, 'Zurück');
\page_start('Matrix-Import testen / Vorschau', 'CSV-/Excel-Import prüfen, bevor Daten geschrieben werden.');
echo '<div class="w-actionbar"><div><h2 class="w-card-title">CSV-Test und Import-Vorschau</h2><p class="w-card-subtitle">'.(($isPalletTier || ($preview['price_basis'] ?? '') === 'GW') ? ($isPalletTier ? 'Die Vorschau zeigt unveränderte Gesamtpreise je Sendung und Palettenstaffel.' : 'Die Vorschau zeigt unveränderte Gesamtpreise je Sendung und Gewichtsstaffel.') : (($preview['price_basis'] ?? '') === 'PP' ? (($preview['schema'] ?? '') === \App\Services\FreightMatrixBundleParser::PARCEL_SCHEMA ? 'Die Vorschau zeigt unveränderte Paketpreise je Paket.' : 'Die Vorschau zeigt unveränderte Paketpreise je Paket und Gewichtsstaffel.') : 'Die Vorschau zeigt die unveränderten Quellpreise. Sendungspreise bleiben beim Import Sendungspreise; Palettenpreise bleiben Palettenpreise.')).'</p></div></div>';
if (!empty($preview['errors'])) {
    echo '<div class="uk-alert-danger" uk-alert><strong>CSV ist nicht importfähig.</strong><ul class="uk-margin-small-top">';
    foreach ($preview['errors'] as $error) { echo '<li>'.\e((string)$error).'</li>'; }
    echo '</ul></div>';
}
if (!empty($preview['warnings'])) {
    echo '<div class="uk-alert-warning" uk-alert><strong>Hinweise zur CSV:</strong><ul class="uk-margin-small-top">';
    foreach ($preview['warnings'] as $warning) { echo '<li>'.\e((string)$warning).'</li>'; }
    echo '</ul></div>';
}
if ($zoneModelPayload && $senderForPreview === '') {
    echo '<div class="uk-alert-warning" uk-alert><strong>Zonenmodell-Erkennung:</strong> Bitte einen Absendeort/Standort angeben. Der Standort ist Teil des zentralen Zonenmodells.</div>';
} elseif ($zoneModelPayload && $matchedZoneModel) {
    echo '<div class="uk-alert-success" uk-alert><strong>Zentrales Zonenmodell erkannt:</strong> '.\e((string)($matchedZoneModel['name'] ?? ('ID '.$matchedZoneModel['id']))).'. Die Matrix wird beim Import automatisch diesem Modell zugeordnet.</div>';
} elseif ($zoneModelPayload) {
    echo '<div class="uk-alert-primary" uk-alert><strong>Zonenmodell-Erkennung:</strong> Die '.(\App\Services\FreightMatrixZoneText::isTextZones($preview) ? 'Textzonen-Struktur' : 'PLZ-Struktur').' ist importfähig, aber noch keinem aktiven zentralen Zonenmodell zugeordnet. Mit aktivierter Option unten wird <code>'.\e($suggestedZoneModelName).'</code> zentral angelegt und später wiedererkannt.</div>';
} else {
    echo '<div class="uk-alert-warning" uk-alert><strong>Zonenmodell-Erkennung:</strong> Keine PLZ-Struktur im Import gefunden. Es wird kein Zonenmodell automatisch erkannt.</div>';
}
echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-matrix-meta">';
echo '<div><div class="w-kpi-label">Status</div><div class="w-card-title">'.($preview['ok'] ? 'OK' : 'Fehler').'</div></div>';
echo '<div><div class="w-kpi-label">Land</div><div class="w-card-title">'.\e($preview['country_code'] ?: '—').'</div></div>';
echo '<div><div class="w-kpi-label">Zonen</div><div class="w-card-title">'.\e($preview['zone_numbers'] ? implode(', ', $preview['zone_numbers']) : '—').'</div></div>';
echo '<div><div class="w-kpi-label">Zeilen</div><div class="w-card-title">'.(int)$preview['row_count'].'</div></div>';
echo '<div><div class="w-kpi-label">Preise</div><div class="w-card-title">'.(int)$preview['price_count'].'</div></div>';
$meta = (array)($preview['metadata'] ?? []);
if ($meta) {
    echo '<div><div class="w-kpi-label">Lademittel</div><div class="w-card-title">'.\e((string)($meta['lm'] ?? $meta['lademittel'] ?? '—')).'</div></div>';
    echo '<div><div class="w-kpi-label">Höhe</div><div class="w-card-title">'.\e(trim((string)($meta['höhe'] ?? $meta['hoehe'] ?? '')).' '.trim((string)($meta['höhe_unit'] ?? $meta['hoehe_unit'] ?? '')) ?: '—').'</div></div>';
    echo '<div><div class="w-kpi-label">Gewicht</div><div class="w-card-title">'.\e(trim((string)($meta['gewicht'] ?? '')).' '.trim((string)($meta['gewicht_unit'] ?? '')) ?: '—').'</div></div>';
    echo '<div><div class="w-kpi-label">Preisbasis</div><div class="w-card-title">'.\e((string)($meta['preis'] ?? '—')).'</div></div>';
}
echo '</div></div>';
if (!empty($preview['zone_numbers']) && !empty($preview['rows'])) {
    echo '<div class="w-matrix-scroll uk-margin-bottom"><table class="uk-table uk-table-divider uk-table-hover w-matrix-table"><thead><tr><th>Zeile</th><th>Gewicht von</th><th>Gewicht bis</th><th>Info</th><th>Importlogik</th>';
    foreach ($preview['zone_numbers'] as $zoneNumber) { echo '<th class="uk-text-right">Zone '.(int)$zoneNumber.(!empty($preview['metadata']['zone_labels'][$zoneNumber]) ? '<div class="w-small w-muted">'.\e($preview['metadata']['zone_labels'][$zoneNumber]).'</div>' : '').'</th>'; }
    echo '</tr></thead><tbody>';
    foreach ($preview['rows'] as $row) {
        echo '<tr><td><strong>'.\e($row['row_key']).'</strong><div class="w-small w-muted">Zeile '.(int)($row['line'] ?? 0).'</div></td><td>'.($row['weight_from_kg'] === null ? '—' : \e(number_format((float)$row['weight_from_kg'], 3, ',', '.')).' kg').'</td><td>'.($row['weight_to_kg'] === null ? '—' : \e(number_format((float)$row['weight_to_kg'], 3, ',', '.')).' kg').'</td><td>'.\e((string)($row['info'] ?: '—')).'</td><td>'.\e(!empty($row['is_additional_weight']) ? 'Preis je weitere 100 kg (unverändert)' : (($isPalletTier || ($preview['price_basis'] ?? '') === 'GW') ? 'Gesamtpreis je Sendung' : (($preview['price_basis'] ?? '') === 'PP' ? 'Paketpreis je Paket' : (isset($preview['price_basis']) && $row['mode'] === 'VP' ? 'Sendungspreis (unverändert)' : (($preview['schema'] ?? '') === \App\Services\FreightMatrixBundleParser::SCHEMA ? 'Preis je Bund (unverändert)' : FreightMatrixParser::modeLabel($row['mode'])))))).'</td>';
        foreach ($preview['zone_numbers'] as $zoneNumber) {
            $price = $row['prices'][$zoneNumber] ?? null;
            echo '<td class="uk-text-right">'.($price === null ? '<span class="w-muted">—</span>' : \e(number_format((float)$price, 2, ',', '.')).' €').'</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
if ($preview['ok']) {
    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.\csrf_field().'<input type="hidden" name="action" value="import_matrix_schema"><input type="hidden" name="set_id" value="'.(int)$setId.'">';
    if (isset($preview['price_basis'])) { echo '<input type="hidden" name="matrix_import_price_basis" value="'.\e($preview['price_basis']).'">'; }
    echo '<textarea name="matrix_import_text" style="display:none">'.\e($preview['raw']).'</textarea>';
    echo '<input type="hidden" name="matrix_import_sender_location" value="'.\e($importSenderLocation).'">';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_replace" value="1" '.(isset($_POST['matrix_import_replace']) ? 'checked' : '').'> bestehende Preiszeilen und Preise dieser Matrix ersetzen</label></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_create_zones" value="1" '.(isset($_POST['matrix_import_create_zones']) ? 'checked' : '').'> fehlende Zonen und Zonenmodell zentral anlegen/synchronisieren</label></div>';
    echo '<div class="uk-width-1-1 uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Import jetzt durchführen</button> <a class="uk-button uk-button-default" href="/system/settings/tariff-matrix?set_id='.(int)$setId.'">Abbrechen</a></div>';
    echo '</div></form>';
} else {
    echo '<div class="uk-alert-primary" uk-alert>Bitte CSV korrigieren und erneut testen. Es wurden keine Daten gespeichert.</div>';
}
\page_end();
