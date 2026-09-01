<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
page_start('Matrix bearbeiten', 'Eine Matrix fokussiert bearbeiten: Grunddaten bei Bedarf öffnen, Import/Kopie optional, Preise direkt pflegen.'); alert_saved();
    if (isset($_GET['row_added'])) { echo '<div class="uk-alert-success" uk-alert><strong>Zeile wurde angelegt.</strong>'.(isset($_GET['new_row_id']) ? ' Neue Zeilen-ID: '.(int)$_GET['new_row_id'] : '').'</div>'; }
    if (isset($_GET['row_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Zeile konnte nicht angelegt werden.</strong><br>'.e((string)$_GET['row_error']).'</div>'; }
    if (isset($_GET['zone_deleted'])) { echo '<div class="uk-alert-success" uk-alert><strong>Zone wurde gelöscht.</strong><br>Zugehörige Preise und PLZ-Bereiche wurden entfernt; bestehende Angebotszeilen verlieren nur die Zonenzuordnung.</div>'; }
    if (isset($_GET['zone_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Zone konnte nicht gelöscht werden.</strong><br>'.e((string)$_GET['zone_error']).'</div>'; }
    if (isset($_GET['copied'])) { echo '<div class="uk-alert-success" uk-alert><strong>Frachtmatrix wurde kopiert.</strong><br>Die neue Matrix ist geöffnet und kann jetzt angepasst werden.</div>'; }
    if (isset($_GET['copy_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Frachtmatrix konnte nicht kopiert werden.</strong><br>'.e((string)$_GET['copy_error']).'</div>'; }
    if (isset($_GET['imported'])) {
        $zoneModelAction = (string)($_GET['zone_model_action'] ?? 'none');
        $zoneModelMessage = match ($zoneModelAction) {
            'matched' => ' Zentrales Zonenmodell wurde automatisch erkannt und zugeordnet.',
            'created' => ' Neues zentrales Zonenmodell wurde angelegt und zugeordnet.',
            'not_found' => ' Kein passendes zentrales Zonenmodell gefunden.',
            'sender_missing' => ' Kein Zonenmodell zugeordnet, weil der Absendeort fehlt.',
            'missing_tables' => ' Zonenmodell-Erkennung wurde wegen fehlender Tabellen übersprungen.',
            default => '',
        };
        echo '<div class="uk-alert-success" uk-alert><strong>Matrix wurde importiert.</strong><br>'.(int)($_GET['rows'] ?? 0).' Zeilen, '.(int)($_GET['prices'] ?? 0).' Preise und '.(int)($_GET['zones'] ?? 0).' Zonen verarbeitet.'.e($zoneModelMessage).'</div>';
    }
    if (isset($_GET['import_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Matrix-Import fehlgeschlagen.</strong><br>'.e((string)$_GET['import_error']).'</div>'; }

    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Preise bearbeiten</h2><p class="w-card-subtitle">Nur die ausgewählte Matrix ist geöffnet. Zur Übersicht zurück, wenn eine andere Matrix bearbeitet werden soll.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/tariff-matrix"><span uk-icon="list"></span> Matrix-Auswahl</a><a class="uk-button uk-button-default" href="/admin/settings/zone-models"><span uk-icon="location"></span> Zonenmodelle</a><a class="uk-button w-primary" href="/admin/settings/freight-import"><span uk-icon="upload"></span> Import</a></div></div>';
    echo '<details class="w-form-panel uk-margin-bottom"><summary><strong>Matrix wechseln / Filter anzeigen</strong></summary><form method="get" class="w-filter-grid uk-margin-top">';
    echo '<div><label>Land</label><select class="uk-select" name="filter_country" onchange="this.form.submit()"><option value="">alle Länder</option>';
    foreach($countryOptions as $countryValue=>$countryLabel){ if($countryValue==='') continue; echo '<option value="'.e($countryValue).'"'.selected($filterCountry,$countryValue).'>'.e($countryLabel).'</option>'; }
    echo '</select></div>';
    echo '<div><label>Zonenmodell</label><select class="uk-select" name="filter_zone_model" onchange="this.form.submit()"><option value="">alle Zonenmodelle</option>';
    foreach($zoneModelOptions as $zoneModelValue=>$zoneModelLabel){ echo '<option value="'.e($zoneModelValue).'"'.selected($filterZoneModel,$zoneModelValue).'>'.e($zoneModelLabel).'</option>'; }
    echo '</select></div>';
    echo '<div><label>Lademittel</label><select class="uk-select" name="filter_size" onchange="this.form.submit()"><option value="">alle Lademittel</option>';
    foreach($sizeOptions as $sizeValue=>$sizeLabel){ echo '<option value="'.e($sizeValue).'"'.selected($filterSize,$sizeValue).'>'.e($sizeLabel).'</option>'; }
    echo '</select></div>';
    echo '<div><label>Gewicht</label><select class="uk-select" name="filter_weight" onchange="this.form.submit()"><option value="">alle Gewichtsklassen</option>';
    foreach($weightOptions as $weightValue=>$weightLabel){ echo '<option value="'.e($weightValue).'"'.selected($filterWeight,$weightValue).'>'.e($weightLabel).'</option>'; }
    echo '</select></div>';
    echo '<div><label>Tarifmatrix auswählen</label><select class="uk-select" name="set_id" onchange="this.form.submit()">';
    foreach($visibleSets as $s) {
        $label = \App\Services\FreightMatrixCatalogService::classificationLabel($s).' · '.$s['name'];
        echo '<option value="'.(int)$s['id'].'"'.selected($setId,$s['id']).'>'.e($label).'</option>';
    }
    echo '</select></div><div><label>&nbsp;</label><a class="uk-button uk-button-default uk-width-1-1" href="/admin/settings/tariff-matrix">Matrix-Auswahl</a></div></form></details>'; 

    if (!$set) {
        echo '<div class="w-empty">Keine aktive Tarifmatrix vorhanden. Bitte zuerst Länder, Zonen und Tarifmatrix-Grundlagen anlegen.</div>';
        page_end();
    }

    \App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo, $setId);
    $zonesStmt = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=:id ORDER BY CAST(zone_number AS UNSIGNED) ASC, sort_order ASC, id ASC');
    $zonesStmt->execute([':id'=>$setId]); $zones=$zonesStmt->fetchAll();

    $rowsStmt = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY sort_order, pallet_count');
    $rowsStmt->execute([':id'=>$setId]); $rows=$rowsStmt->fetchAll();

    $pricesStmt = $pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:id');
    $pricesStmt->execute([':id'=>$setId]); $priceMap=[];
    foreach($pricesStmt->fetchAll() as $pr) $priceMap[$pr['price_row_id'].'_'.$pr['zone_id']] = $pr;

    $matrixLoadingLabel = trim((string)($set['pallet_type_name'] ?: ($set['loading_equipment_name'] ?: ($set['pallet_type_code'] ?: ($set['loading_equipment_code'] ?: $set['tariff_basis'])))));
    $matrixZoneLabel = \App\Services\FreightMatrixCatalogService::zoneModelLabel($set);
    $matrixValidLabel = trim((string)(($set['valid_from'] ?: 'ohne Start').' bis '.($set['valid_to'] ?: 'offen')));
    $matrixPriceCount = count($priceMap);
    $matrixFilledCells = 0;
    foreach ($priceMap as $mappedPrice) { if (isset($mappedPrice['net_price']) && $mappedPrice['net_price'] !== null && $mappedPrice['net_price'] !== '') { $matrixFilledCells++; } }
    $matrixCellCount = max(0, count($zones) * count($rows));
    $matrixFillRate = $matrixCellCount > 0 ? round(($matrixFilledCells / $matrixCellCount) * 100) : 0;
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom w-matrix-hero">';
    echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap uk-margin-small-bottom"><div><div class="w-page-kicker">Aktive Preismatrix</div><h2 class="w-card-title uk-margin-remove">'.e((string)$set['name']).'</h2><div class="w-small w-muted uk-margin-small-top">'.e((string)$set['country_code']).' · '.e($matrixZoneLabel).' · '.e($matrixLoadingLabel).' · '.e(\App\Services\FreightMatrixCatalogService::weightClassLabel($set)).'</div></div><div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/tariffs?edit='.(int)$setId.'"><span uk-icon="settings"></span> Stammdaten</a><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/zone-models"><span uk-icon="location"></span> Zonen</a></div></div>';
    echo '<div class="w-matrix-meta w-matrix-meta-v329">';
    echo '<div><div class="w-kpi-label">Land</div><div class="w-card-title">'.e($set['country_code']).'</div></div>';
    echo '<div><div class="w-kpi-label">Zonenmodell</div><div class="w-card-title">'.e($matrixZoneLabel).'</div></div>';
    echo '<div><div class="w-kpi-label">Lademittel</div><div class="w-card-title">'.e($matrixLoadingLabel ?: 'offen').'</div></div>';
    echo '<div><div class="w-kpi-label">Gewicht</div><div class="w-card-title">'.e(\App\Services\FreightMatrixCatalogService::weightClassLabel($set)).'</div></div>';
    echo '<div><div class="w-kpi-label">Zonen</div><div class="w-card-title">'.count($zones).'</div></div>';
    echo '<div><div class="w-kpi-label">Zeilen</div><div class="w-card-title">'.count($rows).'</div></div>';
    echo '<div><div class="w-kpi-label">Preise</div><div class="w-card-title">'.(int)$matrixPriceCount.' / '.(int)$matrixCellCount.'</div></div>';
    echo '<div><div class="w-kpi-label">Füllgrad</div><div class="w-card-title">'.(int)$matrixFillRate.'%</div></div>';
    echo '</div><div class="w-small w-muted uk-margin-small-top">Gültigkeit: '.e($matrixValidLabel).' · Währung: '.e((string)$set['currency']).'. Die linke Spalte und die Zonen-Kopfzeile bleiben beim Scrollen sichtbar.</div></div>';

    echo '<details id="import-matrix" class="w-form-panel uk-margin-bottom" open><summary><strong>Excel-Import</strong> <span class="w-small w-muted">Preise einfügen, Zonenmodell automatisch erkennen</span></summary><form method="post" enctype="multipart/form-data" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="set_id" value="'.(int)$setId.'"><input type="hidden" name="action" value="preview_matrix_import">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-bottom"><div><h2 class="w-card-title">Frachtpreise importieren</h2><p class="w-card-subtitle">Excel-Daten einfügen oder CSV hochladen. Land, Zonen und PLZ-Struktur werden erkannt; Lademittel, Gewicht und Höhe bleiben in der Matrix-Zuordnung bzw. im Angebot.</p></div><div class="w-actions"><button class="uk-button uk-button-default" type="submit"><span uk-icon="search"></span> Vorschau prüfen</button><button class="uk-button w-primary" name="direct_matrix_import" value="1" type="submit" onclick="return confirm(&quot;Import ohne Vorschau direkt durchführen?&quot;);"><span uk-icon="upload"></span> Direkt importieren</button></div></div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-1@m"><label>CSV-Datei hochladen</label><input class="uk-input" type="file" name="matrix_import_file" accept=".csv,.txt,text/csv,text/plain"><div class="w-small w-muted">CSV mit Semikolon oder Tabulator. Komma-CSV funktioniert nur bei korrekt quotierten Preiswerten. UTF-8 empfohlen. Wenn eine Datei gewählt ist, wird der Textbereich darunter ignoriert.</div></div>';
    $matrixImportSenderLocation = trim((string)(($set['zone_model_sender_location'] ?? '') ?: ($set['country_scope'] ?? '')));
    echo '<div class="uk-width-1-1@m"><label>Absendeort / Standort für Zonenmodell</label><input class="uk-input" name="matrix_import_sender_location" value="'.e($matrixImportSenderLocation).'" placeholder="z.B. STMK oder 8502 Premstätten"><div class="w-small w-muted">Der Absendeort ist Teil der Zonenmodell-Erkennung. Gleiche PLZ-Struktur mit anderem Absendeort wird als eigenes zentrales Zonenmodell geführt.</div></div>';
    echo '<div class="uk-width-1-1"><label>Oder Importdaten einfügen</label><textarea class="uk-textarea" rows="10" name="matrix_import_text" placeholder="AT	Zone 1	Zone 2	Zone 3	Zone 4\nPLZ	10	20	30	40\nPLZ	11	21	31	41\n1 EUP	72,00 €	72,00 €	80,00 €	80,00 €\n2 EUP	108,00 €	108,00 €	120,00 €	120,00 €"></textarea><div class="w-small w-muted">Direkt aus Excel unter Mac oder Windows kopieren und hier einfügen. Unterstützt werden variabel viele Zonen, optional mehrere PLZ-Zeilen und beliebig viele Paletten-/Preiszeilen. Land steht entweder in A1 oder in der Metazeile <code>Land</code>; Lademittel, Gewicht und Höhe werden im Angebot definiert. Preise mit Dezimalkomma, Tausenderpunkt und € werden erkannt.</div></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_replace" value="1" checked> bestehende Preiszeilen und Preise dieser Matrix ersetzen</label></div>';
    echo '<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="matrix_import_create_zones" value="1" checked> fehlende Zonen und Zonenmodell zentral anlegen/synchronisieren</label></div>';
    echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Zielmatrix:</strong> '.e(\App\Services\FreightMatrixCatalogService::classificationLabel($set)).'<br><strong>Schema:</strong> Einfaches Excel-Format <code>Land | Zone 1 | Zone 2 …</code>, danach optional mehrere <code>PLZ</code>-Zeilen und anschließend die Preiszeilen. Das bisherige Metadaten- und Zonen/FP/VP/WP-Schema bleibt ebenfalls unterstützt. Der Import befüllt die aktuell ausgewählte Matrix-Zuordnung.</div></div>';
    echo '</div></form></details>';

    echo '<details id="copy-matrix" class="w-form-panel uk-margin-bottom"><summary><strong>Matrix kopieren</strong> <span class="w-small w-muted">nur bei Bedarf öffnen</span></summary><form method="post" class="uk-margin-top" onsubmit="return confirm(&quot;Diese Frachtmatrix inklusive Zonen, Preiszeilen und Preisen kopieren?&quot;);">'.csrf_field().'<input type="hidden" name="action" value="copy_current_matrix"><input type="hidden" name="set_id" value="'.(int)$setId.'"><input type="hidden" name="zone_model_id" value="'.(int)($set['zone_model_id'] ?? 0).'">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-bottom"><div><h2 class="w-card-title">Frachtmatrix kopieren</h2><p class="w-card-subtitle">Erzeugt eine neue Matrix aus der aktuellen Matrix inklusive Zonen, PLZ-Bereichen, Palettenzeilen und Preisen.</p></div><button class="uk-button uk-button-default"><span uk-icon="copy"></span> Kopie erstellen</button></div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Name der neuen Matrix</label><input class="uk-input" name="copy_name" value="'.e('Kopie von '.(string)$set['name']).'" required></div>';
    echo '<div class="uk-width-1-4@m"><label>Land</label>'.country_select_html('copy_country_code', (string)$set['country_code'], true).'</div>';
    echo '<div class="uk-width-1-4@m"><label>Geltungsbereich</label><input class="uk-input" name="copy_country_scope" value="'.e((string)($set['country_scope'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Gültig ab</label><input class="uk-input" type="date" name="copy_valid_from" value="'.e((string)($set['valid_from'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Gültig bis</label><input class="uk-input" type="date" name="copy_valid_to" value="'.e((string)($set['valid_to'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-2@m uk-flex uk-flex-middle"><label><input class="uk-checkbox" type="checkbox" name="copy_prices" value="1" checked> Preise mitkopieren</label></div>';
    echo '</div></form></details>';

    if (db_table_exists($pdo, 'freight_pallet_types')) { wenzel_ensure_freight_pallet_short_label_column($pdo); }
    $palletTypeOptions = db_table_exists($pdo, 'freight_pallet_types') ? $pdo->query('SELECT * FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll() : [];
    echo '<details class="w-form-panel uk-margin-bottom"><summary><strong>Grunddaten / Zuordnung öffnen</strong> <span class="w-small w-muted">Land, Zonenmodell, Lademittel, Gewicht</span></summary><form method="post" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="action" value="save_matrix_meta"><input type="hidden" name="set_id" value="'.(int)$setId.'">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-bottom"><div><h2 class="w-card-title">Matrix-Zuordnung</h2><p class="w-card-subtitle">Eindeutige Klassifikation für Wartung: Land → Zonenmodell → Lademittel → Gewicht. Das Zonenmodell enthält Standort-/PLZ-Logik.</p></div><button class="uk-button uk-button-default"><span uk-icon="check"></span> Grunddaten speichern</button></div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Name der Matrix</label><input class="uk-input" name="name" value="'.e($set['name']).'" required></div>';
    echo '<div class="uk-width-1-4@m"><label>Land</label>'.country_select_html('country_code', (string)$set['country_code'], true).'</div>';
    echo '<div class="uk-width-1-4@m"><label>Währung</label><input class="uk-input" name="currency" maxlength="3" value="'.e($set['currency']).'" required></div>';
    $zoneModelOptionsForSet = \App\Services\FreightMatrixCatalogService::zoneModelOptions($pdo, (string)($set['country_code'] ?? 'AT'));
    echo '<div class="uk-width-1-2@m"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id"><option value="0">Neues/individuelles Zonenmodell über Name unten</option>';
    foreach ($zoneModelOptionsForSet as $zm) { echo '<option value="'.(int)$zm['id'].'"'.selected((int)($set['zone_model_id'] ?? 0), (int)$zm['id']).'>'.e($zm['name']).($zm['sender_location_label'] ? ' · '.e($zm['sender_location_label']) : '').'</option>'; }
    echo '</select></div>';
    echo '<div class="uk-width-1-4@m"><label>Neues Zonenmodell</label><input class="uk-input" name="zone_model_name" value="'.e($set['zone_model_name'] ?? '').'" placeholder="z.B. Ab Premstätten"></div>';
    echo '<div class="uk-width-1-4@m"><label>Absender-/Standortlogik</label><input class="uk-input" name="zone_model_sender_location" value="'.e(($set['zone_model_sender_location'] ?? '') ?: ($set['country_scope'] ?? '')).'" placeholder="z.B. Premstätten"></div>';
    echo '<div class="uk-width-1-2@m"><label>Lademittel</label><select class="uk-select js-packmittel-select" name="pallet_type_code">';
    echo '<option value="">Bitte wählen …</option>';
    foreach ($palletTypeOptions as $pt) {
        echo '<option value="'.e($pt['code']).'" data-name="'.e($pt['name']).'" data-length="'.e((string)$pt['length_cm']).'" data-width="'.e((string)$pt['width_cm']).'"'.selected($set['pallet_type_code'] ?? '', $pt['code']).'>'.e(\App\Services\FreightMatrixCatalogService::palletTypeSelectLabel($pt)).'</option>';
    }
    echo '</select><div class="w-small w-muted">Lademittel zentral unter <a href="/admin/settings/package-sizes">Lademittel</a> verwalten.</div></div>';
    echo '<div class="uk-width-1-4@m"><label>Lademittelname</label><input class="uk-input js-packmittel-name" name="pallet_type_name" value="'.e($set['pallet_type_name'] ?? '').'" readonly></div>';
    echo '<div class="uk-width-1-8@m"><label>Länge cm</label><input class="uk-input js-packmittel-length" type="number" step="0.01" name="pallet_length_cm" value="'.e((string)($set['pallet_length_cm'] ?? '')).'" readonly></div>';
    echo '<div class="uk-width-1-8@m"><label>Breite cm</label><input class="uk-input js-packmittel-width" type="number" step="0.01" name="pallet_width_cm" value="'.e((string)($set['pallet_width_cm'] ?? '')).'" readonly></div>';
    echo '<div class="uk-width-1-4@m"><label>Gewicht von kg</label><input class="uk-input" type="number" step="0.01" name="max_weight_from_kg" value="'.e((string)($set['max_weight_from_kg'] ?? 0)).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Gewicht bis kg</label><input class="uk-input" type="number" step="0.01" name="max_weight_to_kg" value="'.e((string)($set['max_weight_to_kg'] ?? $set['max_weight_kg'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Gültig ab</label><input class="uk-input" type="date" name="valid_from" value="'.e((string)($set['valid_from'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-4@m"><label>Gültig bis</label><input class="uk-input" type="date" name="valid_to" value="'.e((string)($set['valid_to'] ?? '')).'"></div>';
    echo '<div class="uk-width-1-2@m"><label>Geltungsbereich</label><input class="uk-input" name="country_scope" value="'.e($set['country_scope'] ?? '').'"></div>';
    echo '<div class="uk-width-1-2@m"><label>Beschreibung</label><input class="uk-input" name="description" value="'.e($set['description'] ?? '').'"></div>';
    echo '<div class="uk-width-1-4@m"><label><input class="uk-checkbox" type="checkbox" name="is_default"'.checked((bool)$set['is_default']).'> Standardmatrix</label></div>';
    echo '<div class="uk-width-1-4@m"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$set['is_active']).'> aktiv</label></div>';
    echo '</div></form></details>';

    // v424: Eigene Delete-Forms pro Zone. Dadurch ist das Löschen unabhängig vom großen Matrix-Speicherformular
    // und Browser senden garantiert action + zone_id + set_id mit.
    foreach ($zones as $zDeleteForm) {
        echo '<form id="delete-zone-'.(int)$zDeleteForm['id'].'" method="post" action="'.e($matrixBasePath).'" class="uk-hidden">'.csrf_field().'<input type="hidden" name="action" value="delete_zone"><input type="hidden" name="set_id" value="'.(int)$setId.'"><input type="hidden" name="zone_id" value="'.(int)$zDeleteForm['id'].'"></form>';
    }

    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field().'<input type="hidden" name="set_id" value="'.(int)$setId.'"><input type="hidden" name="currency" value="'.e($set['currency']).'">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-bottom"><div><h2 class="w-card-title">Preismatrix</h2><p class="w-card-subtitle">Beliebig viele Zeilen anlegen, sortieren und direkt mit Preisen befüllen. Komma und Punkt werden akzeptiert.</p></div><div class="w-actions"><button class="uk-button uk-button-default" name="action" value="add_price_row" formnovalidate><span uk-icon="plus"></span> Zeile hinzufügen</button><button class="uk-button w-primary" name="action" value="save_prices"><span uk-icon="check"></span> Matrix speichern</button></div></div>';

    $zonePlzMap = offer_zone_plz_labels(array_map(fn($z) => (int)$z['id'], $zones));
    if (!$zones || !$rows) {
        echo '<div class="w-empty">Für diese Matrix fehlen noch Zonen oder Palettenzeilen. Wenn Zonen vorhanden sind, lege über „Zeile hinzufügen“ die erste Palettenzeile an. Zonen werden unter „Länder & Zonen“ gepflegt.</div>';
    } else {
        echo '<div class="w-matrix-toolbar uk-margin-small-bottom"><div class="w-small w-muted">'.count($rows).' Preiszeilen × '.count($zones).' Zonen · Eingabe mit Komma oder Punkt möglich</div><div class="w-small w-muted">Tipp: horizontal scrollen, Kopf und erste Spalte bleiben fixiert.</div></div>';
        echo '<div class="w-matrix-scroll w-matrix-scroll-v329"><table class="uk-table uk-table-divider uk-table-hover w-matrix-table w-matrix-table-v329"><thead><tr><th class="w-matrix-corner"><span>Zeile / Einheit</span></th>';
        foreach($zones as $z) {
            $zoneName = trim((string)($z['zone_name'] ?: ('Zone '.(string)$z['zone_number'])));
            echo '<th class="uk-text-right w-zone-head"><span class="w-zone-name">'.e($zoneName).'</span><span class="w-zone-number">Zone '.e((string)$z['zone_number']).'</span><button class="uk-button uk-button-default uk-button-small w-zone-delete" type="submit" name="delete_zone_id" value="'.(int)$z['id'].'" formnovalidate onclick="return confirm(&quot;Diese Zone inklusive aller Preise und PLZ-Bereiche wirklich löschen? Bereits erfasste Angebotszeilen verlieren die Zonenzuordnung.&quot;)" title="Zone löschen" aria-label="Zone '.e((string)$z['zone_number']).' löschen"><span uk-icon="trash"></span></button></th>';
        }
        echo '</tr><tr class="w-matrix-plz-row"><th><span>PLZ-Bereich</span></th>';
        foreach($zones as $z) {
            $plzLabel = trim((string)($zonePlzMap[(int)$z['id']] ?? ''));
            echo '<th class="uk-text-right"><span class="w-zone-plz" title="'.e($plzLabel).'">'.e($plzLabel !== '' ? $plzLabel : '—').'</span></th>';
        }
        echo '</tr></thead><tbody>';
        foreach($rows as $r) {
            $rowLabel = trim((string)($r['row_label'] ?? ''));
            $rowLabelDisplay = $rowLabel !== '' ? $rowLabel : ((int)$r['pallet_count'].' PAL');
            echo '<tr><td class="w-matrix-row-admin w-matrix-row-admin-v329"><div class="w-row-main"><strong>'.e($rowLabelDisplay).'</strong><span>'.(int)$r['pallet_count'].' PAL/WP</span></div><div class="w-row-edit-grid">';
            echo '<label><span>Sort.</span><input class="uk-input uk-form-small" type="number" name="row['.(int)$r['id'].'][sort_order]" value="'.e((string)$r['sort_order']).'"></label>';
            echo '<label><span>Bezeichnung</span><input class="uk-input uk-form-small" name="row['.(int)$r['id'].'][row_label]" value="'.e($r['row_label']).'" required></label>';
            echo '<label><span>PAL</span><input class="uk-input uk-form-small" type="number" min="0" name="row['.(int)$r['id'].'][pallet_count]" value="'.(int)$r['pallet_count'].'"></label>';
            echo '<label><span>Gewicht von kg</span><input class="uk-input uk-form-small" type="number" min="0" step="0.001" name="row['.(int)$r['id'].'][weight_from_kg]" value="'.e((string)($r['weight_from_kg'] ?? '')).'"></label>';
            echo '<label><span>Gewicht bis kg</span><input class="uk-input uk-form-small" type="number" min="0" step="0.001" name="row['.(int)$r['id'].'][weight_to_kg]" value="'.e((string)($r['weight_to_kg'] ?? '')).'"></label>';
            echo '<label><span>Info</span><input class="uk-input uk-form-small" maxlength="500" name="row['.(int)$r['id'].'][info_text]" value="'.e((string)($r['info_text'] ?? '')).'" placeholder="Optionaler Hinweis"></label>';
            echo '</div><button class="uk-button uk-button-default uk-button-small w-row-delete" name="delete_row_id" value="'.(int)$r['id'].'" formnovalidate onclick="return confirm(&quot;Diese Matrix-Zeile inklusive Preise löschen?&quot;)"><span uk-icon="trash"></span> Löschen</button></td>';
            foreach($zones as $z) {
                $pr = $priceMap[$r['id'].'_'.$z['id']] ?? null;
                $value = $pr ? number_format((float)$pr['net_price'], 2, ',', '') : '';
                $cellClass = $value === '' ? ' w-price-empty' : ' w-price-filled';
                echo '<td class="w-matrix-price-cell'.$cellClass.'"><input class="uk-input w-matrix-input" name="price['.(int)$r['id'].']['.(int)$z['id'].']" value="'.e($value).'" placeholder="0,00" inputmode="decimal" aria-label="Preis '.e($rowLabelDisplay).' / '.e((string)($z['zone_name'] ?? '')).'" /></td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    echo '<div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><button class="uk-button uk-button-default" name="action" value="add_price_row" formnovalidate><span uk-icon="plus"></span> Weitere Zeile hinzufügen</button><button class="uk-button w-primary" name="action" value="save_prices"><span uk-icon="check"></span> Matrix speichern</button></div></form>';
    echo '<script>(function(){const sel=document.querySelector(".js-packmittel-select"); if(!sel){return;} const n=document.querySelector(".js-packmittel-name"), l=document.querySelector(".js-packmittel-length"), w=document.querySelector(".js-packmittel-width"); function sync(){const o=sel.options[sel.selectedIndex]; if(!o){return;} if(n){n.value=o.dataset.name||"";} if(l){l.value=o.dataset.length||"";} if(w){w.value=o.dataset.width||"";}} sel.addEventListener("change",sync); if(sel.value){sync();}})();</script>';

    page_end();
