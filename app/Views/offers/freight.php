<?php declare(strict_types=1);
    $isDestinationMatrix = ($selectedSet['tariff_basis'] ?? '') === 'IBC_DESTINATIONS';
    $isPalletToll = \App\Services\FreightMatrixPalletToll::isMatrix($selectedSet ?? []);
    $palletTollDraft = $isPalletToll && isset($_GET['pallet_toll_error']) ? ($_SESSION[\App\Services\FreightMatrixPalletTollEdit::draftKey((int)$offerId, (int)$blockInstanceId, (int)$selectedSetId)] ?? []) : [];
    $isCountryParcel = ($selectedSet['tariff_basis'] ?? '') === 'PARCEL_COUNTRIES';
    $matrixZoneScreenLabel = static fn(string $label): string => preg_replace('/^Rückholer(?=\s|$)/u', 'RH', $label) ?? $label;
    page_back_action('/system/offers/show?id='.(int)$offerId, 'Zurück zum Angebot');
    page_start('Frachtkosten erfassen', 'Angebot '.$offer['offer_number'].' · '.($offer['customer_name'] ?? '')); alert_saved();
    if (isset($_GET['template_loaded'])) { echo '<div class="uk-alert-success" uk-alert>Aktuelle Bausteinvorlage wurde geladen. Bitte prüfen Sie den Inhalt und speichern Sie weitere Anpassungen bei Bedarf.</div>'; }
    if (isset($_GET['wp_retired'])) { echo '<div class="uk-alert-warning" uk-alert>WP wird nicht mehr verwendet. Bitte eine konkrete Menge erfassen und bei Bedarf „ab Menge“ auswählen.</div>'; }
    if (isset($_GET['parcel_matrix_error'])) {
        echo '<div class="uk-alert-danger" uk-alert>'.e($_GET['parcel_matrix_error']==='price' ? 'Bitte gültige Paketpreise eingeben. Nicht verfügbare Tarife mit „–“ über den Excel-Import übernehmen; Eingaben wurden erhalten.' : 'Länderzeilen werden über die Paket-Ländertabelle importiert und nicht als Lademittelmengen nummeriert.').'</div>';
    }
    if (isset($_GET['matrix_saved'])) { echo '<div class="uk-alert-success" uk-alert>Kostenmatrix wurde gespeichert.</div>'; }
    if (isset($_GET['matrix_deleted']) || isset($_GET['deleted'])) {
        echo '<div class="uk-alert-success" uk-alert>Die kundenspezifische Matrix dieses Bausteins wurde gelöscht. Die zentrale Tarifmatrix bleibt erhalten.</div>';
    }
    if (isset($_GET['matrix_row_deleted'])) {
        echo '<div class="uk-alert-success" uk-alert>Die Matrixzeile wurde aus diesem Angebot gelöscht.</div>';
    }
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Frachtkosten effizient erfassen</h2><p class="w-card-subtitle">Excel vom Frachtführer einfügen, zentrale Zonenlogik nutzen und nur die Angebotsmatrix bearbeiten. Lademittel, Gewicht und Höhe bleiben Angebotsdaten.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/offers/freight-template?offer_id='.(int)$offerId.'&amp;block_instance_id='.(int)$blockInstanceId.'"><span uk-icon="download"></span> Leere Matrix herunterladen</a></div></div>';
    if (isset($_GET['matrix_loaded'])) { echo '<div class="uk-alert-success" uk-alert>Matrixdaten wurden in die kundenspezifische Bearbeitungsmaske übernommen.</div>'; }
    if (!empty($autoMaterializedOfferMatrix)) { echo '<div class="uk-alert-primary" uk-alert>Frachtkostentabelle wurde automatisch im Angebot gespeichert.</div>'; }
    if (isset($_GET['customer_matrix_saved'])) { echo '<div class="uk-alert-success" uk-alert>Kundenspezifische Matrix wurde gespeichert und wird im Angebot verwendet.</div>'; }
    if (isset($_GET['general_matrix_saved'])) { echo '<div class="uk-alert-success" uk-alert>Kundenspezifische Werte wurden in die allgemeine Matrix zurückgeführt.</div>'; }
    if (isset($_GET['matrix_row_added'])) { echo '<div class="uk-alert-success" uk-alert>Neue Matrixzeile wurde angelegt. Bitte die Preise je Zone ergänzen und speichern.</div>'; }
    if (isset($_GET['matrix_row_moved'])) { echo '<div class="uk-alert-success" uk-alert>Matrixzeile wurde verschoben.</div>'; }
    if (isset($_GET['zone_adjustment_saved'])) { echo '<div class="uk-alert-success" uk-alert>Zonenweise Preisänderung wurde auf die Angebotsmatrix angewendet.</div>'; }
    if (isset($_GET['matrix_rows_renumbered'])) { echo '<div class="uk-alert-success" uk-alert>Matrixzeilen wurden neu nummeriert.</div>'; }
    if (isset($_GET['matrix_prices_converted'])) {
        $convertedMode = (string)$_GET['matrix_prices_converted'];
        $convertedText = $convertedMode === 'multiply' ? 'Lademittelpreise wurden zu Sendungspreisen multipliziert.' : 'Sendungspreise wurden zu Lademittelpreisen dividiert.';
        echo '<div class="uk-alert-success" uk-alert>'.e($convertedText).'</div>';
    }
    if (isset($_GET['assistant_match'])) { echo '<div class="uk-alert-success" uk-alert>Passende Matrix wurde anhand der Frachtdaten gefunden. Bitte prüfen und übernehmen.</div>'; }
    if (isset($_GET['matrix_not_found'])) { echo '<div class="uk-alert-warning" uk-alert><strong>Keine passende Matrix gefunden.</strong> Bitte CSV/Excel importieren, ähnliche Matrix kopieren oder unter Tarifmatrix eine neue Stammmatrix anlegen.</div>'; }
    if (isset($_GET['matrix_rows_sorted'])) { echo '<div class="uk-alert-success" uk-alert>Matrixzeilen wurden nach Zeilenbezeichnung sortiert.</div>'; }
    if (isset($_GET['matrix_basis_saved'])) {
        Ui::toast(
            'Die Grunddaten wurden ausschließlich für dieses Angebot aktualisiert.',
            'success',
            'Grunddaten gespeichert'
        );
        echo '<script>(function(){try{var u=new URL(window.location.href);u.searchParams.delete("matrix_basis_saved");history.replaceState({},"",u.pathname+(u.search?u.search:"")+(u.hash||""));}catch(e){}})();</script>';
    }
    if (!empty($_GET['excel_import_error'])) {
        $excelImportError = \App\Services\OfferFreightImportFeedback::resolve((int)$offerId, (int)$blockInstanceId, $_GET['excel_import_error']);
        echo '<script>(function(){var run=function(){var message=' . json_encode('<span uk-icon="icon: warning"></span> <strong>Excel-Import fehlgeschlagen</strong><br>'.e($excelImportError), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) . ';if(window.UIkit&&UIkit.notification){UIkit.notification({message:message,status:"danger",pos:"top-center",timeout:7000});}else{alert("Excel-Import fehlgeschlagen: "+' . json_encode($excelImportError, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) . ');}try{var u=new URL(window.location.href);u.searchParams.delete("excel_import_error");history.replaceState({},"",u.pathname+(u.search?u.search:"")+(u.hash||""));}catch(e){}};if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run);}else{run();}})();</script>';
    }
    if (isset($_GET['excel_imported'])) {
        $excelRows = (int)($_GET['excel_rows'] ?? 0);
        $excelCells = (int)($_GET['excel_cells'] ?? 0);
        $zoneModelAction = (string)($_GET['zone_model_action'] ?? 'none');
        $zoneModelText = match ($zoneModelAction) {
            'matched' => '<br>Zonenmodell wurde gefunden und zugeordnet.',
            'created' => '<br>Neues Zonenmodell wurde zentral angelegt.',
            'sender_missing' => '<br>Zonenmodell wurde nicht zugeordnet, weil der Absendeort fehlt.',
            'not_found' => '<br>Kein passendes Zonenmodell zugeordnet.',
            default => '',
        };
        $excelMessage = '<span uk-icon="icon: check"></span> <strong>Excel-Import abgeschlossen</strong><br>'.$excelRows.' Preiszeilen und '.$excelCells.' Preisfelder wurden in die kundenspezifische Matrix übernommen.'.$zoneModelText;
        echo '<script>(function(){var run=function(){var message=' . json_encode($excelMessage, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . ';if(window.UIkit&&UIkit.notification){UIkit.notification({message:message,status:"success",pos:"top-center",timeout:5000});}else{alert("Excel-Import abgeschlossen. '.$excelRows.' Preiszeilen und '.$excelCells.' Preisfelder wurden übernommen.");}try{var u=new URL(window.location.href);["excel_imported","excel_rows","excel_cells","zone_model_action"].forEach(function(k){u.searchParams.delete(k);});history.replaceState({},"",u.pathname+(u.search?u.search:"")+(u.hash||""));}catch(e){}};if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run);}else{run();}})();</script>';
    }

    echo '<div class="uk-alert-primary" uk-alert data-w-toast-ignore="1"><strong>Ablauf:</strong> 1. Frachtdaten mit Excel-Tabelle einfügen · 2. Werte bearbeiten und Matrix speichern. Die '.($isPalletToll ? 'spaltenweise' : ($isDestinationMatrix ? 'ortsweise' : 'zonenweise')).' Preisänderung bleibt am Ende der Matrixbearbeitung.</div>';
    $matrixDestinationCountry = \App\Services\OfferFreightImportCountry::forBlock($freightBlockData, (string)($recipientCountry ?? ''));
    if ($matrixDestinationCountry !== '') { echo '<div class="uk-alert-primary" uk-alert><strong>Bestimmungsland dieser Matrix:</strong> '.e(\App\Views\OfferDestinationRenderer::countryLabel($matrixDestinationCountry, $countryOptions)).'.</div>'; }

    if (!$sets) {
        echo '<div class="uk-alert-warning" uk-alert><h3>Keine aktive Tarifmatrix vorhanden</h3><p>Bitte zuerst unter „Tarifmatrix verwalten“ einen aktiven Tarif anlegen.</p></div>';
    }

    $assistantBlockData = $freightBlockData;
    $assistantFreightBlockType = null;
    if ($blockInstanceId > 0) {
        foreach (\App\Services\OfferLogisticsContextService::blocksForOffer((int)$offerId) as $contextBlock) {
            if ((int)($contextBlock['id'] ?? 0) !== (int)$blockInstanceId) { continue; }
            $detectedFreightBlockType = \App\Services\OfferLogisticsContextService::freightTypeFromBlock($contextBlock);
            $assistantFreightBlockType = in_array($detectedFreightBlockType, ['ltl', 'ftl'], true)
                ? $detectedFreightBlockType
                : null;
            break;
        }
    }
    $assistantOrigin = (string)($assistantBlockData['freight_matrix_assistant_origin_label'] ?? '');
    $assistantDestinationCountry = (string)($assistantBlockData['freight_matrix_assistant_destination_country'] ?? ($selectedCountry ?: ($recipientCountry ?: 'AT')));
    $assistantLoadUnit = (string)($assistantBlockData['freight_matrix_assistant_load_unit_code'] ?? ($assistantBlockData['freight_matrix_basis_pallet_type_code'] ?? ''));
    $assistantLoadUnitName = (string)($assistantBlockData['freight_matrix_basis_pallet_type_name'] ?? $assistantLoadUnit);
    $assistantWeightFrom = (string)($assistantBlockData['freight_matrix_assistant_weight_from'] ?? $assistantBlockData['freight_matrix_basis_weight_from'] ?? '');
    $assistantWeightTo = (string)($assistantBlockData['freight_matrix_assistant_weight_to'] ?? $assistantBlockData['freight_matrix_basis_weight_to'] ?? '');
    $assistantLength = (string)($assistantBlockData['freight_matrix_assistant_length_cm'] ?? $assistantBlockData['freight_matrix_basis_pallet_length_cm'] ?? '');
    $assistantWidth = (string)($assistantBlockData['freight_matrix_assistant_width_cm'] ?? $assistantBlockData['freight_matrix_basis_pallet_width_cm'] ?? '');
    $assistantHeight = (string)($assistantBlockData['freight_matrix_assistant_height_cm'] ?? $assistantBlockData['freight_matrix_basis_pallet_height_cm'] ?? '');
    $assistantStackable = (string)($assistantBlockData['freight_matrix_assistant_stackable'] ?? $assistantBlockData['freight_matrix_basis_stackable'] ?? '');
    $senderCountry = (string)($assistantBlockData['freight_matrix_sender_country'] ?? ($selectedCountry ?: 'AT'));
    $importDestinationCountry = (string)($assistantBlockData['freight_matrix_basis_country_code'] ?? ($recipientCountry ?: ($selectedCountry ?: 'AT')));
    $senderZip = (string)($assistantBlockData['freight_matrix_sender_zip'] ?? '');
    $senderCity = (string)($assistantBlockData['freight_matrix_sender_city'] ?? '');
    $importDraft = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $draftRaw = $_SESSION['freight_import_draft_'.$offerId.'_'.$blockInstanceId] ?? [];
        if (is_array($draftRaw)) { $importDraft = $draftRaw; }
    }
    if (is_array($freightImportDraft ?? null)) { $importDraft = $freightImportDraft; }
    $freightImportErrors = $freightImportErrors ?? [];
    $importFieldError = static function (string $field) use ($freightImportErrors): string {
        $message = $freightImportErrors[$field] ?? '';
        return '<div class="w-small uk-text-danger" tabindex="-1" id="freight-import-error-'.e($field).'" data-freight-field-error="'.e($field).'"'.($message === '' ? ' hidden' : '').'>'.e($message).'</div>';
    };
    $importInvalidAttr = static fn (string $field): string => isset($freightImportErrors[$field]) ? ' aria-invalid="true"' : '';
    $draftExcelMatrix = (string)($importDraft['excel_matrix_data'] ?? '');
    $draftImportPriceBasis = (string)($importDraft['matrix_import_price_basis'] ?? ($selectedSet['import_price_basis'] ?? ''));
    // Nutzerentscheidung 09.11.2026 (E4, E10, E11): Feld „Zonenangaben“ nur bei eingeschaltetem neuen Importablauf.
    $freightLayoutImportEnabled ??= \App\Services\FreightMatrixAiService::layoutImportEnabled();
    $draftImportZoneKind = (string)($importDraft['matrix_import_zone_kind'] ?? '');
    if (array_key_exists('freight_destination_country', $importDraft)) { $importDestinationCountry = (string)$importDraft['freight_destination_country']; }
    if (isset($importDraft['freight_sender_country'])) { $senderCountry = (string)$importDraft['freight_sender_country']; }
    if (isset($importDraft['freight_sender_zip'])) { $senderZip = (string)$importDraft['freight_sender_zip']; }
    if (isset($importDraft['freight_sender_city'])) { $senderCity = (string)$importDraft['freight_sender_city']; }
    if (isset($importDraft['freight_load_unit_code'])) { $assistantLoadUnit = (string)$importDraft['freight_load_unit_code']; }
    if (isset($importDraft['freight_weight_from'])) { $assistantWeightFrom = (string)$importDraft['freight_weight_from']; }
    if (isset($importDraft['freight_weight_to'])) { $assistantWeightTo = (string)$importDraft['freight_weight_to']; }
    if (isset($importDraft['freight_length_cm'])) { $assistantLength = (string)$importDraft['freight_length_cm']; }
    if (isset($importDraft['freight_width_cm'])) { $assistantWidth = (string)$importDraft['freight_width_cm']; }
    if (isset($importDraft['freight_height_cm'])) { $assistantHeight = (string)$importDraft['freight_height_cm']; }
    if (isset($importDraft['freight_stackable'])) { $assistantStackable = (string)$importDraft['freight_stackable']; }
    $assistantFreightType = $assistantFreightBlockType ?? \App\Services\OfferLogisticsContextService::normalizeFreightType(
        $importDraft['freight_type']
            ?? $assistantBlockData['freight_type']
            ?? \App\Services\OfferLogisticsContextService::freightTypeForChild((int)$offerId, (int)$blockInstanceId),
        'piece_goods'
    );
    if (!in_array($assistantFreightType, ['piece_goods', 'ltl', 'ftl'], true)) {
        $assistantFreightType = 'piece_goods';
    }
    $freightPalletCodes = array_values(array_filter(array_map(static fn($row) => trim((string)($row['code'] ?? '')), $freightPalletTypes), static fn($code) => $code !== ''));
    if (($assistantLoadUnit === '' || !in_array($assistantLoadUnit, $freightPalletCodes, true)) && $freightPalletCodes && !$freightImportErrors) {
        // Nutzerentscheidung 12.11.2026: Vorbelegung Europalette, wenn sie aktiv ist und zur Kategorie der Frachtart passt; sonst keine Vorbelegung.
        $assistantLoadUnit = '';
        $assistantLoadCategory = \App\Services\LoadEquipmentCatalogService::freightTypeCategories()[$assistantFreightType] ?? '';
        foreach ($freightPalletTypes as $palletType) {
            if (trim((string)($palletType['code'] ?? '')) !== 'EUR_120X80') { continue; }
            $palletCategories = \App\Services\LoadEquipmentCatalogService::categoryAttribute($palletType);
            if ($palletCategories === null || in_array($assistantLoadCategory, explode(' ', $palletCategories), true)) { $assistantLoadUnit = 'EUR_120X80'; }
            break;
        }
    }
    $hasExistingCustomerMatrix = !empty($lines);
    echo '<details id="freight-excel-import" class="uk-card uk-card-default w-card uk-margin-bottom"'.($hasExistingCustomerMatrix && !$freightImportErrors && ($_GET['freight_import_return'] ?? '') !== '1' ? '' : ' open').'>';
    echo '<summary class="uk-card-body"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><div class="w-page-kicker">1 · Frachtdaten mit Excel-Tabelle</div><h3 class="w-section-title uk-margin-remove">Frachtdaten einfügen</h3><p class="w-card-subtitle uk-margin-small-top">'.($hasExistingCustomerMatrix ? 'Eine Matrix ist vorhanden. Zum Ersetzen diesen Bereich öffnen.' : 'Diese Angaben und die eingefügte Excel-Tabelle erzeugen die kundenspezifische Matrix dieses Angebots.').'</p></div><span class="uk-label w-badge-active">'.($hasExistingCustomerMatrix ? 'Zugeklappt' : 'Einfacher Ablauf').'</span></div></summary>';
    echo '<form class="uk-card-body uk-padding-small-top" data-freight-ai-import data-freight-required-messages="'.e(json_encode(\App\Services\OfferFreightImportValidation::messages(), JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'" method="post" enctype="multipart/form-data" action="/system/offers/freight/?offer_id='.(int)$offerId.'&amp;block_instance_id='.(int)$blockInstanceId.'" onsubmit="if(event.submitter &amp;&amp; event.submitter.name===&quot;freight_ai_action&quot;)return true;return confirm(&quot;Die Excel-Tabelle wird als neue Angebotsmatrix importiert. Bestehende Frachtmatrixwerte dieses Bausteins werden ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="action" value="import_offer_excel_matrix">';
    echo '<div class="uk-alert-danger" data-freight-import-summary data-w-toast-ignore="1" role="alert"'.(!$freightImportErrors ? ' hidden' : '').'>Bitte die markierten Angaben ergänzen.'.($freightImportErrors && isset($_FILES['freight_ai_file']) && ($_FILES['freight_ai_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? ' Die Datei bitte erneut auswählen.' : '').'</div>';
    if (!$freightPalletTypes) {
        echo '<div class="uk-alert-warning uk-margin-top" uk-alert><p>Keine aktiven Lademittel in den Einstellungen gefunden. Bitte zuerst unter Einstellungen die Lademittel pflegen.</p></div>';
    }
    echo '<div class="uk-grid-small uk-margin-top" uk-grid>';
    echo '<div class="uk-width-1-1"><div class="wc-form-grid"><div class="wc-field"><label for="freight-import-type">Frachtart</label>';
    if ($assistantFreightBlockType !== null) {
        echo '<input type="hidden" name="freight_type"'.$importInvalidAttr('freight_type').' value="'.e($assistantFreightBlockType).'" data-freight-type-source="import"><div class="w-soft uk-padding-small"><strong>'.e(\App\Services\OfferLogisticsContextService::freightTypeLabel($assistantFreightBlockType)).'</strong><div class="w-small w-muted">Wird automatisch durch den Baustein bestimmt.</div></div>';
    } else {
        echo '<select class="uk-select" id="freight-import-type" name="freight_type"'.$importInvalidAttr('freight_type').' required data-freight-type-source="import">';
        foreach (\App\Services\OfferLogisticsContextService::freightTypeOptions(false) as $freightTypeCode => $freightTypeLabel) {
            if (!in_array($freightTypeCode, ['piece_goods', 'ltl', 'ftl'], true)) { continue; }
            echo '<option value="'.e($freightTypeCode).'"'.selected($assistantFreightType, $freightTypeCode).'>'.e($freightTypeLabel).'</option>';
        }
        echo '</select>';
    }
    echo '<div class="w-small w-muted">'.$importFieldError('freight_type').'Gilt für diese Logistik-Gruppe und steuert die Auswahl bei Laufzeiten und Zusatzleistungen.</div></div>';
    echo '<div class="wc-field"><label for="freight-import-price-basis">Preisbasis der Importdaten</label><select class="uk-select" id="freight-import-price-basis" name="matrix_import_price_basis"'.$importInvalidAttr('matrix_import_price_basis').' required><option value="">Bitte auswählen</option><option value="FP"'.selected($draftImportPriceBasis, 'FP').'>Palettenpreise</option><option value="VP"'.selected($draftImportPriceBasis, 'VP').'>Sendungspreise</option><option value="PP"'.selected($draftImportPriceBasis, 'PP').'>Paketpreise</option><option value="GW"'.selected($draftImportPriceBasis, 'GW').'>Gewichtsabhängige Frachtmatrix</option></select><div class="w-small w-muted">'.$importFieldError('matrix_import_price_basis').'Gewichtsabhängige Frachtmatrix: Gesamtpreis je Sendung und Gewichtsstaffel, unverändert. Palettenpreise und Paketpreise bleiben unverändert. Paketpreise gelten je Paket und Gewichtsstaffel. Sendungspreise bleiben unverändert je Sendung erhalten. Eine Umrechnung erfolgt nur über eine ausdrücklich gewählte Preisumrechnung.</div></div></div></div>';
    $freightCountryOptions = $countryOptions;
    $senderCountryCode = strtoupper(substr($freightImportErrors ? $senderCountry : ($senderCountry ?: 'AT'), 0, 2));
    $senderCountryDisplay = (string)($freightCountryOptions[$senderCountryCode] ?? $senderCountryCode);
    echo '<div class="uk-width-1-2@m w-country-live-wrap"><label>Absenderland</label><input class="uk-input w-country-live-input" id="freight_sender_country_search"'.$importInvalidAttr('freight_sender_country').' type="search" value="'.e($senderCountryDisplay).'" placeholder="Land suchen ..." autocomplete="off" data-country-for="freight_sender_country"><input type="hidden" id="freight_sender_country" name="freight_sender_country" value="'.e($senderCountryCode).'" required><div class="w-country-live-results" data-country-results="freight_sender_country"></div>'.$importFieldError('freight_sender_country').'<div class="w-small w-muted">aus Länderstamm</div></div>';
    // Nutzerentscheidung 12.11.2026: Absender-PLZ/-Ort ausgeblendet; gespeicherte Werte bleiben verdeckt erhalten (Zonenmodell-Abgleich über den Inhalt).
    echo '<input type="hidden" name="freight_sender_zip" value="'.e($senderZip).'"><input type="hidden" name="freight_sender_city" value="'.e($senderCity).'">';
    echo '<div class="uk-width-1-2@m"><label>Lademittel</label><select class="uk-select" name="freight_load_unit_code"'.$importInvalidAttr('freight_load_unit_code').' required data-load-unit-category-for="import" data-load-unit-category-map="'.e(json_encode(\App\Services\LoadEquipmentCatalogService::freightTypeCategories())).'"><option value="">Lademittel wählen</option>';
    // Nutzerauftrag 11.11.2026: Lademittel alphabetisch (nur Anzeigereihenfolge; Vorbelegung oben unverändert).
    foreach (\App\Services\LoadUnitOptionOrder::sortRows($freightPalletTypes, [\App\Services\FreightMatrixCatalogService::class, 'palletTypeSelectLabel']) as $palletType) {
        $code = trim((string)($palletType['code'] ?? ''));
        if ($code === '') { continue; }
        $label = \App\Services\FreightMatrixCatalogService::palletTypeSelectLabel($palletType);
        $loadCategories = \App\Services\LoadEquipmentCatalogService::categoryAttribute($palletType);
        echo '<option value="'.e($code).'"'.selected($assistantLoadUnit, $code).($loadCategories !== null ? ' data-load-categories="'.e($loadCategories).'"' : '').'>'.e($label).'</option>';
    }
    echo '</select>'.$importFieldError('freight_load_unit_code').'<div class="w-small w-muted">aus Einstellungen</div></div>';
    echo '<div class="uk-width-1-5@m"><label>Gewicht von kg</label><input class="uk-input" type="number" step="0.01" name="freight_weight_from" value="'.e($assistantWeightFrom).'" placeholder="0"></div>';
    echo '<div class="uk-width-1-5@m"><label>Gewicht bis kg</label><input class="uk-input" type="number" step="0.01" name="freight_weight_to" value="'.e($assistantWeightTo).'" placeholder="1000"></div>';
    echo '<div class="uk-width-1-5@m"><label>Länge cm</label><input class="uk-input" type="number" step="0.01" name="freight_length_cm" value="'.e($assistantLength).'" placeholder="120"></div>';
    echo '<div class="uk-width-1-5@m"><label>Breite cm</label><input class="uk-input" type="number" step="0.01" name="freight_width_cm" value="'.e($assistantWidth).'" placeholder="80"></div>';
    echo '<div class="uk-width-1-5@m"><label>Höhe cm</label><input class="uk-input" type="number" step="0.01" name="freight_height_cm" value="'.e($assistantHeight).'" placeholder="180"></div>';
    $thirdClass = $freightLayoutImportEnabled ? ' wc-form-grid__third' : '';
    echo '<div class="uk-width-1-1"><div class="wc-form-grid"><div class="wc-field'.$thirdClass.'"><label for="freight-import-stackable">Stapelbar</label><select class="uk-select" id="freight-import-stackable" name="freight_stackable"><option value="">Keine Angabe</option><option value="ja"'.selected($assistantStackable,'ja').'>Ja</option><option value="nein"'.selected($assistantStackable,'nein').'>Nein</option></select></div>';
    echo '<div class="wc-field'.$thirdClass.'"><label for="freight_destination_country">Bestimmungsland</label>'.\App\Views\CountrySelectRenderer::select($freightCountryOptions, 'freight_destination_country', $importDestinationCountry, true, true, 'Bitte auswählen', 'id="freight_destination_country"'.$importInvalidAttr('freight_destination_country')).$importFieldError('freight_destination_country').'</div>';
    if ($freightLayoutImportEnabled) {
        echo '<div class="wc-field wc-form-grid__third"><label for="freight-import-zone-kind">Zonenangaben</label><select class="uk-select" id="freight-import-zone-kind" name="matrix_import_zone_kind"'.$importInvalidAttr('matrix_import_zone_kind').'><option value="">Bitte auswählen</option>';
        foreach (['postal'=>'PLZ', 'text'=>'Freitext (Regionen, Orte)', 'none'=>'Keine Zonenangaben'] as $zoneKindValue => $zoneKindLabel) {
            echo '<option value="'.e($zoneKindValue).'"'.selected($draftImportZoneKind, $zoneKindValue).'>'.e($zoneKindLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted">'.$importFieldError('matrix_import_zone_kind').'Was unter den Zonenköpfen steht. Bei PLZ werden unklare Angaben als Fehler gemeldet.</div></div>';
    }
    echo '</div></div>';
    echo '</div>';
    echo '<hr><div><h3 class="w-section-title uk-margin-remove">Excel-Tabelle einfügen</h3><p class="w-card-subtitle uk-margin-small-top">Format: A1 Land, danach optional „Gewicht von kg“ und „Gewicht bis kg“, anschließend die Zonen und optional „Info“. Für Paketpreislisten darf jede Preiszeile 1 Lademittel enthalten; die Gewichtsgrenzen unterscheiden die Staffeln.</p></div>';
    echo '<textarea class="uk-textarea uk-margin-small-top" name="excel_matrix_data"'.$importInvalidAttr('excel_matrix_data').' aria-label="Tabellentext für Frachtmatriximport" aria-describedby="freight-ai-message" rows="10" wrap="off" spellcheck="false" autocorrect="off" autocapitalize="off" autocomplete="off" data-editorjs="off" data-plain-textarea="1" placeholder="AT	Zone 1	Zone 2	Zone 3	Zone 4	Zone 5&#10;PLZ	10	20	30	40	50&#10;1 Lademittel	€ 72,00	€ 72,00	€ 80,00	€ 80,00	€ 99,00&#10;2 Lademittel	€ 108,00	€ 108,00	€ 120,00	€ 120,00	€ 148,50" required>'.e($draftExcelMatrix).'</textarea>'.$importFieldError('excel_matrix_data');
    echo '<div class="uk-margin-small-top"><label for="freight-ai-file">Excel-Datei, CSV-Datei oder Screenshot (optional)</label><input id="freight-ai-file" aria-describedby="freight-ai-message" class="uk-input" type="file" name="freight_ai_file" accept=".xlsx,.csv,.tsv,.txt,.png,.jpg,.jpeg,.webp"><div class="w-small w-muted">Excel-Datei (.xlsx) bis 5 MB wird in das Tabellenfeld eingelesen und gilt für beide Importwege. Text/CSV bis 1 MB oder Screenshot als PNG, JPG oder WebP bis 8 MB für die KI-Erkennung. Bitte die gesamte Matrix mit allen Kopfzeilen gut lesbar erfassen. Bei KI-Erkennung wird die Tabelle oder das Bild einschließlich sichtbarer Kopftexte an OpenAI übergeben; keine zusätzlichen Kundendaten.</div></div>';
    // Frachtmatrix-Import mit Excel-Datei (Nutzerfreigabe 10.11.2026, Vorschlag A): Blattauswahl nur bei mehreren Tabellenblättern.
    echo '<div class="uk-margin-small-top" data-freight-xlsx-sheet hidden><label for="freight-xlsx-sheet">Tabellenblatt</label><select id="freight-xlsx-sheet" class="uk-select" aria-describedby="freight-ai-message" data-freight-xlsx-sheet-select></select></div>';
    echo '<div class="wc-actions uk-margin-small-top"><button type="button" class="uk-button uk-button-default" data-freight-ai-paste hidden><span uk-icon="copy" aria-hidden="true"></span> Screenshot einfügen</button></div>';
    echo '<div data-freight-ai-selected class="uk-margin-small-top" hidden><div class="wc-actions"><span class="w-small uk-text-break" data-freight-ai-filename></span><button type="button" class="uk-button uk-button-default" data-freight-ai-remove><span uk-icon="close" aria-hidden="true"></span> Datei entfernen</button></div><img class="uk-responsive-width uk-height-max-medium uk-margin-small-top" data-freight-ai-preview alt="Ausgewählter Screenshot der Frachtmatrix" hidden></div>';
    echo '<div class="w-small uk-margin-small-top" id="freight-ai-message" data-freight-ai-message role="status" aria-live="polite" hidden></div>';
    echo '<div class="uk-alert-primary uk-margin-small-top" data-freight-ai-progress role="status" aria-live="polite" data-w-toast-ignore="1" hidden><strong>KI-Erkennung läuft …</strong><div>Die Matrix wird geprüft. Das kann bis zu 3 Minuten dauern.</div></div>';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-top"><div class="w-small w-muted">Passende Zonenmodelle werden wiederverwendet, fehlende automatisch angelegt.</div><div class="wc-actions"><button class="uk-button uk-button-default" name="freight_ai_action" value="recognize" formnovalidate><span uk-icon="search" aria-hidden="true"></span> <span data-freight-ai-spinner uk-spinner="ratio: .6" aria-hidden="true" hidden></span><span data-freight-ai-label>Mit KI erkennen</span></button><button class="uk-button w-primary" data-freight-ai-direct><span uk-icon="upload"></span> Matrix importieren</button></div></div>';
    echo '</form></details>';
    echo '<script src="/assets/admin/offer-freight-import-validation.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-import-validation.js').'" defer></script>';
    $freightXlsxAsset = dirname(__DIR__, 3).'/public/assets/admin/freight-matrix-xlsx.js';
    $freightXlsxAssetVersion = is_file($freightXlsxAsset) ? substr(hash_file('sha256', $freightXlsxAsset), 0, 16) : 'unavailable';
    echo '<script src="/assets/admin/freight-matrix-xlsx.js?v='.e($freightXlsxAssetVersion).'" defer></script>';
    $freightAiAsset = dirname(__DIR__, 3).'/public/assets/admin/freight-matrix-ai-import.js';
    $freightAiAssetVersion = is_file($freightAiAsset) ? substr(hash_file('sha256', $freightAiAsset), 0, 16) : 'unavailable';
    echo '<script src="/assets/admin/freight-matrix-ai-import.js?v='.e($freightAiAssetVersion).'" defer></script>';
    echo '<script>(function(){var countries='.json_encode($freightCountryOptions, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';function norm(v){return String(v||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim();}function label(code){code=String(code||"").toUpperCase();return countries[code]||code;}function init(input){var hidden=document.getElementById(input.getAttribute("data-country-for")||"");var results=document.querySelector("[data-country-results=\""+(hidden?hidden.id:"")+"\"]");if(!hidden||!results)return;var entries=Object.keys(countries).map(function(code){return{code:code,label:countries[code]};});function close(){results.innerHTML="";results.classList.remove("is-open");}function choose(code){hidden.value=String(code||"").toUpperCase();input.value=label(hidden.value);close();hidden.dispatchEvent(new Event("change",{bubbles:true}));}function exact(value){var q=norm(value);for(var i=0;i<entries.length;i++){if(norm(entries[i].code)===q||norm(entries[i].label)===q){return entries[i].code;}}return "";}function render(){var q=norm(input.value);results.innerHTML="";results.classList.add("is-open");var shown=0;entries.forEach(function(item){var hay=norm(item.code+" "+item.label);if(q&&hay.indexOf(q)===-1)return;if(shown>=14)return;var btn=document.createElement("button");btn.type="button";btn.className="w-country-live-result";btn.textContent=item.label;btn.addEventListener("click",function(){choose(item.code);});results.appendChild(btn);shown++;});if(!shown){var empty=document.createElement("div");empty.className="w-country-live-empty";empty.textContent="Kein Land gefunden";results.appendChild(empty);}}input.addEventListener("focus",render);input.addEventListener("input",function(){hidden.value="";var code=exact(input.value);if(code){hidden.value=code;}render();});input.addEventListener("blur",function(){window.setTimeout(function(){if(!hidden.value){var code=exact(input.value);if(code){choose(code);}else if(input.value.trim()===""){choose("");}}else{input.value=label(hidden.value);}close();},160);});}document.querySelectorAll("#freight-excel-import .w-country-live-input").forEach(init);})();</script>';

    $quickMatrixLabel = $selectedSet ? \App\Services\FreightMatrixCatalogService::classificationLabel($selectedSet) : 'Keine Zielmatrix ausgewählt';
    if (false && $selectedSetId > 0) {
        echo '<section id="freight-quick-import" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">';
        echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><div class="w-page-kicker">Direkterfassung</div><h3 class="w-section-title uk-margin-remove">Excel-Frachtmatrix einfügen</h3><p class="w-card-subtitle uk-margin-small-top">Für den Alltag: Excelbereich kopieren, hier einfügen und die kundenspezifische Matrix dieses Bausteins ersetzen. Die Stammdatenmatrix bleibt unverändert.</p></div><span class="uk-label w-badge-active">Schnellweg</span></div>';
        echo '<div class="uk-grid-small uk-margin-top" uk-grid><div class="uk-width-1-1 uk-width-2-3@m"><form method="post" action="/system/offers/freight/?offer_id='.(int)$offerId.'&amp;block_instance_id='.(int)$blockInstanceId.'&amp;tariff_set_id='.(int)$selectedSetId.'" onsubmit="return confirm(&quot;Die vorhandenen kundenspezifischen Preise dieses Bausteins werden durch die Excel-Daten ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="import_offer_excel_matrix">';
        echo '<label><strong>Excel-Daten</strong></label><textarea class="uk-textarea uk-margin-small-top" name="excel_matrix_data" rows="10" wrap="off" spellcheck="false" autocorrect="off" autocapitalize="off" autocomplete="off" data-editorjs="off" data-plain-textarea="1" placeholder="AT	Zone 1	Zone 2	Zone 3	Zone 4&#10;PLZ	10	20	30	40&#10;PLZ	11	21	31	41&#10;1 EUP	72,00 €	72,00 €	80,00 €	80,00 €&#10;2 EUP	108,00 €	108,00 €	120,00 €	120,00 €" required></textarea>';
        echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-top"><div class="w-small w-muted">Variable Zonen, mehrere PLZ-Zeilen und beliebig viele Preiszeilen werden unterstützt. Die Preise werden nur in diesem Angebot gespeichert.</div><button class="uk-button w-primary"><span uk-icon="upload"></span> In Angebotsmatrix übernehmen</button></div></form></div>';
        echo '<div class="uk-width-1-1 uk-width-1-3@m"><div class="w-soft uk-padding-small"><div class="w-kpi-label">Zielmatrix</div><strong>'.e($quickMatrixLabel).'</strong><div class="w-small w-muted uk-margin-small-top">Falls das Excel zu einem anderen Absendeort/Zonenmodell gehört, zuerst unten die Zielmatrix wechseln oder zentral ein neues Zonenmodell anlegen.</div><div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="#freight-matrix-selection"><span uk-icon="settings"></span> Zielmatrix ändern</a></div></div></div></div>';
        echo '</section>';
    }

    $assistantBlockData = $freightBlockData;
    $assistantOrigin = (string)($assistantBlockData['freight_matrix_assistant_origin_label'] ?? 'AT');
    $assistantDestinationCountry = (string)($assistantBlockData['freight_matrix_assistant_destination_country'] ?? ($selectedCountry ?: ($recipientCountry ?: 'AT')));
    $assistantDestinationLabel = (string)($assistantBlockData['freight_matrix_assistant_destination_label'] ?? ($assistantDestinationCountry ?: 'AT'));
    $assistantLoadUnit = (string)($assistantBlockData['freight_matrix_assistant_load_unit_code'] ?? $selectedPallet);
    $assistantWeightFrom = (string)($assistantBlockData['freight_matrix_assistant_weight_from'] ?? '0');
    $assistantWeightTo = (string)($assistantBlockData['freight_matrix_assistant_weight_to'] ?? '');
    $assistantHeight = (string)($assistantBlockData['freight_matrix_assistant_height_cm'] ?? '');
    $assistantStackable = (string)($assistantBlockData['freight_matrix_assistant_stackable'] ?? '');
    echo '<details id="freight-assistant" class="w-form-panel uk-margin-bottom" hidden><summary><strong>Matrix über Frachtdaten suchen</strong> <span class="w-small w-muted">optional, wenn keine Zielmatrix ausgewählt ist</span></summary><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-top"><div><div class="w-page-kicker">Optional</div><h3 class="w-section-title uk-margin-remove">Frachtdaten erfassen</h3><p class="w-card-subtitle uk-margin-small-top">Aus diesen Parametern sucht das System eine passende Stammmatrix.</p></div><span class="uk-label w-badge-active">Assistent</span></div>';
    echo '<form method="post" class="uk-grid-small uk-flex-bottom uk-margin-top" uk-grid>'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="action" value="freight_assistant_apply">';
    echo '<div class="uk-width-1-4@m"><label>Absendebereich</label><input class="uk-input" name="freight_origin_label" value="'.e($assistantOrigin).'" placeholder="z. B. AT, Graz, 80–89"></div>';
    echo '<div class="uk-width-1-4@m"><label>Empfängerland</label>'.\App\Views\CountrySelectRenderer::select($countryOptions, 'freight_destination_country', $assistantDestinationCountry ?: 'AT', true).'</div>';
    echo '<div class="uk-width-1-4@m"><label>Empfängerbereich</label><input class="uk-input" name="freight_destination_label" value="'.e($assistantDestinationLabel).'" placeholder="z. B. AT, Zone 1, Hamburg"></div>';
    echo '<div class="uk-width-1-4@m"><label>Lademittel</label><select class="uk-select" name="freight_load_unit_code"><option value="">Alle Lademittel</option>';
    foreach (\App\Services\LoadUnitOptionOrder::sortMap($palletOptions) as $code=>$label) { if ($code === '') { continue; } echo '<option value="'.e($code).'"'.selected($assistantLoadUnit,$code).'>'.e($label).'</option>'; }
    echo '</select></div>';
    echo '<div class="uk-width-1-6@m"><label>Gewicht von kg</label><input class="uk-input" type="number" step="0.01" name="freight_weight_from" value="'.e($assistantWeightFrom).'" placeholder="0"></div>';
    echo '<div class="uk-width-1-6@m"><label>Gewicht bis kg</label><input class="uk-input" type="number" step="0.01" name="freight_weight_to" value="'.e($assistantWeightTo).'" placeholder="1000"></div>';
    echo '<div class="uk-width-1-6@m"><label>Länge cm</label><input class="uk-input" type="number" step="0.01" name="freight_length_cm" value="'.e($assistantLength).'" placeholder="120"></div>';
    echo '<div class="uk-width-1-6@m"><label>Breite cm</label><input class="uk-input" type="number" step="0.01" name="freight_width_cm" value="'.e($assistantWidth).'" placeholder="80"></div>';
    echo '<div class="uk-width-1-6@m"><label>Höhe cm</label><input class="uk-input" type="number" step="0.01" name="freight_height_cm" value="'.e($assistantHeight).'" placeholder="180"></div>';
    echo '<div class="uk-width-1-6@m"><label>Stapelbar</label><select class="uk-select" name="freight_stackable"><option value="">egal</option><option value="ja"'.selected($assistantStackable,'ja').'>Ja</option><option value="nein"'.selected($assistantStackable,'nein').'>Nein</option></select></div>';
    echo '<div class="uk-width-expand@m"><label>Automatischer Name</label><div class="w-soft uk-padding-small">'.e(\App\Services\FreightMatrixFormatService::generatedZoneModelName($assistantOrigin ?: 'AT', $assistantDestinationLabel ?: $assistantDestinationCountry, count($zoneModelOptions) > 1 ? 0 : 0)).'</div></div>';
    echo '<div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Passende Matrix suchen</button></div>';
    echo '</form></details>';

    $matrixSelectionOpen = ($selectedSetId <= 0 || isset($_GET['matrix_not_found'])) ? ' open' : '';
    echo '<details id="freight-matrix-selection" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom" hidden'.$matrixSelectionOpen.'><summary><strong>Zielmatrix ändern</strong> <span class="w-small w-muted">Aktuell: '.e($selectedMatrixName).'</span></summary><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-top"><div><div class="w-page-kicker">Zielmatrix</div><h3 class="w-section-title uk-margin-remove">Zonenmodell und Matrix auswählen</h3><p class="w-card-subtitle uk-margin-small-top">Die Auswahl bestimmt, gegen welches zentrale Zonenmodell und welche Preiszeilen der Excel-Import geprüft wird.</p></div><span class="uk-label w-badge-active">Stammdatenmatrix</span></div>';
    echo '<form method="get" class="uk-margin-top"><input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
    echo '<div class="uk-width-1-5@m"><label>Land</label><select class="uk-select" name="country_code" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} const z=this.form.querySelector(&quot;[name=zone_model_id]&quot;); if(z){z.value=&quot;&quot;;} this.form.submit();">';
    foreach($countryOptions as $code=>$label) echo '<option value="'.e($code).'"'.selected($selectedCountry,$code).'>'.e($label).'</option>';
    echo '</select></div>';
    echo '<div class="uk-width-1-5@m"><label>Zonenmodell</label><select class="uk-select" name="zone_model_id" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} this.form.submit();">';
    foreach($zoneModelOptions as $id=>$label) echo '<option value="'.(int)$id.'"'.selected($selectedZoneModel,$id).'>'.e($label).'</option>';
    echo '</select></div>';
    echo '<div class="uk-width-1-5@m"><label>Lademittel</label><select class="uk-select" name="pallet_type_code" onchange="const t=this.form.querySelector(&quot;[name=tariff_set_id]&quot;); if(t){t.value=&quot;0&quot;;} this.form.submit();">';
    foreach(\App\Services\LoadUnitOptionOrder::sortMap($palletOptions) as $code=>$label) echo '<option value="'.e($code).'"'.selected($selectedPallet,$code).'>'.e($label).'</option>';
    echo '</select></div>';
    echo '<div class="uk-width-1-3@m"><label>Gewicht / Matrix</label><select class="uk-select" name="tariff_set_id">';
    foreach($weightOptions as $id=>$label) echo '<option value="'.(int)$id.'"'.selected($selectedSetId,$id).'>'.e($label).'</option>';
    echo '</select></div><div class="uk-width-1-1 uk-width-auto@m"><button class="uk-button uk-button-default"><span uk-icon="refresh"></span> Auswahl laden</button></div></div></form>';
    echo '<div class="uk-margin-small-top w-small w-muted"><strong>Ausgewählte Matrix:</strong> '.e($selectedMatrixName).'</div>';
    echo '</details>';

    $hasCustomerMatrix = !empty($lines);
    $showMatrixPreview = !$hasCustomerMatrix || isset($_GET['show_preview']) || isset($_GET['matrix_preview']);
    if ($selectedSetId > 0 && $zones && $rows && $showMatrixPreview) {
        echo '<details class="uk-card uk-card-default w-card w-table-card uk-margin-bottom w-matrix-preview-card" hidden><summary class="uk-card-body"><strong>Stammmatrix anzeigen</strong> <span class="w-small w-muted">Vorschau der zentralen Preise</span></summary><div class="uk-card-body uk-padding-small-top"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><div class="w-page-kicker">Optional</div><h3 class="w-section-title uk-margin-remove">Matrixvorschau</h3><p class="w-card-subtitle uk-margin-small-top">Diese Vorschau zeigt die allgemeine Stammmatrix. Hier wird nichts verändert.</p></div><a class="uk-button uk-button-default" href="/system/settings/tariff-matrix?tariff_set_id='.(int)$selectedSetId.'"><span uk-icon="pencil"></span> Stammmatrix öffnen</a></div></div>';
        echo '<div class="w-matrix-preview-scroll"><table class="uk-table uk-table-divider uk-table-small uk-table-middle w-matrix-preview-table"><thead><tr><th class="w-matrix-preview-row-head">Gewicht/Zeile</th>';
        foreach ($zones as $z) { echo '<th class="uk-text-right"><strong title="'.e($z['zone_name']).'">'.e($matrixZoneScreenLabel((string)$z['zone_name'])).'</strong></th>'; }
        echo '</tr><tr class="w-matrix-plz-row"><th>PLZ</th>';
        foreach ($zones as $z) { echo '<th class="uk-text-right"><span class="w-small w-muted">'.e($zonePlzMap[(int)$z['id']] ?? '').'</span></th>'; }
        echo '</tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr><td class="w-matrix-preview-row-label"><strong>'.e($r['row_label']).'</strong></td>';
            foreach ($zones as $z) {
                $key = (int)$r['id'].'_'.(int)$z['id'];
                $val = array_key_exists($key, $prices) ? \App\Views\TextDisplay::euro((float)$prices[$key]) : '—';
                echo '<td class="uk-text-right w-matrix-preview-price">'.$val.'</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div></details>';
    } elseif ($selectedSetId > 0 && $zones && $rows && $hasCustomerMatrix) {
        $previewUrl = '/system/offers/freight?offer_id='.(int)$offerId.($blockInstanceId ? '&block_instance_id='.(int)$blockInstanceId : '').'&tariff_set_id='.(int)$selectedSetId.'&show_preview=1';
        echo '<div class="uk-margin-bottom" hidden><a class="uk-button uk-button-default uk-button-small" href="'.e($previewUrl).'"><span uk-icon="table"></span> Stammmatrix-Vorschau anzeigen</a></div>';
    }

    if ($selectedSetId > 0) {
        echo '<details class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom" hidden><summary><strong>Ohne Excel starten</strong> <span class="w-small w-muted">Stammmatrix als Angebotsmatrix übernehmen</span></summary><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-top"><div><div class="w-page-kicker">Alternative</div><h3 class="w-section-title uk-margin-remove">Stammmatrix ohne Excel übernehmen</h3><p class="w-card-subtitle uk-margin-small-top">Wenn keine Excel-Datei vorliegt, kann die ausgewählte Stammmatrix als kundenspezifische Angebotsmatrix übernommen werden.</p></div>';
        echo '<form method="post" onsubmit="return confirm(&quot;Die ausgewählte Stammmatrix wird in die kundenspezifische Bearbeitungsmaske übernommen. Bestehende Frachtpositionen dieses Bausteins werden ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="insert_matrix"><button class="uk-button w-primary"><span uk-icon="copy"></span> Daten übernehmen</button></form>';
        echo '</div></details>';
    }

    if ($lines && $zones && $customerRows) {
        echo '<section id="customer-matrix" class="uk-card uk-card-default w-card w-table-card uk-margin-bottom">';
        $matrixImportPriceLabel = \App\Services\FreightMatrixImportPriceBasis::label($selectedSet['import_price_basis'] ?? null);
        echo '<div class="uk-card-body"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><div class="w-page-kicker">2 · Werte bearbeiten</div><h3 class="w-section-title uk-margin-remove">Kundenspezifische Matrix bearbeiten</h3>'.($matrixImportPriceLabel !== '' ? '<p class="w-card-subtitle uk-margin-small-top">Importpreisbasis: <strong>'.e($matrixImportPriceLabel).'</strong></p>' : '').'</div></div></div>';
        $basisCountry = (string)($selectedSet['country_code'] ?? 'AT');
        $basisZoneModelId = (int)($selectedSet['zone_model_id'] ?? 0);
        $basisZoneModelName = '';
        $basisPalletCode = (string)($selectedSet['pallet_type_code'] ?? $selectedSet['loading_equipment_code'] ?? '');
        $basisPalletName = (string)($selectedSet['pallet_type_name'] ?? $selectedSet['loading_equipment_name'] ?? '');
        $basisWeightFrom = (string)($selectedSet['max_weight_from_kg'] ?? 0);
        $basisWeightTo = (string)($selectedSet['max_weight_to_kg'] ?? $selectedSet['max_weight_kg'] ?? '');
        $basisPalletLength = (string)($selectedSet['pallet_length_cm'] ?? '');
        $basisPalletWidth = (string)($selectedSet['pallet_width_cm'] ?? '');
        $basisScope = (string)($selectedSet['country_scope'] ?? '');
        $basisDescription = (string)($selectedSet['description'] ?? '');
        $basisPalletHeight = (string)($selectedSet['pallet_height_cm'] ?? '');
        $basisStackable = trim((string)($selectedSet['stackable'] ?? $selectedSet['is_stackable'] ?? ''));
        if (in_array(strtolower($basisStackable), ['1', 'true', 'yes', 'ja'], true)) { $basisStackable = 'ja'; }
        elseif (in_array(strtolower($basisStackable), ['0', 'false', 'no', 'nein'], true)) { $basisStackable = 'nein'; }
        elseif (!in_array($basisStackable, ['', 'ja', 'nein'], true)) { $basisStackable = ''; }
        $basisValidFrom = (string)($selectedSet['valid_from'] ?? '');
        $basisValidTo = (string)($selectedSet['valid_to'] ?? '');
        $basisBlockData = $freightBlockData;
        if ($basisBlockData) {
            if (array_key_exists('freight_matrix_basis_country_code', $basisBlockData)) { $basisCountry = (string)$basisBlockData['freight_matrix_basis_country_code']; }
            if (array_key_exists('freight_matrix_basis_zone_model_id', $basisBlockData)) { $basisZoneModelId = (int)$basisBlockData['freight_matrix_basis_zone_model_id']; }
            if (array_key_exists('freight_matrix_basis_zone_model_name', $basisBlockData)) { $basisZoneModelName = (string)$basisBlockData['freight_matrix_basis_zone_model_name']; }
            if (array_key_exists('freight_matrix_basis_pallet_type_code', $basisBlockData)) { $basisPalletCode = (string)$basisBlockData['freight_matrix_basis_pallet_type_code']; }
            if (array_key_exists('freight_matrix_basis_pallet_type_name', $basisBlockData)) { $basisPalletName = (string)$basisBlockData['freight_matrix_basis_pallet_type_name']; }
            if (array_key_exists('freight_matrix_basis_pallet_length_cm', $basisBlockData)) { $basisPalletLength = (string)$basisBlockData['freight_matrix_basis_pallet_length_cm']; }
            if (array_key_exists('freight_matrix_basis_pallet_width_cm', $basisBlockData)) { $basisPalletWidth = (string)$basisBlockData['freight_matrix_basis_pallet_width_cm']; }
            if (array_key_exists('freight_matrix_basis_pallet_height_cm', $basisBlockData)) { $basisPalletHeight = (string)$basisBlockData['freight_matrix_basis_pallet_height_cm']; }
            if (array_key_exists('freight_matrix_basis_stackable', $basisBlockData)) {
                $basisStackable = strtolower(trim((string)$basisBlockData['freight_matrix_basis_stackable']));
                if (in_array($basisStackable, ['1', 'true', 'yes', 'ja'], true)) { $basisStackable = 'ja'; }
                elseif (in_array($basisStackable, ['0', 'false', 'no', 'nein'], true)) { $basisStackable = 'nein'; }
                elseif (!in_array($basisStackable, ['', 'ja', 'nein'], true)) { $basisStackable = ''; }
            }
            if (array_key_exists('freight_matrix_basis_weight_from', $basisBlockData)) { $basisWeightFrom = (string)$basisBlockData['freight_matrix_basis_weight_from']; }
            if (array_key_exists('freight_matrix_basis_weight_to', $basisBlockData)) { $basisWeightTo = (string)$basisBlockData['freight_matrix_basis_weight_to']; }
            if (array_key_exists('freight_matrix_basis_country_scope', $basisBlockData)) { $basisScope = (string)$basisBlockData['freight_matrix_basis_country_scope']; }
            if (array_key_exists('freight_matrix_basis_description', $basisBlockData)) { $basisDescription = (string)$basisBlockData['freight_matrix_basis_description']; }
            if (array_key_exists('freight_matrix_basis_valid_from', $basisBlockData)) { $basisValidFrom = (string)$basisBlockData['freight_matrix_basis_valid_from']; }
            if (array_key_exists('freight_matrix_basis_valid_to', $basisBlockData)) { $basisValidTo = (string)$basisBlockData['freight_matrix_basis_valid_to']; }
        }
        $basisZoneModels = $zoneModelsByCountry[strtoupper($basisCountry ?: 'AT')] ?? [];
        $basisFreightType = $assistantFreightBlockType ?? \App\Services\OfferLogisticsContextService::normalizeFreightType(
            $basisBlockData['freight_type'] ?? \App\Services\OfferLogisticsContextService::freightTypeForChild((int)$offerId, (int)$blockInstanceId),
            'piece_goods'
        );
        if (!in_array($basisFreightType, ['piece_goods', 'ltl', 'ftl'], true)) { $basisFreightType = 'piece_goods'; }
        echo '<div id="customer-matrix-basis" class="uk-card-body uk-padding-small-top"><details class="w-soft uk-padding-small w-matrix-basis-panel" open><summary><strong>Gewicht, Lademittel und Matrixdaten</strong></summary><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-bottom uk-margin-top"><div><strong>Grunddaten dieser Matrix</strong><div class="w-small w-muted">Diese Daten gelten nur für dieses Angebot.</div></div></div>';
        $basisPalletLabel = '';
        foreach ($basisPalletTypes as $basisPalletRow) {
            if ((string)$basisPalletRow['code'] !== $basisPalletCode) continue;
            $basisPalletLabel = \App\Services\OfferFreightBasisScope::loadUnitLabel($basisPalletRow);
            if (!array_key_exists('freight_matrix_basis_pallet_length_cm', $basisBlockData) && $basisPalletLength === '') $basisPalletLength = (string)($basisPalletRow['length_cm'] ?? '');
            if (!array_key_exists('freight_matrix_basis_pallet_width_cm', $basisBlockData) && $basisPalletWidth === '') $basisPalletWidth = (string)($basisPalletRow['width_cm'] ?? '');
            break;
        }
        $basisScope = \App\Services\OfferFreightBasisScope::compose([
            'matrix_basis_pallet_length_cm'=>$basisPalletLength, 'matrix_basis_pallet_width_cm'=>$basisPalletWidth,
            'matrix_basis_pallet_height_cm'=>$basisPalletHeight, 'matrix_basis_weight_from'=>$basisWeightFrom,
            'matrix_basis_weight_to'=>$basisWeightTo,
        ], \App\Services\CountryDisplayService::name($basisCountry, $countryOptions), $basisPalletLabel);
        echo '<div class="wc-form-grid"><input type="hidden" name="matrix_basis_present" value="1" form="customerMatrixForm"><input type="hidden" name="matrix_basis_scope_mode" value="composed_v1" form="customerMatrixForm">';
        // Nutzerauftrag 12.11.2026: Absenderland auch beim Bearbeiten; Frachtart, Absender- und Bestimmungsland als Drittelzeile.
        echo '<div class="wc-field wc-form-grid__third"><label>Frachtart</label>';
        if ($assistantFreightBlockType !== null) {
            echo '<input type="hidden" name="freight_type" value="'.e($assistantFreightBlockType).'" form="customerMatrixForm" data-freight-type-source="basis"><div class="w-soft uk-padding-small"><strong>'.e(\App\Services\OfferLogisticsContextService::freightTypeLabel($assistantFreightBlockType)).'</strong><div class="w-small w-muted">Wird automatisch durch den Baustein bestimmt.</div></div>';
        } else {
            echo '<select class="uk-select" name="freight_type" form="customerMatrixForm" required data-freight-type-source="basis">';
            foreach (\App\Services\OfferLogisticsContextService::freightTypeOptions(false) as $freightTypeCode => $freightTypeLabel) {
                if (!in_array($freightTypeCode, ['piece_goods', 'ltl', 'ftl'], true)) { continue; }
                echo '<option value="'.e($freightTypeCode).'"'.selected($basisFreightType, $freightTypeCode).'>'.e($freightTypeLabel).'</option>';
            }
            echo '</select>';
        }
        echo '<div class="w-small w-muted">Steuert Laufzeiten und Zusatzleistungen dieser Logistik-Gruppe.</div></div>';
        $basisSenderCountry = strtoupper(trim((string)($basisBlockData['freight_matrix_sender_country'] ?? '')));
        echo '<div class="wc-field wc-form-grid__third"><label for="matrix_basis_sender_country">Absenderland</label>'.\App\Views\CountrySelectRenderer::select($countryOptions, 'matrix_basis_sender_country', $basisSenderCountry, false, true, 'Bitte auswählen', 'id="matrix_basis_sender_country" form="customerMatrixForm"').'</div>';
        echo '<div class="wc-field wc-form-grid__third"><label for="matrix_basis_country_code">Bestimmungsland</label>'.\App\Views\CountrySelectRenderer::select($countryOptions, 'matrix_basis_country_code', $basisCountry ?: 'AT', true, false, 'Alle Länder', 'id="matrix_basis_country_code" form="customerMatrixForm"').'</div>';
        echo '<input type="hidden" name="matrix_basis_zone_model_id" value="'.(int)$basisZoneModelId.'" form="customerMatrixForm">';
        require __DIR__.'/freight-loading-units.php';
        echo '<input type="hidden" class="js-packmittel-name" name="matrix_basis_pallet_type_name" value="'.e($basisPalletName).'" form="customerMatrixForm">';
        echo '<div class="wc-field"><label for="matrix_basis_stackable">Paletten stapelbar</label><select class="uk-select" name="matrix_basis_stackable" id="matrix_basis_stackable" form="customerMatrixForm"><option value="">Keine Angabe</option><option value="ja"'.selected($basisStackable,'ja').'>Ja</option><option value="nein"'.selected($basisStackable,'nein').'>Nein</option></select></div>';
        echo '<div class="wc-field wc-form-grid__quarter"><label for="matrix_basis_pallet_length_cm">Länge cm</label><input class="uk-input" type="number" step="0.01" name="matrix_basis_pallet_length_cm" id="matrix_basis_pallet_length_cm" value="'.e($basisPalletLength).'" placeholder="z. B. 120" form="customerMatrixForm"></div>';
        echo '<div class="wc-field wc-form-grid__quarter"><label for="matrix_basis_pallet_width_cm">Breite cm</label><input class="uk-input" type="number" step="0.01" name="matrix_basis_pallet_width_cm" id="matrix_basis_pallet_width_cm" value="'.e($basisPalletWidth).'" placeholder="z. B. 80" form="customerMatrixForm"></div>';
        echo '<div class="wc-field wc-form-grid__quarter"><label for="matrix_basis_pallet_height_cm">Palettenhöhe cm</label><input class="uk-input" type="number" step="0.01" name="matrix_basis_pallet_height_cm" id="matrix_basis_pallet_height_cm" value="'.e($basisPalletHeight).'" placeholder="z. B. 180" form="customerMatrixForm"></div>';
        $basisPalletHeightNote = \App\Services\FreightMatrixFormatService::palletHeightNoteFormValue($basisBlockData);
        echo '<div class="wc-field wc-form-grid__quarter"><label for="matrix_basis_pallet_height_note">Zusatz Palettenhöhe</label><input class="uk-input" type="text" name="matrix_basis_pallet_height_note" id="matrix_basis_pallet_height_note" value="'.e($basisPalletHeightNote).'" maxlength="'.\App\Services\FreightMatrixFormatService::PALLET_HEIGHT_NOTE_MAX_LENGTH.'" form="customerMatrixForm"></div>';
        echo '<div class="wc-field"><label for="matrix_basis_weight_from">Gewicht von kg</label><input class="uk-input" type="number" step="0.01" name="matrix_basis_weight_from" id="matrix_basis_weight_from" value="'.e($basisWeightFrom).'" form="customerMatrixForm"></div>';
        echo '<div class="wc-field"><label for="matrix_basis_weight_to">Gewicht bis kg</label><input class="uk-input" type="number" step="0.01" name="matrix_basis_weight_to" id="matrix_basis_weight_to" value="'.e($basisWeightTo).'" form="customerMatrixForm"></div>';
        echo '<div class="wc-field wc-form-grid__full"><label for="matrix_basis_country_scope_display">Geltungsbereich</label><output class="wc-field__value" id="matrix_basis_country_scope_display">'.e($basisScope).'</output><input type="hidden" name="matrix_basis_country_scope" value="'.e($basisScope).'" form="customerMatrixForm"></div>';
        // Nutzerentscheidung 12.11.2026: „Gültig ab/bis“ für alle Mandanten ausgeblendet; vorhandene Werte bleiben beim Speichern unverändert erhalten.
        echo '<input type="hidden" name="matrix_basis_valid_from" value="'.e($basisValidFrom).'" form="customerMatrixForm">';
        echo '<input type="hidden" name="matrix_basis_valid_to" value="'.e($basisValidTo).'" form="customerMatrixForm">';
        require __DIR__.'/freight-price-unit.php';
        echo '<div class="wc-field'.(is_array($freightPriceUnit ?? null) ? '' : ' wc-form-grid__full').'"><label for="matrix_basis_description">Beschreibung</label><input class="uk-input" name="matrix_basis_description" id="matrix_basis_description" value="'.e($basisDescription).'" form="customerMatrixForm"></div>';
        echo '</div></details></div>';
        echo '<div id="customer-matrix-import" class="uk-card-body uk-padding-small-top"><div class="w-soft uk-padding-small uk-flex uk-flex-between uk-flex-middle uk-flex-wrap"><div><strong>Excel erneut importieren</strong><div class="w-small w-muted">Der Excel-Import steht oben auf der Seite und ersetzt die Angebotsmatrix dieses Bausteins.</div></div><a class="uk-button uk-button-default uk-button-small" href="#freight-excel-import" onclick="var d=document.getElementById(\'freight-excel-import\');if(d){d.open=true;}"><span uk-icon="upload"></span> Zum Excel-Import</a></div></div>';

        if ($palletTollDraft) echo '<div class="uk-alert-danger" role="alert" data-w-toast-ignore="1">Bitte Fracht und Maut vollständig als gültige Beträge erfassen. Die Matrix wurde nicht gespeichert.</div>';
        echo '<form id="customerMatrixForm" method="post">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="save_offer_matrix">';
        echo '<div class="w-customer-matrix-scroll"><table class="uk-table uk-table-small uk-table-middle w-customer-matrix-table'.(($isCountryParcel || $isPalletToll) ? ' w-country-parcel-table' : '').'"><thead><tr><th class="w-matrix-col-row"><span>'.($isPalletToll ? 'Pal.' : 'Lademittel').'</span></th>';
        foreach ($zones as $z) { echo '<th class="w-matrix-col-zone"><strong title="'.e($z['zone_name']).'">'.e($matrixZoneScreenLabel((string)$z['zone_name'])).'</strong><span>'.e((string)($zonePlzMap[(int)$z['id']] ?? '')).'</span></th>'; }
        if ($isPalletToll) echo '<th scope="col" class="w-matrix-col-zone">Gesamt</th>';
        // Nutzerentscheidung 12.11.2026: „Hinweis“ column right of the last zone, added via button; always shown once a hint exists.
        $matrixHintColumn = !empty($offerRowHintsEditable) && !$isCountryParcel && !$isPalletToll;
        $matrixHintHidden = $matrixHintColumn && \App\Services\OfferFreightRowHint::hasAny($offerRowHints ?? []) ? '' : ' hidden';
        if ($matrixHintColumn) echo '<th scope="col" class="w-matrix-col-hint" data-matrix-hint-col'.$matrixHintHidden.'>Hinweis</th>';
        echo '</tr></thead><tbody>';
        foreach ($customerRows as $r) {
            $rowIdForEdit = (int)$r['id'];
            $componentPrices = [];
            echo '<tr'.($isPalletToll ? ' data-pallet-toll-row' : '').'><td class="w-matrix-row-cell"><div class="w-matrix-row-box">';
            if ($isCountryParcel) { echo '<strong>'.e($r['row_label']).'</strong>'; } else { require __DIR__.'/freight-row-label.php'; }
            echo '<div class="w-matrix-row-tools"><button class="wc-button wc-button--ghost wc-button--icon" name="move_row_up" value="'.$rowIdForEdit.'" formnovalidate title="Nach oben" aria-label="Nach oben"><span uk-icon="chevron-up" aria-hidden="true"></span></button><button class="wc-button wc-button--ghost wc-button--icon" name="move_row_down" value="'.$rowIdForEdit.'" formnovalidate title="Nach unten" aria-label="Nach unten"><span uk-icon="chevron-down" aria-hidden="true"></span></button><button class="wc-button wc-button--ghost wc-button--icon w-matrix-delete-button" name="delete_offer_matrix_row" value="'.$rowIdForEdit.'" formnovalidate title="Zeile löschen" aria-label="Zeile löschen" onclick="return confirm(&quot;Diese Zeile aus der kundenspezifischen Matrix löschen?&quot;);"><span uk-icon="trash"></span><span class="uk-hidden">Zeile löschen</span></button></div>';
            echo '</div></td>';
            foreach ($zones as $z) {
                $key = (int)$r['id'].'_'.(int)$z['id'];
                $offerLine = $offerLineByRowZone[$key] ?? null;
                if ($offerLine) {
                    $val = number_format((float)$offerLine['net_price'], 2, ',', '');
                    if ($isPalletToll) $componentPrices[] = (float)$offerLine['net_price'];
                    if ($isPalletToll && isset($palletTollDraft['offer_line_price'][(int)$offerLine['id']]) && is_string($palletTollDraft['offer_line_price'][(int)$offerLine['id']])) $val = $palletTollDraft['offer_line_price'][(int)$offerLine['id']];
                    if ($isCountryParcel && isset($_GET['parcel_matrix_error'])) {
                        $draft=$_SESSION['parcel_price_draft_'.$offerId.'_'.$blockInstanceId][(int)$offerLine['id']] ?? null;
                        if (is_string($draft)) $val=$draft;
                    }
                    echo '<td data-tariff="'.e($matrixZoneScreenLabel((string)$z['zone_name'])).'" title="'.e($z['zone_name']).'" class="w-matrix-price-cell">'.($isPalletToll ? '<div class="wc-field">' : '').'<input class="uk-input uk-form-small w-matrix-price-input" name="offer_line_price['.(int)$offerLine['id'].']" value="'.e($val).'" inputmode="decimal" aria-label="Preis '.e(\App\Services\OfferFreightLoadingUnits::rowLabel((string)$r['row_label'], $loadingUnits ?? [], (string)($selectedSet['tariff_basis'] ?? ''))).' '.e($z['zone_name']).'">'.($isPalletToll ? '</div>' : '').'</td>';
                } else {
                    echo '<td data-tariff="'.e($matrixZoneScreenLabel((string)$z['zone_name'])).'" title="'.e($z['zone_name']).'" class="w-matrix-price-cell w-matrix-empty-cell">'.($isCountryParcel ? '– (nicht verfügbar)' : '—').'</td>';
                }
            }
            if ($matrixHintColumn) {
                $matrixHintId = 'matrix-row-hint-'.$rowIdForEdit;
                echo '<td class="w-matrix-hint-cell" data-tariff="Hinweis" data-matrix-hint-col'.$matrixHintHidden.'><input class="uk-input uk-form-small" id="'.$matrixHintId.'" name="'.\App\Services\OfferFreightRowHint::FIELD.'['.$rowIdForEdit.']" value="'.e((string)($offerRowHints[$rowIdForEdit] ?? '')).'" maxlength="'.\App\Services\FreightMatrixRowHint::MAX_LENGTH.'" data-matrix-hint-input aria-label="Hinweis '.e(\App\Services\OfferFreightLoadingUnits::rowLabel((string)$r['row_label'], $loadingUnits ?? [], (string)($selectedSet['tariff_basis'] ?? ''))).'"><div class="w-small uk-text-danger" id="'.$matrixHintId.'-error" data-matrix-hint-error hidden></div></td>';
            }
            if ($isPalletToll) echo '<td class="w-matrix-price-cell uk-text-right" data-tariff="Gesamt"><strong><output data-pallet-toll-total aria-live="polite">'.(count($componentPrices) === 2 ? e(number_format(\App\Services\FreightMatrixPalletToll::total(...$componentPrices), 2, ',', '.')).' €' : '—').'</output></strong></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div></form>';
        if ($matrixHintColumn) echo '<div class="uk-card-body uk-padding-small-top" data-matrix-hint-add'.($matrixHintHidden === '' ? ' hidden' : '').'><button type="button" class="uk-button uk-button-default" data-matrix-hint-add-button><span uk-icon="plus" aria-hidden="true"></span> Hinweisspalte hinzufügen</button></div>';

        if ($isCountryParcel) { echo '<p class="w-small w-muted">– = nicht verfügbar. ** Inselzuschlag (PLZ-Liste auf Anfrage).</p>'; }
        echo '<div class="uk-card-body uk-padding-small-top" data-loading-legend'.(!$loadingUnits ? ' hidden' : '').'><div class="w-soft uk-padding-small"><strong>Legende</strong><div class="w-small w-muted" data-loading-legend-text>'.e(implode(', ', \App\Services\OfferFreightLoadingUnits::legend($loadingUnits))).'</div></div></div>';
        if (!$isCountryParcel) {
        echo '<div id="customer-matrix-tools" class="uk-card-body uk-padding-small-top"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
        echo '<div class="uk-width-1-1"><form method="post" class="w-soft uk-padding-small" onsubmit="return confirm(&quot;Matrixzeilen ab dem Startwert neu nummerieren? Bis-Palettenstaffeln, Komplettladungen und historische WP-Zeilen bleiben unverändert.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="renumber_offer_matrix_rows"><label><strong>Neu nummerieren</strong></label><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-1 uk-width-1-4@s uk-width-1-6@m"><label class="w-small w-muted">Startwert</label><input class="uk-input" type="number" min="1" step="1" name="matrix_renumber_start" value="1"></div><div class="uk-width-1-1 uk-width-expand@m"><div class="w-actions"><button class="uk-button uk-button-default"><span uk-icon="list"></span> Neu nummerieren</button><button class="uk-button uk-button-default" name="matrix_submit_action" value="sort_offer_matrix_rows_by_label" form="customerMatrixForm" formnovalidate><span uk-icon="list"></span> Nach Bezeichnung sortieren</button><button class="uk-button uk-button-danger" name="matrix_submit_action" value="delete_offer_matrix" form="customerMatrixForm" formnovalidate onclick="return confirm(&quot;Kundenspezifische Matrix dieses Angebotsbausteins vollständig löschen? Die zentrale Tarifmatrix bleibt erhalten.&quot;);"><span uk-icon="trash"></span> Matrix löschen</button></div></div></div><div class="w-small w-muted uk-margin-small-top">Aus der Reihenfolge wird wieder „Nr + Lademittel“. Bis-Palettenstaffeln, Komplettladungen und historische WP-Zeilen bleiben unverändert.</div></form></div>';
        echo '</div></div>';
        echo '<div class="uk-card-body uk-padding-small-top"><form method="post" class="w-soft uk-padding-small" onsubmit="return confirm(&quot;Preise anhand der Lademittelanzahl je Zeile umrechnen? Bis-Palettenstaffeln, Komplettladungen und historische WP-Preise bleiben unverändert.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="convert_offer_matrix_prices"><div class="uk-grid-small uk-flex-top" uk-grid><div class="uk-width-1-1"><strong>Preise umrechnen</strong></div><div class="uk-width-expand@m"><select class="uk-select" name="matrix_price_conversion_mode"><option value="divide">Sendungspreise → Lademittelpreise: durch Anzahl dividieren</option><option value="multiply">Lademittelpreise → Sendungspreise: mit Anzahl multiplizieren</option></select><div class="w-small w-muted uk-margin-small-top">Beispiel: Zeile „5 Palette“ teilt oder multipliziert mit 5. Bis-Palettenstaffeln, Komplettladungen und historische WP-Preise bleiben unverändert.</div><label class="wc-check uk-margin-small-top"><input class="wc-check__control" type="checkbox" name="matrix_price_conversion_skip_from" value="1"><span class="wc-check__text">Ab Preise nicht mitberechnen</span></label></div><div class="uk-width-auto@m uk-flex uk-flex-top"><button class="uk-button uk-button-default"><span uk-icon="refresh"></span> Preise umrechnen</button></div></div></form></div>';
        }
        if ($isCountryParcel) { echo '<div class="uk-card-body"><button class="uk-button uk-button-default" name="matrix_submit_action" value="sort_offer_matrix_rows_by_label" form="customerMatrixForm">Nach Bezeichnung sortieren</button> <button class="uk-button uk-button-danger" name="matrix_submit_action" value="delete_offer_matrix" form="customerMatrixForm" formnovalidate onclick="return confirm(&quot;Kundenspezifische Matrix löschen?&quot;);">Matrix löschen</button></div>'; }
        echo '<div id="customer-matrix-adjustment" class="uk-card-body uk-padding-small-top"><div class="w-soft uk-padding-small"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-bottom"><div><strong>'.($isPalletToll ? 'Fracht und Maut anpassen' : ($isDestinationMatrix ? 'Ortsweise Preisänderung' : 'Zonenweise Preisänderung')).'</strong><div class="w-small w-muted">Ändert ausschließlich diese Angebotsmatrix. Andere Angebote bleiben unverändert. Die Erhöhung kann in Prozent oder als fixer EUR-Betrag je Preisfeld erfolgen.</div></div></div>';
        echo '<form method="post" class="uk-grid-small uk-flex-top" uk-grid onsubmit="return confirm(&quot;Preisänderung auf die ausgewählten '.($isPalletToll ? 'Preisspalten' : ($isDestinationMatrix ? 'Orte' : 'Zonen')).' dieser Angebotsmatrix anwenden?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="apply_offer_matrix_zone_adjustment">';
        echo '<div class="uk-width-1-2@s uk-width-1-6@m"><label>Art</label><select class="uk-select" name="zone_adjustment_mode"><option value="percent">Prozent (%)</option><option value="amount">Fixbetrag (€)</option></select></div>';
        echo '<div class="uk-width-1-2@s uk-width-1-6@m"><label>Änderung</label><input class="uk-input" name="zone_adjustment_value" inputmode="decimal" placeholder="z. B. 4,8 oder -2,50" required><div class="w-small w-muted">Negative Werte sind erlaubt.</div></div>';
        echo '<div class="uk-width-1-1@s uk-width-1-2@m"><label>'.($isPalletToll ? 'Preisspalten' : ($isDestinationMatrix ? 'Orte' : 'Zonen')).'</label><div class="uk-grid-small uk-child-width-auto" uk-grid>';
        foreach ($zones as $zAdj) { echo '<label title="'.e((string)$zAdj['zone_name']).'"><input class="uk-checkbox" type="checkbox" name="zone_adjustment_zone_ids[]" value="'.(int)$zAdj['id'].'"> '.e($matrixZoneScreenLabel((string)$zAdj['zone_name'])).'</label>'; }
        echo '</div><div class="w-small w-muted uk-margin-small-top">'.($isDestinationMatrix ? 'Prozent: Preis × Faktor. Fixbetrag: Betrag wird je Preisfeld des gewählten Orts addiert. Für unterschiedliche Werte je Ort den Vorgang je Ort separat ausführen.' : 'Prozent: Preis × Faktor. Fixbetrag: Betrag wird je Preisfeld der gewählten Zone addiert. Für unterschiedliche Werte je Zone den Vorgang je Zone separat ausführen.').'</div></div>';
        echo '<div class="uk-width-1-1@s uk-width-1-6@m"><label class="uk-display-block" aria-hidden="true">&nbsp;</label><button class="uk-button uk-button-default uk-width-1-1"><span uk-icon="refresh"></span> Auf '.($isPalletToll ? 'Preisspalten' : ($isDestinationMatrix ? 'Orte' : 'Zonen')).' anwenden</button></div></form></div></div>';
        if (!$isCountryParcel) {
        echo '<div class="uk-card-body uk-padding-small-top"><div class="uk-grid-small uk-grid-match" uk-grid>';
        echo '<div class="uk-width-1-1 uk-width-2-3@m"><form method="post" class="w-soft uk-padding-small w-matrix-new-row-panel uk-height-1-1 uk-flex uk-flex-column" onsubmit="return confirm(&quot;Neue Matrixzeile für diese kundenspezifische Matrix anlegen?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="tariff_set_id" value="'.(int)$selectedSetId.'"><input type="hidden" name="action" value="add_offer_matrix_row"><strong>Neue Zeile ergänzen</strong><div class="w-small w-muted uk-margin-small-top uk-margin-small-bottom">Die neue Zeile wird mit 0,00 je '.($isPalletToll ? 'Preisspalte' : ($isDestinationMatrix ? 'Ort' : 'Zone')).' angelegt<br>und kann danach direkt in der Matrix bearbeitet werden.</div><div class="uk-grid-small uk-flex-top uk-margin-auto-top" uk-grid><div class="uk-width-expand@m"><input class="uk-input" name="new_row_label" placeholder="z. B. 801–900 kg oder 12 Paletten"></div><div class="uk-width-auto@m"><button class="uk-button uk-button-default"><span uk-icon="plus"></span> Zeile anlegen</button></div></div></form></div>';
        echo '</div></div>';
        }
        echo '</section>';
        require __DIR__.'/freight/bulkiness.php';
    } else {
        echo '<section id="customer-matrix" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-page-kicker">2 · Werte bearbeiten</div><h3 class="w-section-title uk-margin-remove">Kundenspezifische Matrix bearbeiten</h3><p class="w-card-subtitle uk-margin-small-top">Noch keine Matrix in die Bearbeitungsmaske übernommen.</p><div class="w-empty">Bitte zuerst Frachtdaten erfassen und Excel-Daten importieren.</div></section>';
    }

    if (is_array($freightTexts ?? null)) {
        if (!($lines && $zones && $customerRows)) {
            echo '<form id="customerMatrixForm" method="post">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="block_instance_id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="action" value="save_offer_matrix"></form>';
        }
        $freightTextPart = 'intro'; require __DIR__.'/freight/texts.php';
        $freightTextPart = 'outro'; require __DIR__.'/freight/texts.php';
        echo '<form id="freightBlockDefaultsForm" method="post" action="/system/offers/block-edit/" onsubmit="return confirm(&quot;Bausteinstandard laden? Der Inhalt dieses Angebotsbausteins wird durch den aktuellen Vorlagenstand ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="w_save_action" value="load_current_block_template"></form>';
        echo '<script src="/assets/admin/offer-freight-texts.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-texts.js').'" defer></script>';
    }

    if ($palletTollDraft) echo '<script type="application/json" id="pallet-toll-draft">'.json_encode($palletTollDraft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).'</script>';
    if ($isPalletToll) echo '<script src="/assets/admin/freight-matrix-pallet-toll.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/freight-matrix-pallet-toll.js').'" defer></script>';
    if ($isCountryParcel || $isPalletToll) echo '<link rel="stylesheet" href="/assets/admin/parcel-country-matrix.css?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/parcel-country-matrix.css').'">';
    if (is_array($bulkiness??null)) echo '<script src="/assets/admin/offer-freight-bulkiness.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-bulkiness.js').'" defer></script>';
    echo '<script src="/assets/admin/freight-load-unit-category.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/freight-load-unit-category.js').'" defer></script>';
    echo '<script src="/assets/admin/offer-freight-basis.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-basis.js').'" defer></script>';
    echo '<script src="/assets/admin/offer-freight-row-label.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-row-label.js').'" defer></script>';
    if (!empty($matrixHintColumn)) echo '<script src="/assets/admin/offer-freight-row-hint.js?v='.hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-freight-row-hint.js').'" defer></script>';

    echo '<script>window.WENZEL_FREIGHT_PRICES = '.json_encode($prices, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';
(function(){
  const zone=document.getElementById("freight-zone"), row=document.getElementById("freight-row"), price=document.getElementById("freight-price"), qty=document.getElementById("freight-quantity"), total=document.getElementById("freight-total-preview"), pallet=document.getElementById("freight-pallet-count");
  function num(v){ return parseFloat(String(v||"0").replace(",",".")) || 0; }
  function fmt(v){ return v.toLocaleString("de-AT", {minimumFractionDigits:2, maximumFractionDigits:2}) + " EUR"; }
  function updatePrice(){
    if(row && zone && price){ const key=row.value+"_"+zone.value; if(window.WENZEL_FREIGHT_PRICES[key] !== undefined && (document.activeElement !== price)){ price.value=String(window.WENZEL_FREIGHT_PRICES[key]).replace(".", ","); } }
    if(row && pallet){ const opt=row.options[row.selectedIndex]; pallet.value = opt && opt.dataset.pallet ? opt.dataset.pallet : "1"; }
    if(total && price && qty){ total.textContent = fmt(num(price.value) * Math.max(num(qty.value), 1)); }
  }
  [zone,row,price,qty].forEach(el => el && el.addEventListener("input", updatePrice));
  [zone,row].forEach(el => el && el.addEventListener("change", updatePrice));
  updatePrice();
})();</script>';
    if (($lines && $zones && $customerRows) || is_array($freightTexts ?? null)) {
        require __DIR__.'/freight-save-dock.php';
    } elseif (!empty($freightNextUrl)) {
        echo '<div class="w-actions uk-margin-top" data-freight-next><a class="uk-button uk-button-default" href="'.e($freightNextUrl).'">Weiter →</a></div>';
    }
    page_end();
