<?php declare(strict_types=1);
    page_back_action('/system/offers/show?id='.(int)$offerId, 'Zurück zur Übersicht', [
        'data-offer-overview-back' => true,
        'title' => 'Öffnet die Übersicht; nicht gespeicherte Änderungen werden verworfen',
    ]);
    page_start('Baustein bearbeiten', 'Angebot '.(trim((string)($offerNumberForBlock ?? '')) ?: 'ohne Angebotsnummer')); alert_saved();
    if (!empty($blockData['mail_offer_analysis']['summary'])) { require __DIR__.'/mail-analysis.php'; }
    if ($automaticIntroTemplateApplied > 0) { echo '<div class="uk-alert-success" uk-alert>Die Textvorlage <strong>'.e($automaticIntroTemplateTitle).'</strong> wurde passend zur Angebotsart automatisch übernommen.</div>'; }
    if (isset($_GET['spot_request_sent'])) { echo '<div class="uk-alert-success" uk-alert>Preisanfrage an die Disposition wurde gespeichert und per Mail versendet. <a href="/system/offers/price-requests/show?id='.(int)$_GET['spot_request_sent'].'">Preisanfrage öffnen</a></div>'; }
    if (isset($_GET['spot_request_error'])) { echo '<div class="uk-alert-danger" uk-alert>Preisanfrage konnte nicht gesendet werden: '.e((string)$_GET['spot_request_error']).'</div>'; }
    if (isset($_GET['template_loaded'])) { echo '<div class="uk-alert-success" uk-alert>Aktuelle Bausteinvorlage wurde geladen. Bitte prüfen Sie den Inhalt und speichern Sie weitere Anpassungen bei Bedarf.</div>'; }
    if (isset($_GET['previous_completed'])) { echo '<div class="uk-alert-success" uk-alert><strong>Vorheriger Baustein abgeschlossen.</strong> Die Änderungen wurden gespeichert und der Bearbeitungsstatus auf „fertig“ gesetzt.</div>'; }

    $blockDisplayTitle = trim((string)($block['title'] ?: $block['library_name']));
    $blockContextHint = trim((string)($block['library_name'] ?: $blockDisplayTitle)).' · '.trim((string)($block['group_name'] ?: $block['group_code']));
    echo '<div class="w-offer-action-surface tone-info uk-margin-bottom" data-block-action-surface><div class="wc-stack wc-stack--vertical"><div class="w-offer-action-surface__identity"><h2>'.e($blockDisplayTitle).'</h2><span class="uk-margin-small-left" data-block-context-info role="img" tabindex="0" aria-label="Bausteininformation: '.e($blockContextHint).'" title="'.e($blockContextHint).'" uk-icon="info" uk-tooltip></span></div><div class="w-actions w-block-edit-actions">';
    echo '<a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/offers/pdf?id='.(int)$offerId.'" target="wc-offer-pdf-'.(int)$offerId.'" title="Angebots-PDF öffnen" aria-label="Angebots-PDF öffnen" uk-tooltip><span uk-icon="file-pdf"></span></a>';
    if ($isFreightBlock) echo '<a class="uk-button w-primary" href="/system/offers/freight?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'"><span uk-icon="table"></span> Matrix laden</a>';
    if ($editorKind === 'freight_spot') {
        // Paket C-II-b2: active with the tenant right "Preisanfrage stellen" (previous path unchanged), otherwise disabled.
        if (\App\Http\TenantAreaBoundary::opens('/system/offers/price-requests/create') && \App\Tenancy\TenantPriceRequestAccess::display('create')) {
        echo '<button type="submit" form="offerBlockEditForm" name="spot_price_request_start" value="1" class="uk-button w-primary" title="Speichert den Baustein und öffnet das vorausgefüllte Anfrageformular"><span uk-icon="mail"></span> Preisanfrage anfragen</button>';
        $spotSearchUrl = '/system/offers/price-requests/search-for-spot?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'&popup=1';
        echo '<a class="uk-button uk-button-default js-spot-search-popup" href="'.e($spotSearchUrl).'" target="_blank" rel="noopener"><span uk-icon="pull"></span> Preisanfrage laden</a>';
        } else {
        echo '<button type="button" class="uk-button w-primary" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> Preisanfrage anfragen</button>';
        echo '<button type="button" class="uk-button uk-button-default" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> Preisanfrage laden</button>';
        }
    }
    if ((int)($block['block_id'] ?? 0) > 0) {
        echo '<form method="post" action="/system/offers/block-edit/" class="uk-margin-remove" onsubmit="return confirm(&quot;Bausteinstandard laden? Der Inhalt dieses Angebotsbausteins wird durch den aktuellen Vorlagenstand ersetzt. Fortfahren?&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><input type="hidden" name="w_save_action" value="load_current_block_template"><button type="submit" class="uk-button uk-button-default" name="load_current_block_template" value="1"><span uk-icon="refresh"></span> Bausteinstandard laden</button></form>';
    }
    if ($prevId || $nextId || $isFreightBlock) {
        echo '<nav class="w-block-edit-step-nav" aria-label="Bausteinnavigation">';
        if ($prevId) echo '<a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/offers/block-edit/?offer_id='.(int)$offerId.'&id='.(int)$prevId.'" title="Vorheriger Baustein" aria-label="Vorheriger Baustein" uk-tooltip><span uk-icon="arrow-left" aria-hidden="true"></span></a>';
        if ($nextId || $isFreightBlock) echo '<a class="uk-button uk-button-default uk-button-small w-icon-button" href="'.e(\App\Services\OfferBlockNavigationService::nextUrl((int)$offerId, (int)$blockInstanceId, (int)$nextId, $isFreightBlock)).'" title="Nächster Baustein" aria-label="Nächster Baustein" uk-tooltip><span uk-icon="arrow-right" aria-hidden="true"></span></a>';
        echo '</nav>';
    }
    echo '</div></div></div>';


    echo '<form method="post" action="/system/offers/block-edit/" id="offerBlockEditForm" class="wc-stack wc-stack--vertical" data-block-edit-form>'.csrf_field().'<input type="hidden" name="w_save_action" id="wSaveActionField" value="save"><input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="id" value="'.(int)$blockInstanceId.'"><input type="hidden" id="spotOfferCustomerId" value="'.(int)$offerCustomerIdForBlock.'">'.($sentEditOverride?'<input type="hidden" name="confirm_sent_block_edit" value="1">':'').'';
    $currentPageBreakMode = \App\Services\OfferBlockPageFlowService::mode($block, $blockData);
    $currentKeepTogether = \App\Services\OfferBlockPageFlowService::keepTogether($block, $blockData);
    $introLayoutMode = $currentPageBreakMode;
    if (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
        $introLayoutMode = $currentPageBreakMode === 'none' ? 'none' : 'before';
    }

    echo '<section class="wc-section" data-priority-step="1"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Position im Angebot</h3></div></header><div class="wc-section__body"><div class="wc-form-grid">';
    echo '<div class="wc-field wc-form-grid__wide"><label for="blockStructure">Struktur</label><output id="blockStructure" class="wc-field__value">'.e(implode(' → ', $positionParts)).'</output></div>';
    echo '<div class="wc-field wc-form-grid__third">';
    if (\App\Services\OfferPdfDocumentService::isIntroBlock($block) && in_array($offerBlockContext['cover_intro_mode'] ?? 'inherit', ['separate','combined'], true)) {
        echo '<label for="blockPageBreak">Deckblatt / Einleitung im PDF</label><output id="blockPageBreak" class="wc-field__value">'.e($offerBlockContext['cover_intro_mode'] === 'separate' ? 'Auf getrennten Seiten' : 'Gemeinsam auf einer Seite').'</output><p class="w-muted">Durch die PDF-Vorlage festgelegt.</p><input type="hidden" name="page_break_mode" value="'.e($currentPageBreakMode).'">';
    } elseif (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
        echo '<label for="blockPageBreak">Deckblatt / Einleitung im PDF</label><select class="uk-select" id="blockPageBreak" name="page_break_mode"><option value="none"'.selected($introLayoutMode,'none').'>Gemeinsam auf einer Seite (Standard)</option><option value="before"'.selected($introLayoutMode,'before').'>Auf getrennten Seiten</option></select>';
    } elseif ($editorKind === 'interleaf') {
        // Nutzerentscheidung 10.11.2026: Das Zwischenblatt steht immer auf einer eigenen PDF-Seite.
        echo '<label for="blockPageBreak">Seitenumbruch im PDF</label><output id="blockPageBreak" class="wc-field__value">Eigene Seite (Zwischenblatt)</output><input type="hidden" name="page_break_mode" value="before_after">';
    } else {
        echo '<label for="blockPageBreak">Seitenumbruch im PDF</label><select class="uk-select" id="blockPageBreak" name="page_break_mode">';
        foreach (\App\Services\OfferBlockPageFlowService::options() as $modeKey=>$modeLabel) { echo '<option value="'.e($modeKey).'"'.selected($currentPageBreakMode,$modeKey).'>'.e($modeLabel).'</option>'; }
        echo '</select>';
    }
    echo '</div></div></div></section>';

    echo '<div><div class="uk-grid-small" uk-grid>';
    // v198: Seitenhinweis wird nicht mehr aktiv gepflegt. Der vorhandene Wert bleibt technisch erhalten, ist aber kein UI-Feld mehr.
    echo '<input type="hidden" name="page_hint" value="'.e((string)($block['page_hint'] ?? '')).'">';
    $currentAlign = \App\Services\OfferTextAlignmentService::normalize($blockData['text_align'] ?? ($block['default_text_align'] ?? 'left'));
    $isPlainTextEditor = ($editorKind === 'free_text' || $editorKind === 'text');
    $deferStructuredPostContent = false;
    $isSvsBlock = \App\Services\OfferSvsProhibitedCustomerService::applies($block);
    $svsProhibited = $isSvsBlock && !empty($blockData['svs_prohibited_customer']);
    $isLvsBlock = \App\Services\OfferLvsProhibitedCustomerService::applies($block);
    $lvsProhibited = $isLvsBlock && !empty($blockData['lvs_prohibited_customer']);
    if ($isSvsBlock) {
        echo '<div class="uk-width-1-1"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="svs_prohibited_customer" value="1"'.($svsProhibited ? ' checked' : '').'><span><strong>SVS-Verbotskunde</strong></span></label><input type="hidden" name="svs_prohibited_customer_present" value="1"></div>';
        echo '<div class="uk-width-1-1" data-svs-declaration'.($svsProhibited ? '' : ' hidden').'><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">SVS-Versicherung</h3></div></header><div class="wc-section__body">'.e(\App\Services\OfferSvsProhibitedCustomerService::TEXT).'</div></section></div>';
    }
    if ($isLvsBlock) {
        echo '<div class="uk-width-1-1"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="lvs_prohibited_customer" value="1"'.($lvsProhibited ? ' checked' : '').'><span><strong>LVS-Verbotskunde</strong></span></label><input type="hidden" name="lvs_prohibited_customer_present" value="1"></div>';
        echo '<div class="uk-width-1-1" data-lvs-declaration'.($lvsProhibited ? '' : ' hidden').'><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">LVS-Versicherung</h3></div></header><div class="wc-section__body">'.e(\App\Services\OfferLvsProhibitedCustomerService::TEXT).'</div></section></div>';
    }
    if ($editorKind === 'freight_spot') {
        // Neue Tagespreis-Bausteine starten vollständig leer. Zusätzlich werden
        // künstliche/inhaltslose Alt-Zeilen aus früheren Paketständen beim Laden entfernt.
        $spotRows = \App\Services\OfferFreightSpotService::filterBusinessRows(
            \App\Services\OfferFreightSpotService::normalizeRows($blockData['spot_rows'] ?? [])
        );
        $spotDispatcherSource = trim((string)($blockData['spot_dispatcher_source'] ?? ''));
        $spotPriceRequestId = (int)($blockData['spot_price_request_id'] ?? 0);
        $countryOptionsJs = '';
        foreach ($countryOptions as $code=>$label) { $code = strtoupper((string)$code); $countryOptionsJs .= '<option value="'.e($code).'"'.($code === 'AT' ? ' selected' : '').'>'.e((string)$label).'</option>'; }
        $typeSelectHtml = static function(string $selected = 'ltl'): string {
            $selected = strtolower(trim($selected));
            if (in_array($selected, ['stueckgut','stückgut','sg'], true)) { $selected = 'piecegut'; }
            if (!in_array($selected, ['ltl','piecegut','ftl','other'], true)) { $selected = 'ltl'; }
            $html = '<select class="uk-select js-spot-type" name="spot_type[]">';
            foreach (['ltl'=>'Teilladung', 'piecegut'=>'Stückgut', 'ftl'=>'Komplettladung', 'other'=>'Sonstige'] as $code=>$label) {
                $html .= '<option value="'.e($code).'"'.selected($selected, $code).'>'.e($label).'</option>';
            }
            return $html.'</select>';
        };
        $spotDirectHint = 'Frachtkosten SPOT. Werte werden entweder direkt in der Spot-Matrix erfasst oder aus einer beantworteten Schnell-Preisanfrage übernommen. Neue Preisanfragen werden ausschließlich unter Angebote → Preisanfragen erstellt.';
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'not_ready') { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Diese Preisanfrage kann noch nicht übernommen werden, weil keine verwertbaren Transport- oder Positionsdaten vorhanden sind.</div></div>'; }
        if (($_GET['spot_takeover_error'] ?? '') === 'response_unavailable') { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Die gewählte Preisantwort ist nicht mehr aktuell oder nicht mehr verfügbar. Bitte die Preisanfrage und ihre Antworten erneut prüfen.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'no_selection') { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Bitte zuerst eine Preisanfrage auswählen.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'missing') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die ausgewählte Preisanfrage wurde nicht gefunden oder ist nicht mehr verfügbar.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'block_missing') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Der Ziel-Baustein wurde nicht gefunden. Bitte das Angebot neu öffnen und den Frachtkosten-SPOT-Baustein erneut bearbeiten.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'invalid_target') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die Übernahme konnte nicht ausgeführt werden, weil Angebot oder Baustein-ID fehlen.</div></div>'; }
        if (isset($_GET['spot_takeover_error']) && (string)$_GET['spot_takeover_error'] === 'failed') { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>Die Preisanfrage konnte technisch nicht übernommen werden. Bitte erneut speichern oder die Preisanfrage öffnen und prüfen.</div></div>'; }
        if (isset($_GET['spot_request_taken'])) { echo '<div class="uk-width-1-1"><div class="uk-alert-success" uk-alert>Preisanfrage #'.(int)$_GET['spot_request_taken'].' wurde in diesen Spot-Baustein übernommen.</div></div>'; }
        echo '<div class="uk-width-1-1"><section class="wc-section" data-spot-direct-section><header class="wc-section__header"><div class="wc-section__heading"><div class="uk-flex uk-flex-middle"><h3 class="wc-section__title">Direkte Eingabe der Tagespreis-Werte</h3><span class="uk-margin-small-left" data-spot-direct-info role="img" tabindex="0" aria-label="Hinweis zur Tagespreis-Direkteingabe" title="'.e($spotDirectHint).'" uk-icon="info" uk-tooltip></span></div><p class="wc-section__subtitle">Für manuell erfasste Tagespreise: Art, Relation und Angebotszeilen direkt pflegen. Für disponierte Tagespreise bitte unten eine beantwortete Preisanfrage übernehmen.</p></div></header><div class="wc-section__body"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-4@m"><label>Leistungsdatum von</label><input class="uk-input" type="date" name="spot_service_date_from" value="'.e((string)($blockData['spot_service_date_from'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Leistungsdatum bis</label><input class="uk-input" type="date" name="spot_service_date_to" value="'.e((string)($blockData['spot_service_date_to'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-4@m"><label>Laufzeit</label><input class="uk-input" name="spot_transit_time" value="'.e((string)($blockData['spot_transit_time'] ?? '')).'" placeholder="z.B. 24/48h oder 1–2 Werktage"></div>';
        echo '<div class="uk-width-1-4@m"><label>Beschreibung zum Leistungszeitraum</label><input class="uk-input" name="spot_service_description" value="'.e((string)($blockData['spot_service_description'] ?? '')).'" placeholder="z.B. Gültig für Verladungen im genannten Zeitraum"></div>';
        $spotPdfPriceSettings = \App\Services\OfferFreightSpotService::pdfPriceSettings($blockData);
        $spotPdfTotalSettings = \App\Services\OfferFreightSpotService::pdfTotalSettings($blockData);
        echo '<div class="uk-width-1-1"><input type="hidden" name="spot_pdf_price_settings_present" value="1"><input type="hidden" name="spot_pdf_total_settings_present" value="1"><div class="w-soft" style="padding:16px;border-radius:14px"><div class="uk-margin-small-bottom"><strong>PDF-Preisausgabe</strong><div class="w-small w-muted">Einzelpreise und Gesamtpreise werden für Stückgut/Teilladung und Komplettladung vollständig getrennt gesteuert.</div></div><div class="uk-grid-small uk-child-width-1-2@m" uk-grid>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ltl_unit_prices_pdf" value="1"'.checked(!empty($spotPdfPriceSettings['ltl'])).'><span><strong>Einzelpreise für Stückgut / Teilladung</strong><span class="w-small w-muted uk-display-block">Zeigt je Lademittelposition den Einzel- oder Pauschalpreis.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ftl_unit_prices_pdf" value="1"'.checked(!empty($spotPdfPriceSettings['ftl'])).'><span><strong>Einzelpreise für Komplettladung</strong><span class="w-small w-muted uk-display-block">Zeigt den erfassten Komplettladung-Positionspreis als Einzelpreis.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ltl_total_price_pdf" value="1"'.checked(!empty($spotPdfTotalSettings['ltl'])).'><span><strong>Gesamtpreis Stückgut / Teilladung</strong><span class="w-small w-muted uk-display-block">Gibt die Summe aller Stückgut-/Teilladung-Positionen im PDF aus.</span></span></label></div>';
        echo '<div><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ftl_total_price_pdf" value="1"'.checked(!empty($spotPdfTotalSettings['ftl'])).'><span><strong>Gesamtpreis Komplettladung</strong><span class="w-small w-muted uk-display-block">Gibt die Summe aus Komplettladung-Anzahl × Einzelpreis im PDF aus.</span></span></label></div>';
        echo '<div><input type="hidden" name="spot_pdf_relation_total_settings_present" value="1"><label class="uk-flex uk-flex-top" style="gap:10px;cursor:pointer"><input class="uk-checkbox uk-margin-small-top" type="checkbox" name="spot_show_ltl_relation_total_price_pdf" value="1"'.checked(!empty($blockData['spot_show_ltl_relation_total_price_pdf'])).'><span><strong>Gesamtpreis je Relation für Stückgut / Teilladung</strong><span class="w-small w-muted uk-display-block">Zeigt die Summe der Positionspreise direkt unter jeder Relation; Pauschalpreise zählen einmal.</span></span></label></div>';
        echo '</div></div></div>';
        echo '<div class="uk-width-1-1"><label>Einleitender Text vor der Spot-Matrix</label><textarea class="uk-textarea js-offer-block-content" rows="4" name="content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e($block['content']).'</textarea></div>';
        echo '</div></div></section></div>';
        $ltlGroups = \App\Services\OfferFreightSpotService::ltlGroups($spotRows);
        $ftlRows = \App\Services\OfferFreightSpotService::ftlGroups($spotRows);
        $otherRows = \App\Services\OfferFreightSpotService::otherRows($spotRows);
        $loadingUnitSelect = static function(string $name, string $selected = '') use ($loadingUnits): string {
            $selected = trim($selected);
            $selectedLabel = $selected !== '' ? (string)($loadingUnits[$selected] ?? $selected) : 'Lademittel wählen';
            return '<select aria-label="Lademittel" class="uk-select js-spot-lazy-options" data-spot-options="loading-unit" data-selected="'.e($selected).'" name="'.e($name).'">'
                .'<option value="'.e($selected).'" selected>'.e($selectedLabel).'</option></select>';
        };
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card w-spot-transport-card"><div class="w-actionbar uk-margin-remove"><div><div class="w-small w-muted">Tagespreis · Transportart</div><h3 class="w-section-title uk-margin-remove">Stückgut / Teilladung</h3></div><button type="button" class="uk-button uk-button-default" id="addSpotLtlRelation"><span uk-icon="plus"></span> Relation hinzufügen</button></div><input type="hidden" name="spot_ltl_relations_marker" value="1"><div id="spotLtlRelations" class="uk-margin-small-top"><div class="w-empty js-spot-ltl-empty"'.($ltlGroups ? ' style="display:none"' : '').'>Noch keine Stückgut-/Teilladung-Relation vorhanden. Über „Relation hinzufügen“ wird die erste Relation angelegt.</div>';
        echo '<link rel="stylesheet" href="/assets/admin/offer-ltl-positions.css?v=1">';
        foreach ($ltlGroups as $ri => $group) {
            echo '<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ltl-relation w-spot-relation-card" data-rel-index="'.(int)$ri.'"><div class="w-spot-relation-head"><div><div class="w-small w-muted">Stückgut / Teilladung</div><h4 class="uk-margin-remove js-spot-relation-title">Relation '.((int)$ri + 1).'</h4></div><div class="w-actions"><button type="button" class="uk-button uk-button-default uk-button-small js-duplicate-ltl-relation" aria-label="Relation duplizieren" title="Relation duplizieren"><span uk-icon="copy" aria-hidden="true"></span></button><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ltl-relation" aria-label="Relation entfernen" title="Relation entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></div></div><div class="uk-grid-small uk-margin-small-top" uk-grid>';
            $groupSpotType = \App\Services\SpotPriceRequestService::typeNormalize((string)($group['spot_type'] ?? 'ltl'));
            if ($groupSpotType === 'ftl') { $groupSpotType = 'ltl'; }
            echo '<div class="uk-width-1-5@m"><label>Art</label><select class="uk-select" name="spot_ltl_relations['.(int)$ri.'][spot_type]" required aria-label="Art"><option value="">Bitte wählen</option><option value="ltl"'.selected($groupSpotType, 'ltl').'>Teilladung</option><option value="piecegut"'.selected($groupSpotType, 'piecegut').'>Stückgut</option></select></div>';
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ltl_relations['.(int)$ri.']', 'sender', \App\Services\SpotPriceRequestService::relationStops($group, 'sender', true), true);
            echo \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ltl_relations['.(int)$ri.']', 'recipient', \App\Services\SpotPriceRequestService::relationStops($group, 'recipient', true), true);
            echo '<div class="uk-width-1-1"><div class="uk-grid-small uk-child-width-auto uk-flex-middle" uk-grid>';
            foreach ([['adr','ADR'],['b2c','B2C'],['aviso','Aviso'],['tail_lift','Ladebordwand'],['pallet_exchange','Palettentausch']] as $flag) { $checked = \App\Services\OfferFreightSpotService::boolValue($group[$flag[0]] ?? '0') ? ' checked' : ''; echo '<label><input class="uk-checkbox" type="checkbox" name="spot_ltl_relations['.(int)$ri.']['.$flag[0].']" value="1"'.$checked.'> '.e($flag[1]).'</label>'; }
            $relationPriceMode = in_array((string)($group['price_mode'] ?? 'positions'), ['positions','total'], true) ? (string)$group['price_mode'] : 'positions';
            $relationTotalPrice = (string)($group['total_price'] ?? '');
            echo (new \App\Views\ViewRenderer())->render('offers/spot/price-package-field', ['fieldPrefix'=>'spot_ltl_relations['.(int)$ri.']', 'row'=>$group]);
            $relationWeightMode = in_array((string)($group['weight_mode'] ?? 'positions'), ['positions','total'], true) ? (string)$group['weight_mode'] : 'positions';
            $relationTotalWeightKg = (string)($group['total_weight_kg'] ?? '');
            echo '</div></div></div><div class="w-soft uk-margin-small-top js-ltl-price-box" style="padding:14px;border-radius:12px"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Preiseingabe</label><select class="uk-select js-ltl-price-mode" name="spot_ltl_relations['.(int)$ri.'][price_mode]"><option value="positions"'.selected($relationPriceMode, 'positions').'>Preise je Position</option><option value="total"'.selected($relationPriceMode, 'total').'>Gesamtpreis der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtpreis der Relation</label><input class="uk-input uk-text-right js-ltl-total-price" name="spot_ltl_relations['.(int)$ri.'][total_price]" value="'.e($relationTotalPrice).'" placeholder="0,00"></div><div class="uk-width-1-3@m"><label>Mautkosten (EUR)</label><input class="uk-input uk-text-right js-ltl-toll" name="spot_ltl_relations['.(int)$ri.'][toll]" value="'.e((string)($group['toll'] ?? '')).'" placeholder="0,00"></div><div class="uk-width-1-3@m uk-margin-auto-left"><label><input class="uk-checkbox js-ltl-toll-extra" type="checkbox" name="spot_ltl_relations['.(int)$ri.'][toll_extra]" value="1"'.checked(\App\Services\OfferFreightSpotService::boolValue($group['toll_extra'] ?? '0')).'> Maut extra ausweisen</label><div class="w-small w-muted">Eigene Zeile „zzgl. Mautkosten“ im PDF, nicht im Gesamtpreis enthalten.</div></div><div class="uk-width-1-1"><div class="w-small w-muted js-ltl-price-summary">Der Gesamtpreis wird nach der Anzahl der Paletten/Lademittel gewichtet.</div></div></div></div><div class="w-soft uk-margin-small-top js-ltl-weight-box" style="padding:14px;border-radius:12px"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Gewichtseingabe</label><select class="uk-select js-ltl-weight-mode" name="spot_ltl_relations['.(int)$ri.'][weight_mode]"><option value="positions"'.selected($relationWeightMode, 'positions').'>Gewicht je Position</option><option value="total"'.selected($relationWeightMode, 'total').'>Gesamtgewicht der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtgewicht der Relation (kg)</label><input class="uk-input uk-text-right js-ltl-total-weight" name="spot_ltl_relations['.(int)$ri.'][total_weight_kg]" value="'.e($relationTotalWeightKg).'" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-weight-summary">Das Gesamtgewicht wird proportional nach der Anzahl verteilt.</div></div></div></div><div class="w-ltl-positions uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Anzahl</th><th>Lademittel</th><th>Abmessungen</th><th>Höhe</th><th>Gewicht</th><th>Beschreibung</th><th>Preis</th><th></th></tr></thead><tbody class="js-ltl-positions">';
            foreach ((array)($group['positions'] ?? []) as $pi => $pos) {
                $price = (string)($pos['price'] ?? '');
                echo (new \App\Views\ViewRenderer())->render('offers/spot/ltl-position', ['prefix'=>'spot_ltl_relations['.(int)$ri.'][positions]['.(int)$pi.']', 'pos'=>$pos, 'price'=>$price, 'loadingUnitSelect'=>$loadingUnitSelect]);
            }
            echo '</tbody></table></div><button type="button" class="uk-button uk-button-default uk-button-small js-add-ltl-position"><span uk-icon="plus"></span> Position hinzufügen</button>';
            echo (new \App\Views\ViewRenderer())->render('offers/spot/relation-page-break', ['fieldPrefix'=>'spot_ltl_relations['.(int)$ri.']', 'row'=>$group]);
            echo '</div>';
        }
        echo '</div></div></div>';
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card w-spot-transport-card"><div class="w-actionbar uk-margin-remove"><div><div class="w-small w-muted">Tagespreis · Transportart</div><h3 class="w-section-title uk-margin-remove">Komplettladung</h3></div><button type="button" class="uk-button uk-button-default" id="addSpotFtlRelation"><span uk-icon="plus"></span> Relation hinzufügen</button></div><input type="hidden" name="spot_ftl_relations_marker" value="1"><div id="spotFtlRelations" class="uk-margin-small-top"><div class="w-empty js-spot-ftl-empty"'.($ftlRows ? ' style="display:none"' : '').'>Noch keine Komplettladung-Relation vorhanden. Über „Relation hinzufügen“ wird die erste Relation angelegt.</div>';
        foreach ($ftlRows as $fi => $row) {
            echo (new \App\Views\ViewRenderer())->render('offers/spot/ftl-relation', ['relationIndex'=>$fi, 'row'=>$row, 'defaultTrailerName'=>$defaultTrailerName ?? 'Standard-Planentrailer']);
        }
        echo '</div></div></div>';
        echo '<template id="spotFtlRelationTemplate">'.(new \App\Views\ViewRenderer())->render('offers/spot/ftl-relation', ['relationIndex'=>'__REL__', 'row'=>[], 'defaultTrailerName'=>$defaultTrailerName ?? 'Standard-Planentrailer']).'</template>';
        echo '<template id="spotFtlPositionTemplate">'.(new \App\Views\ViewRenderer())->render('offers/spot/ftl-position', ['relationIndex'=>'__REL__', 'positionIndex'=>'__POS__', 'position'=>[], 'defaultTrailerName'=>$defaultTrailerName ?? 'Standard-Planentrailer']).'</template>';
        echo '<template id="spotRelationPageBreakTemplate">'.(new \App\Views\ViewRenderer())->render('offers/spot/relation-page-break', ['fieldPrefix'=>'spot_ltl_relations[__REL__]', 'row'=>[]]).'</template>';
        echo '<template id="spotLtlPositionTemplate">'.(new \App\Views\ViewRenderer())->render('offers/spot/ltl-position', ['prefix'=>'spot_ltl_relations[__REL__][positions][__POS__]', 'pos'=>[], 'price'=>'', 'loadingUnitSelect'=>$loadingUnitSelect]).'</template>';
        echo '<script src="/assets/admin/offer-ltl-pricing.js?v=1"></script>';
        echo '<script src="/assets/admin/offer-ftl-positions.js?v=1"></script>';
        echo '<link rel="stylesheet" href="/assets/admin/offer-relation-collapse.css?v=10"><script src="/assets/admin/offer-relation-collapse.js?v=10"></script>';
        echo (new \App\Views\ViewRenderer())->render('offers/spot/tours', compact('blockData', 'countryOptions'));
        echo '<div class="uk-width-1-1"><label>Ausleitender Text nach der Spot-Matrix</label><textarea class="uk-textarea" rows="4" name="post_content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($blockData['post_content'] ?? '')).'</textarea></div>';
        $optionsHtml = '<option value="">Lademittel wählen</option>';
        foreach ($loadingUnits as $code=>$label) { $optionsHtml .= '<option value="'.e((string)$code).'">'.e((string)$label).'</option>'; }
        $spotLoadingUnitOptionsJson = json_encode($optionsHtml, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $spotCountryOptionsJson = json_encode($countryOptionsJs, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        echo (new \App\Views\ViewRenderer())->render('offers/spot/loading-import');
        echo '<link rel="stylesheet" href="/assets/admin/offer-loading-import.css?v=2"><script src="/assets/admin/offer-loading-import.js?v=3"></script>';
        echo (new \App\Views\ViewRenderer())->render('offers/spot/address-ai');
        echo '<script src="/assets/admin/offer-address-ai.js?v='.e(substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-address-ai.js'), 0, 12)).'"></script>';
        echo '<script src="/assets/admin/offer-spot-options.js?v='.e(substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-spot-options.js'), 0, 12)).'"></script>';
        $spotAddressHoursTemplates = [];
        foreach (['sender', 'recipient'] as $side) {
            $spotAddressHoursTemplates[$side] = (new \App\Views\ViewRenderer())->render('offers/price-request-address-hours', [
                'side'=>$side, 'name'=>'__STOP_NAME__', 'stop'=>['loading_schedule_hint'=>''],
            ]);
        }
        $spotAddressHoursTemplatesJson = json_encode($spotAddressHoursTemplates, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE);
        // Further tenants: loading customer addresses runs over the not yet released price-request path (shown disabled).
        $spotCustomerAddressClosedJs = \App\Http\TenantAreaBoundary::opens('/system/offers/price-requests/customer-master-address') && \App\Tenancy\TenantPriceRequestAccess::display('view') ? 'false' : 'true';
        echo <<<HTML
<script>(function(){
  const addressHoursTemplates={$spotAddressHoursTemplatesJson};
  const customerAddressClosed={$spotCustomerAddressClosedJs};
  const luOpts={$spotLoadingUnitOptionsJson};
  const countryOpts={$spotCountryOptionsJson};
  function hydrateSpotOptions(root){
    window.WenzelSpotOptions.hydrate(root||document,countryOpts,luOpts);
  }
  hydrateSpotOptions(document);
  const ltlWrap=document.getElementById("spotLtlRelations");
  const ftlWrap=document.getElementById("spotFtlRelations");
  function updateEmptyStates(){
    if(ltlWrap){const empty=ltlWrap.querySelector(".js-spot-ltl-empty"); if(empty)empty.style.display=ltlWrap.querySelector(".js-spot-ltl-relation")?"none":"block";}
    if(ftlWrap){const empty=ftlWrap.querySelector(".js-spot-ftl-empty"); if(empty)empty.style.display=ftlWrap.querySelector(".js-spot-ftl-relation")?"none":"block";}
  }
  function escAttr(value){return String(value||"").replace(/&/g,"&amp;").replace(/"/g,"&quot;").replace(/</g,"&lt;").replace(/>/g,"&gt;");}
  function notifySpot(message,status){
    if(window.UIkit&&window.UIkit.notification){window.UIkit.notification({message:message,status:status||"primary",pos:"top-right"});}
    else { window.alert(message); }
  }
  function selectedCustomerId(){
    const offerCustomer=document.getElementById("spotOfferCustomerId");
    return offerCustomer&&offerCustomer.value?offerCustomer.value:"";
  }
  function closeAddressMenus(){
    document.querySelectorAll(".js-spot-address-choice-menu").forEach(function(el){el.remove();});
  }
  function setStopField(row,key,value){
    const el=row&&row.querySelector('[name$="['+key+']"]');
    if(!el)return;
    if(el.tagName==="SELECT"&&value&&![...el.options].some(function(o){return o.value===value;})){
      const opt=document.createElement("option"); opt.value=value; opt.textContent=value; el.appendChild(opt);
    }
    el.value=value||"";
    el.dispatchEvent(new Event("change",{bubbles:true}));
  }
  function fillStopFromAddress(editor,address){
    const rel=editor&&editor.closest(".js-spot-ltl-relation,.js-spot-ftl-relation");
    const body=editor&&editor.querySelector(".js-spot-stops");
    let row=body&&body.querySelector(".js-spot-stop");
    const tpl=editor&&editor.querySelector(".js-spot-stop-template");
    if(!row&&body&&tpl){
      body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,"0"));
      row=body.querySelector(".js-spot-stop");
    }
    if(!row)return false;
    setStopField(row,"name",address.name||"");
    setStopField(row,"street",address.street||"");
    setStopField(row,"country",address.country||"AT");
    setStopField(row,"zip",address.zip||"");
    setStopField(row,"city",address.city||"");
    renumberStopEditors(rel);
    return true;
  }
  function addressTitle(address){return [address.label||"Kundenadresse",address.type_label||""].filter(Boolean).join(" · ");}
  function addressSubline(address){return address.subline||[address.street||"",[(address.country||""),(address.zip||""),(address.city||"")].filter(Boolean).join(" ")].filter(Boolean).join(", ");}
  function showAddressChoices(btn,editor,addresses){
    closeAddressMenus();
    const menu=document.createElement("div");
    menu.className="js-spot-address-choice-menu";
    menu.style.cssText="position:absolute;z-index:80;min-width:320px;max-width:min(460px,calc(100vw - 32px));background:#fff;border:1px solid #dfe5ed;border-radius:10px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;";
    const rect=btn.getBoundingClientRect();
    menu.style.left=Math.max(12,Math.min(rect.left,window.innerWidth-480))+"px";
    menu.style.top=(rect.bottom+window.scrollY+6)+"px";
    addresses.forEach(function(address){
      const choice=document.createElement("button");
      choice.type="button";
      choice.className="uk-button uk-button-text";
      choice.style.cssText="display:block;width:100%;text-align:left;padding:9px 10px;border-radius:8px;color:#111429;text-transform:none;line-height:1.3;";
      const strong=document.createElement("strong"); strong.style.display="block"; strong.textContent=addressTitle(address);
      const small=document.createElement("span"); small.style.cssText="display:block;color:#667085;font-size:.82rem;margin-top:2px;"; small.textContent=addressSubline(address);
      choice.appendChild(strong); choice.appendChild(small);
      if(address.address_quality_warning){const warn=document.createElement("span"); warn.style.cssText="display:block;color:#9a5a00;font-size:.82rem;font-weight:800;margin-top:3px;"; warn.textContent=address.address_quality_warning; choice.appendChild(warn);}
      choice.onclick=function(){if(address.address_quality_warning){notifySpot(address.address_quality_warning,"warning");} if(fillStopFromAddress(editor,address)){notifySpot("Adresse aus Kundenstammdaten geladen.","success");} closeAddressMenus();};
      menu.appendChild(choice);
    });
    document.body.appendChild(menu);
  }
  function loadCustomerAddress(btn){
    const cid=selectedCustomerId();
    if(!cid){notifySpot("Für dieses Angebot ist kein Kunde gesetzt.","warning");return;}
    const editor=btn.closest(".w-spot-stop-editor");
    const old=btn.innerHTML;
    btn.disabled=true; btn.innerHTML='<span uk-spinner="ratio: .6"></span> Laden';
    fetch("/system/offers/price-requests/customer-master-address?"+new URLSearchParams({customer_id:cid}),{credentials:"same-origin",headers:{Accept:"application/json"}})
      .then(function(r){return r.json().catch(function(){return {ok:false,message:"Antwort konnte nicht gelesen werden."};});})
      .then(function(data){
        if(!data.ok){throw new Error(data.message||"Kundenadresse konnte nicht geladen werden.");}
        const addresses=Array.isArray(data.addresses)?data.addresses:[data.address].filter(Boolean);
        if(addresses.length>1){showAddressChoices(btn,editor,addresses);}
        else if(fillStopFromAddress(editor,addresses[0]||{})){notifySpot("Adresse aus Kundenstammdaten geladen.","success");}
      })
      .catch(function(err){notifySpot(err.message||"Kundenadresse konnte nicht geladen werden.","danger");})
      .finally(function(){btn.disabled=false; btn.innerHTML=old;});
  }
  function stopRowHtml(prefix,idx,side,stopIdx,country,zip){
    const base=prefix+"["+idx+"]["+side+"_stops]["+stopIdx+"]";
    const options=window.WenzelSpotOptions.countryHtml(countryOpts,country||"AT");
    return "<div class=\"js-spot-stop uk-card uk-card-default uk-card-body uk-padding-small\" style=\"border-radius:12px\"><div class=\"uk-grid-small uk-flex-bottom\" uk-grid><div class=\"uk-width-1-4@m\"><label>Bezeichnung / Firma</label><input class=\"uk-input\" name=\""+base+"[name]\" placeholder=\"optional\"></div><div class=\"uk-width-1-4@m\"><label>Straße</label><input class=\"uk-input\" name=\""+base+"[street]\" placeholder=\"optional\"></div><div class=\"uk-width-1-6@m\"><label>Land</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\""+base+"[country]\">"+options+"</select></div><div class=\"uk-width-1-6@m\"><label>PLZ</label><input class=\"uk-input\" name=\""+base+"[zip]\" value=\""+escAttr(zip||"")+"\" placeholder=\"PLZ\"></div><div class=\"uk-width-expand@m\"><label>Ort</label><input class=\"uk-input\" name=\""+base+"[city]\" placeholder=\"Ort\"></div><div class=\"uk-width-auto@m\"><button type=\"button\" class=\"uk-button uk-button-default js-spot-stop-remove\">×</button></div></div>"+addressHoursTemplates[side].replace(/__STOP_NAME__/g,escAttr(base))+"</div>";
  }
  function stopEditorHtml(prefix,idx,side,country,zip){
    const title=side==="sender"?"Absender / Abholstellen":"Empfänger / Zustellstellen";
    const button=side==="sender"?"Absender hinzufügen":"Empfänger hinzufügen";
    const loadLabel=side==="sender"?"Absender auswählen":"Empfänger auswählen";
    return "<div class=\"uk-width-1-1\"><div class=\"uk-card uk-card-muted uk-card-body uk-padding-small w-spot-stop-editor\" data-stop-side=\""+side+"\"><div class=\"uk-flex uk-flex-between uk-flex-middle uk-flex-wrap\" style=\"gap:8px\"><div><strong>"+title+"</strong><div class=\"w-small w-muted\">Mehrere Adressen innerhalb derselben Relation möglich.</div></div><div class=\"uk-flex uk-flex-wrap\" style=\"gap:6px\"><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-spot-load-customer-address\" data-stop-side=\""+side+"\"><span uk-icon=\"database\"></span> "+loadLabel+"</button><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-spot-stop-add\"><span uk-icon=\"plus\"></span> "+button+"</button></div></div><div class=\"js-spot-stops uk-margin-small-top\" style=\"display:grid;gap:8px\">"+stopRowHtml(prefix,idx,side,0,country,zip)+"</div><template class=\"js-spot-stop-template\">"+stopRowHtml(prefix,idx,side,"__STOP_INDEX__","AT","")+"</template></div></div>";
  }
  function renumberStopEditors(rel){
    if(!rel)return;
    rel.querySelectorAll(".w-spot-stop-editor").forEach(function(editor){
      const side=editor.dataset.stopSide==="recipient"?"recipient":"sender";
      editor.querySelectorAll(".js-spot-stop").forEach(function(row,stopIdx){row.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]"),"["+side+"_stops]["+stopIdx+"]");}});});
      const tpl=editor.querySelector(".js-spot-stop-template"); if(tpl){tpl.innerHTML=tpl.innerHTML.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]","g"),"["+side+"_stops][__STOP_INDEX__]");}
    });
  }
  function bindStopEditors(rel,prefix,idx){
    if(!rel)return;
    ["sender","recipient"].forEach(function(side){
      if(!rel.querySelector('.w-spot-stop-editor[data-stop-side="'+side+'"]')){
        const country=rel.querySelector('[name="'+prefix+'['+idx+']['+side+'_country]"]');
        const zip=rel.querySelector('[name="'+prefix+'['+idx+']['+side+'_zip]"]');
        const grid=(country||zip)&&((country||zip).closest("[uk-grid]"));
        if(grid){
          const holder=document.createElement("div"); holder.innerHTML=stopEditorHtml(prefix,idx,side,country?country.value:"AT",zip?zip.value:"");
          const node=holder.firstElementChild;
          const senderHolder=grid.querySelector('.w-spot-stop-editor[data-stop-side="sender"]')?.closest('.uk-width-1-1');
          if(side==="recipient"&&senderHolder){senderHolder.insertAdjacentElement("afterend",node);}else{grid.insertBefore(node,grid.firstChild);}
          if(country&&country.parentElement)country.parentElement.remove(); if(zip&&zip.parentElement)zip.parentElement.remove();
        }
      }
    });
    rel.querySelectorAll(".w-spot-stop-editor").forEach(function(editor){
      const load=editor.querySelector(".js-spot-load-customer-address"); if(load&&customerAddressClosed){load.disabled=true;load.title="Im aktuellen Mandanten noch nicht freigegeben";load.querySelector("[uk-icon]")?.setAttribute("uk-icon","lock");} else if(load)load.onclick=function(){loadCustomerAddress(load);};
      const add=editor.querySelector(".js-spot-stop-add"); if(add)add.onclick=function(){const body=editor.querySelector(".js-spot-stops"),tpl=editor.querySelector(".js-spot-stop-template"); if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,String(body.querySelectorAll(".js-spot-stop").length))); hydrateSpotOptions(body.lastElementChild); renumberStopEditors(rel); bindStopEditors(rel,prefix,Number(rel.dataset.relIndex||idx)); if(window.UIkit&&window.UIkit.update)window.UIkit.update(body);}};
      editor.querySelectorAll(".js-spot-stop-remove").forEach(function(btn){btn.onclick=function(){const body=editor.querySelector(".js-spot-stops"),row=btn.closest(".js-spot-stop"),rows=body?[...body.querySelectorAll(".js-spot-stop")]:[]; if(rows.length>1&&row){row.remove();}else if(row){row.querySelectorAll("input").forEach(i=>i.value="");row.querySelectorAll("select").forEach(s=>s.value="AT");}renumberStopEditors(rel);};});
    });
    renumberStopEditors(rel);
  }
  function renumberLtlRelation(rel,idx){
    if(!rel)return; rel.dataset.relIndex=String(idx);
    const title=rel.querySelector(".js-spot-relation-title"); if(title)title.textContent="Relation "+(idx+1);
    rel.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/spot_ltl_relations\[[^\]]+\]/,"spot_ltl_relations["+idx+"]");}});
    rel.querySelectorAll(".js-ltl-position").forEach(function(row,posIdx){row.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/\[positions\]\[[^\]]+\]/,"[positions]["+posIdx+"]");}});});
    rel.querySelectorAll(".js-spot-stop-template").forEach(function(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_ltl_relations\[[^\]]+\]/g,"spot_ltl_relations["+idx+"]");});
    renumberStopEditors(rel);
  }
  function renumberAllLtl(){if(!ltlWrap)return; ltlWrap.querySelectorAll(".js-spot-ltl-relation").forEach(renumberLtlRelation); updateEmptyStates();}
  function renumberFtlRelation(rel,idx){if(!rel)return; rel.dataset.relIndex=String(idx); const title=rel.querySelector(".js-spot-relation-title"); if(title)title.textContent="Relation "+(idx+1); rel.querySelectorAll("input,select,textarea").forEach(function(el){if(el.name){el.name=el.name.replace(/spot_ftl_relations\[[^\]]+\]/,"spot_ftl_relations["+idx+"]");}}); rel.querySelectorAll(".js-spot-stop-template").forEach(function(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_ftl_relations\[[^\]]+\]/g,"spot_ftl_relations["+idx+"]");}); renumberStopEditors(rel); window.WenzelFtlPositions.renumber(rel);}
  function renumberAllFtl(){if(!ftlWrap)return; ftlWrap.querySelectorAll(".js-spot-ftl-relation").forEach(renumberFtlRelation); updateEmptyStates();}
  function cloneRelationCard(rel){
    const copy=rel.cloneNode(true);
    const sourceFields=[...rel.querySelectorAll("input,select,textarea")];
    const copyFields=[...copy.querySelectorAll("input,select,textarea")];
    sourceFields.forEach(function(source,index){const target=copyFields[index];if(!target)return;if(source.type==="checkbox"||source.type==="radio")target.checked=source.checked;else target.value=source.value;});
    copy.querySelectorAll(".w-country-combobox").forEach(function(wrapper){const select=wrapper.querySelector("select");if(!select)return;delete select.dataset.countryEnhanced;select.classList.remove("w-country-original-select");wrapper.replaceWith(select);});
    rel.insertAdjacentElement("afterend",copy);
    hydrateSpotOptions(copy);
    if(window.UIkit&&window.UIkit.update)window.UIkit.update(copy);
    return copy;
  }
  function duplicateLtlRelation(rel){const copy=cloneRelationCard(rel);renumberAllLtl();bindLtl(copy);updateLtlRelationPrice(copy);updateLtlRelationWeight(copy);}

  function duplicateFtlRelation(rel){const copy=cloneRelationCard(rel);renumberAllFtl();bindFtl(copy);}

  function spotNumber(value){const normalized=String(value||"").trim().replace(/\s/g,"").replace(/\.(?=\d{3}(?:\D|$))/g,"").replace(",","."); const number=parseFloat(normalized); return Number.isFinite(number)?number:0;}
  function spotPriceValue(value){if(!Number.isFinite(value))return ""; return value.toFixed(6).replace(/0+$/,"").replace(/\.$/,"").replace(".",",");}
  function ensureLtlPriceBox(rel){
    if(!rel)return;
    const tableWrap=rel.querySelector(".w-ltl-positions"); if(!tableWrap)return;
    const idx=rel.dataset.relIndex||"0";
    if(!rel.querySelector(".js-ltl-price-box")){
      const box=document.createElement("div"); box.className="w-soft uk-margin-small-top js-ltl-price-box"; box.style.cssText="padding:14px;border-radius:12px";
      box.innerHTML='<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Preiseingabe</label><select class="uk-select js-ltl-price-mode" name="spot_ltl_relations['+idx+'][price_mode]"><option value="positions">Preise je Position</option><option value="total">Gesamtpreis der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtpreis der Relation</label><input class="uk-input uk-text-right js-ltl-total-price" name="spot_ltl_relations['+idx+'][total_price]" placeholder="0,00"></div><div class="uk-width-1-3@m"><label>Mautkosten (EUR)</label><input class="uk-input uk-text-right js-ltl-toll" name="spot_ltl_relations['+idx+'][toll]" placeholder="0,00"></div><div class="uk-width-1-3@m uk-margin-auto-left"><label><input class="uk-checkbox js-ltl-toll-extra" type="checkbox" name="spot_ltl_relations['+idx+'][toll_extra]" value="1"> Maut extra ausweisen</label><div class="w-small w-muted">Eigene Zeile „zzgl. Mautkosten“ im PDF, nicht im Gesamtpreis enthalten.</div></div><div class="uk-width-1-1"><div class="w-small w-muted js-ltl-price-summary">Der Gesamtpreis wird nach der Anzahl der Paletten/Lademittel gewichtet.</div></div></div>';
      rel.insertBefore(box,tableWrap);
    }
    if(!rel.querySelector(".js-ltl-weight-box")){
      const weightBox=document.createElement("div"); weightBox.className="w-soft uk-margin-small-top js-ltl-weight-box"; weightBox.style.cssText="padding:14px;border-radius:12px";
      weightBox.innerHTML='<div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-1-3@m"><label>Gewichtseingabe</label><select class="uk-select js-ltl-weight-mode" name="spot_ltl_relations['+idx+'][weight_mode]"><option value="positions">Gewicht je Position</option><option value="total">Gesamtgewicht der Relation</option></select></div><div class="uk-width-1-3@m"><label>Gesamtgewicht der Relation (kg)</label><input class="uk-input uk-text-right js-ltl-total-weight" name="spot_ltl_relations['+idx+'][total_weight_kg]" placeholder="0,00"></div><div class="uk-width-1-3@m"><div class="w-small w-muted js-ltl-weight-summary">Das Gesamtgewicht wird proportional nach der Anzahl verteilt.</div></div></div>';
      rel.insertBefore(weightBox,tableWrap);
    }
    const priceHead=rel.querySelector(".js-ltl-positions")?.closest("table")?.querySelector("thead th:nth-last-child(2)"); if(priceHead)priceHead.textContent="Preis";
    if(window.UIkit&&window.UIkit.update)window.UIkit.update(rel);
  }
  function updateLtlRelationPrice(rel){window.WenzelLtlPricing.update(rel,spotNumber,spotPriceValue);}
  function updateLtlRelationWeight(rel){
    if(!rel)return; const mode=rel.querySelector(".js-ltl-weight-mode"); const totalInput=rel.querySelector(".js-ltl-total-weight"); const summary=rel.querySelector(".js-ltl-weight-summary");
    const rows=[...rel.querySelectorAll(".js-ltl-position")]; let totalQuantity=0; rows.forEach(function(row){const q=row.querySelector('[name*="[quantity]"]'); totalQuantity+=Math.max(spotNumber(q&&q.value),1);});
    const useTotal=mode&&mode.value==="total"; const total=spotNumber(totalInput&&totalInput.value); const perUnit=totalQuantity>0?total/totalQuantity:0;
    rows.forEach(function(row){const weight=row.querySelector('[name*="[weight_kg]"]'); const quantity=row.querySelector('[name*="[quantity]"]'); if(!weight)return; weight.readOnly=!!useTotal; if(useTotal)weight.value=total>0?spotPriceValue(perUnit*Math.max(spotNumber(quantity&&quantity.value),1)):"";});
    if(totalInput)totalInput.disabled=!useTotal;
    if(summary){summary.textContent=useTotal?("Gesamtmenge: "+spotPriceValue(totalQuantity)+" · Gewicht je Palette/Lademittel: "+(total>0?spotPriceValue(perUnit)+" kg":"—")):"Gewichte werden je Position erfasst.";}
  }
  function ensureLtlPalletExchange(rel){
    if(!rel||rel.querySelector('[name$="[pallet_exchange]"]'))return;
    const tailLift=rel.querySelector('[name$="[tail_lift]"]'); const tailLiftLabel=tailLift&&tailLift.closest("label"); if(!tailLiftLabel)return;
    const idx=rel.dataset.relIndex||"0"; const label=document.createElement("label");
    label.innerHTML='<input class="uk-checkbox" type="checkbox" name="spot_ltl_relations['+idx+'][pallet_exchange]" value="1"> Palettentausch';
    tailLiftLabel.insertAdjacentElement("afterend",label);
  }
  function bindPosition(row,rel){const priceUpTo=row.querySelector(".js-ltl-price-up-to"); if(priceUpTo)priceUpTo.onchange=function(){updateLtlRelationPrice(rel);}; const quantity=row.querySelector('[name*="[quantity]"]'); if(quantity)quantity.addEventListener("input",function(){updateLtlRelationPrice(rel);updateLtlRelationWeight(rel);}); const b=row.querySelector(".js-remove-ltl-position"); if(b)b.onclick=function(){const body=rel.querySelector(".js-ltl-positions"); const rows=body?[...body.querySelectorAll(".js-ltl-position")]:[]; if(rows.length>1){row.remove(); renumberLtlRelation(rel, Number(rel.dataset.relIndex||0));} else {row.querySelectorAll("input").forEach(function(i){if(i.type==="checkbox"){i.checked=false;}else{i.value=i.name.endsWith("[quantity]")?"1":"";}}); row.querySelectorAll("select").forEach(function(s){s.value=""; s.dispatchEvent(new Event("change",{bubbles:true}));});} updateLtlRelationPrice(rel); updateLtlRelationWeight(rel);};}
  function bindLtl(rel){
    if(!rel.querySelector(".js-relation-page-break")) {
      const template=document.getElementById("spotRelationPageBreakTemplate");
      if(template)rel.insertAdjacentHTML("beforeend",template.innerHTML.replace(/__REL__/g,String(Number(rel.dataset.relIndex||0))));
    }
    ensureLtlPalletExchange(rel);
    ensureLtlPriceBox(rel);
    bindStopEditors(rel,"spot_ltl_relations",Number(rel.dataset.relIndex||0));
    const priceMode=rel.querySelector(".js-ltl-price-mode"); if(priceMode)priceMode.addEventListener("change",function(){updateLtlRelationPrice(rel);});
    const totalPrice=rel.querySelector(".js-ltl-total-price"); if(totalPrice)totalPrice.addEventListener("input",function(){updateLtlRelationPrice(rel);});
    const weightMode=rel.querySelector(".js-ltl-weight-mode"); if(weightMode)weightMode.addEventListener("change",function(){updateLtlRelationWeight(rel);});
    const totalWeight=rel.querySelector(".js-ltl-total-weight"); if(totalWeight)totalWeight.addEventListener("input",function(){updateLtlRelationWeight(rel);});
    const removeRel=rel.querySelector(".js-remove-ltl-relation");
    if(removeRel)removeRel.onclick=function(){rel.remove(); renumberAllLtl();};
    const duplicateRel=rel.querySelector(".js-duplicate-ltl-relation");
    if(duplicateRel)duplicateRel.onclick=function(){duplicateLtlRelation(rel);};
    const add=rel.querySelector(".js-add-ltl-position");
    if(add)add.onclick=function(){const idx=rel.dataset.relIndex||0; const body=rel.querySelector(".js-ltl-positions"); if(!body)return; const i=body.querySelectorAll(".js-ltl-position").length; const tr=document.createElement("tr"); tr.className="js-ltl-position"; tr.innerHTML=document.getElementById("spotLtlPositionTemplate").content.querySelector("tr").innerHTML.replace(/__REL__/g,idx).replace(/__POS__/g,i); body.appendChild(tr); hydrateSpotOptions(tr); bindPosition(tr,rel); updateLtlRelationPrice(rel); updateLtlRelationWeight(rel);};
    rel.querySelectorAll(".js-ltl-position").forEach(function(row){bindPosition(row,rel);});
    updateLtlRelationPrice(rel);
    updateLtlRelationWeight(rel);
    window.WenzelLoadingImport.bind(rel,luOpts,function(){updateLtlRelationPrice(rel);updateLtlRelationWeight(rel);});
    window.WenzelRelationCollapse.bind(rel);
  }
  function bindFtl(rel){bindStopEditors(rel,"spot_ftl_relations",Number(rel.dataset.relIndex||0)); window.WenzelFtlPositions.bind(rel); const duplicate=rel.querySelector(".js-duplicate-ftl-relation"); if(duplicate)duplicate.onclick=function(){duplicateFtlRelation(rel);}; const b=rel.querySelector(".js-remove-ftl-relation"); if(b)b.onclick=function(){rel.remove(); renumberAllFtl();}; window.WenzelRelationCollapse.bind(rel);}
  document.querySelectorAll(".js-spot-ltl-relation").forEach(bindLtl);
  document.querySelectorAll(".js-spot-ftl-relation").forEach(bindFtl);
  updateEmptyStates();
  const addRel=document.getElementById("addSpotLtlRelation");
  if(addRel)addRel.onclick=function(){if(!ltlWrap)return; const idx=ltlWrap.querySelectorAll(".js-spot-ltl-relation").length; const div=document.createElement("div"); div.className="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ltl-relation w-spot-relation-card"; div.dataset.relIndex=String(idx); div.innerHTML="<div class=\"w-spot-relation-head\"><div><div class=\"w-small w-muted\">Stückgut / Teilladung</div><h4 class=\"uk-margin-remove js-spot-relation-title\">Relation "+(idx+1)+"</h4></div><div class=\"w-actions\"><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-duplicate-ltl-relation\" aria-label=\"Relation duplizieren\" title=\"Relation duplizieren\"><span uk-icon=\"copy\" aria-hidden=\"true\"></span></button><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-remove-ltl-relation\" aria-label=\"Relation entfernen\" title=\"Relation entfernen\"><span uk-icon=\"trash\" aria-hidden=\"true\"></span></button></div></div><div class=\"uk-grid-small uk-margin-small-top\" uk-grid><div class=\"uk-width-1-5@m\"><label>Art</label><select class=\"uk-select\" name=\"spot_ltl_relations["+idx+"][spot_type]\" required aria-label=\"Art\"><option value=\"\" selected>Bitte wählen</option><option value=\"ltl\">Teilladung</option><option value=\"piecegut\">Stückgut</option></select></div><div class=\"uk-width-1-5@m\"><label>Absenderland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ltl_relations["+idx+"][sender_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-5@m\"><label>Absender PLZ</label><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][sender_zip]\" placeholder=\"PLZ\"></div><div class=\"uk-width-1-5@m\"><label>Empfängerland</label><select class=\"uk-select js-country-select\" data-country-select=\"1\" name=\"spot_ltl_relations["+idx+"][recipient_country]\">"+countryOpts+"</select></div><div class=\"uk-width-1-5@m\"><label>Empfänger PLZ</label><input class=\"uk-input\" name=\"spot_ltl_relations["+idx+"][recipient_zip]\" placeholder=\"PLZ\"></div><div class=\"uk-width-1-1\"><div class=\"uk-grid-small uk-child-width-auto uk-flex-middle\" uk-grid><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][adr]\" value=\"1\"> ADR</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][b2c]\" value=\"1\"> B2C</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][aviso]\" value=\"1\"> Aviso</label><label><input class=\"uk-checkbox\" type=\"checkbox\" name=\"spot_ltl_relations["+idx+"][tail_lift]\" value=\"1\"> Ladebordwand</label></div></div></div><div class=\"w-ltl-positions uk-margin-small-top\"><table class=\"uk-table uk-table-small uk-table-divider\"><thead><tr><th>Anzahl</th><th>Lademittel</th><th>Abmessungen</th><th>Höhe</th><th>Gewicht</th><th>Beschreibung</th><th>Positionspreis</th><th></th></tr></thead><tbody class=\"js-ltl-positions\"></tbody></table></div><button type=\"button\" class=\"uk-button uk-button-default uk-button-small js-add-ltl-position\"><span uk-icon=\"plus\"></span> Position hinzufügen</button>"; div.querySelector(".js-ltl-positions").innerHTML=document.getElementById("spotLtlPositionTemplate").innerHTML.replace(/__REL__/g,idx).replace(/__POS__/g,"0"); ltlWrap.appendChild(div); hydrateSpotOptions(div); if(window.UIkit&&window.UIkit.update){window.UIkit.update(div);} bindLtl(div); renumberAllLtl();};
  const addFtl=document.getElementById("addSpotFtlRelation");
  if(addFtl)addFtl.onclick=function(){if(!ftlWrap)return; const template=document.getElementById("spotFtlRelationTemplate"); const div=template.content.firstElementChild.cloneNode(true); ftlWrap.appendChild(div); renumberAllFtl(); hydrateSpotOptions(div); bindFtl(div); if(window.UIkit&&window.UIkit.update){window.UIkit.update(div);}};
  document.addEventListener("click",function(ev){if(!ev.target.closest(".js-spot-address-choice-menu")&&!ev.target.closest(".js-spot-load-customer-address")){closeAddressMenus();}});
})();</script>
HTML;
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card uk-margin-top" style="border-left:4px solid #111429"><div class="w-actionbar uk-margin-remove">';
        $spotTakeoverHint = 'Saubere Tagespreis-Logik. In diesem Baustein gibt es nur Direktwerte und die Übernahme aus beantworteten Schnell-Preisanfragen. Dadurch bleibt der Dispo-Workflow getrennt vom Angebot, während die Ergebniswerte einfach in Frachtkosten SPOT übernommen werden.';
        echo '<div><div class="uk-flex uk-flex-middle"><h3 class="w-section-title uk-margin-remove">Werte aus Schnell-Preisanfrage übernehmen</h3><span class="uk-margin-small-left" data-spot-takeover-info role="img" tabindex="0" aria-label="Hinweis zur Tagespreis-Übernahme" title="'.e($spotTakeoverHint).'" uk-icon="info" uk-tooltip></span></div><p class="w-card-subtitle uk-margin-small-top">Über „Preisanfrage anfragen“ und „Preisanfrage laden“ in der Aktionsfläche können Sie eine Anfrage vorbereiten oder bestehende Werte übernehmen.</p></div>';
        echo '</div><div class="w-soft uk-margin-small-top" style="padding:12px 14px;border-radius:14px"><div class="w-small w-muted">Die Übernahme bringt Transportdaten, Positionen, vorhandene Positionspreise und – falls vorhanden – den Bearbeiter der Preisantwort in diesen Baustein. Bei manueller Preiseingabe kann optional ein zuständiger Disponent hinterlegt werden.</div></div>';
        echo '<div class="uk-grid-small uk-margin-top" uk-grid><div class="uk-width-1-2@m"><label><strong>Disponent suchen</strong></label><input class="uk-input" type="search" id="spotDispatcherSearch" autocomplete="off" placeholder="Name oder E-Mail durchsuchen"'.(!empty($spotDispatcherClosed) ? ' disabled' : '').'></div><div class="uk-width-1-2@m"><label><strong>Zuständiger Disponent (optional)</strong></label><select class="uk-select" id="spotDispatcherSelect" name="spot_dispatcher_user_id"'.(!empty($spotDispatcherClosed) ? ' disabled title="Im aktuellen Mandanten noch nicht freigegeben"' : '').'><option value="">Kein Disponent ausgewählt</option>';
        foreach (\App\Services\PersonNameService::forList($spotDispatcherUsers) as $dispatcherUser) {
            $dispatcherUserId = (int)($dispatcherUser['id'] ?? 0);
            $dispatcherName = trim((string)($dispatcherUser['name'] ?? ''));
            $dispatcherEmail = trim((string)($dispatcherUser['email'] ?? ''));
            $dispatcherLabel = $dispatcherName !== '' ? $dispatcherName : $dispatcherEmail;
            if ($dispatcherEmail !== '' && strcasecmp($dispatcherEmail, $dispatcherLabel) !== 0) { $dispatcherLabel .= ' · '.$dispatcherEmail; }
            echo '<option value="'.$dispatcherUserId.'"'.selected($selectedSpotDispatcherUserId, $dispatcherUserId).'>'.e($dispatcherLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted">'.($spotDispatcherSource === 'price_request' && $spotPriceRequestId > 0 ? 'Automatisch aus Schnell-Preisanfrage #'.$spotPriceRequestId.' übernommen. Die Auswahl kann entfernt werden.' : 'Die Auswahl ist optional.').'</div></div></div>';
        if (!empty($spotDispatcherClosed)) { echo '<div class="w-small w-muted uk-margin-small-top"><span uk-icon="icon: lock; ratio: 0.8"></span> Disponentenauswahl: Im aktuellen Mandanten noch nicht freigegeben.</div>'; } elseif (!$spotDispatcherUsers) { echo '<div class="uk-alert-warning uk-margin-small-top" uk-alert>Keine aktiven Benutzer mit der Rolle Disponent gefunden. Bitte zuerst die Benutzerrolle pflegen.</div>'; }
        echo '</div></div>';
        echo '<script>(function(){document.querySelectorAll(".js-spot-search-popup").forEach(function(a){a.addEventListener("click",function(ev){ev.preventDefault();var w=window.open(a.href,"wenzel_spot_request_search","width=1180,height=820,menubar=no,toolbar=no,location=no,status=no,scrollbars=yes,resizable=yes"); if(w){w.focus();}else{window.open(a.href,"_blank");}});});var input=document.getElementById("spotDispatcherSearch"),select=document.getElementById("spotDispatcherSelect");if(input&&select){var options=[].slice.call(select.options,1);function norm(value){return String(value||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\\u0300-\\u036f]/g,"");}input.addEventListener("input",function(){var query=norm(input.value).trim();options.forEach(function(option){option.hidden=!!query&&norm(option.textContent).indexOf(query)===-1&&!option.selected;});});}})();</script>';
    } elseif ($editorKind === 'logistics_group' && \App\Services\OfferServiceGroupPolicy::isGroup($block)) {
        echo '<div class="uk-width-1-1"><p>Die Bausteine dieser Leistungsgruppe werden in der Angebotsübersicht zugeordnet und gereiht. Die zugehörigen Offert- und Übernahmebedingungen stehen am Angebotsende.</p></div>';
        echo '<input type="hidden" name="content" value="'.e((string)($block['content']??'')).'"><input type="hidden" name="post_content" value="'.e((string)($blockData['post_content']??'')).'">';
    } elseif ($editorKind === 'logistics_group') {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Logistik-Leistungen</strong><br>Dieser Überbaustein fasst vorhandene Bausteine dieses Angebots zusammen. Die Inhalte bleiben in den Originalbausteinen bearbeitbar; hier wird nur die Zuordnung für die gemeinsame PDF-Ausgabe gesteuert.</div></div>';
        $selectedFreightType = \App\Services\OfferLogisticsContextService::freightTypeFromParent(
            $block,
            \App\Services\OfferLogisticsContextService::blocksForOffer((int)$offerId)
        );
        echo '<div class="uk-width-1-1"><label>Frachtart / Leistungstyp</label><select class="uk-select" name="freight_type">';
        foreach (\App\Services\OfferLogisticsContextService::freightTypeOptions(true) as $freightTypeCode => $freightTypeLabel) {
            echo '<option value="'.e($freightTypeCode).'"'.selected($selectedFreightType, $freightTypeCode).'>'.e($freightTypeLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted">Steuert die zentral angebotenen Laufzeiten und Zusatzleistungen. „Allgemeine Logistik“ zeigt alle Kategorien; „Lager“ eignet sich für einen eigenen Baustein Logistik-Leistungen.</div></div>';
        $selectedChildIds = [];
        foreach ((array)($blockData['logistics_child_ids'] ?? []) as $cid) { $cid=(int)$cid; if ($cid>0) { $selectedChildIds[$cid]=true; } }
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body"><h3 class="w-section-title uk-margin-remove">Zugeordnete bestehende Bausteine</h3><p class="w-card-subtitle uk-margin-small-top">Wähle die bestehenden Subbausteine aus. Angezeigt werden automatisch alle Bausteine, deren Strukturzuordnung laut Angebotsstruktur dem Logistik-Überbaustein untergeordnet ist. Dazu gehört auch die Lagerlogistik; kundenspezifische Zahlungsbedingungen werden direkt in die Offert- und Übernahmebedingungen eingebettet.</p>';
        if (!$eligibleLogisticsBlocks) {
            echo '<div class="w-empty">Noch keine zuordenbaren Bausteine vorhanden. Bitte zuerst einen Baustein anlegen, dessen Strukturzuordnung unter dem Logistik-Überbaustein liegt, z. B. Destinationen, Frachtkosten, Laufzeiten, Zusatzleistungen oder Lagerlogistik.</div>';
        } else {
            echo '<div class="uk-grid-small" uk-grid>';
            foreach ($eligibleLogisticsBlocks as $candidate) {
                $cid = (int)$candidate['id'];
                $label = trim((string)($candidate['library_name'] ?? $candidate['block_code'] ?? 'Baustein'));
                $title = trim((string)($candidate['title'] ?? ''));
                $number = trim((string)($candidate['display_number'] ?? ''));
                $type = \App\Services\OfferLogisticsContextService::childTypeLabel($candidate);
                $explicitParentId = (int)($candidate['structure_parent_id'] ?? 0);
                $hasExplicitSelection = !empty($blockData['logistics_child_ids_touched']);
                $isDefaultPaymentTerms = \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($candidate);
                if ($explicitParentId > 0) {
                    $checked = $explicitParentId === (int)$blockInstanceId;
                } else {
                    $checked = $hasExplicitSelection ? !empty($selectedChildIds[$cid]) : $isDefaultPaymentTerms;
                }
                $assignmentHint = '';
                if ($explicitParentId > 0 && $explicitParentId !== (int)$blockInstanceId) {
                    $assignmentHint = '<br><span class="uk-text-warning">Derzeit einem anderen Logistik-Baustein zugeordnet – Auswahl verschiebt den Baustein hierher.</span>';
                }
                echo '<div class="uk-width-1-2@m"><label class="uk-card uk-card-default uk-card-body" style="display:block;padding:12px 14px;cursor:pointer;border-left:4px solid #82BC21;"><input class="uk-checkbox" type="checkbox" name="logistics_child_ids[]" value="'.$cid.'"'.($checked?' checked':'').'> <strong>'.e($type).'</strong><div class="w-small w-muted">'.e(($number!==''?$number.' · ':'').$label).($title!==''?'<br>'.e($title):'').$assignmentHint.'</div></label></div>';
            }
            echo '</div><div class="w-small w-muted uk-margin-small-top">Hinweis: Alle zuordenbaren Subbausteine bleiben sichtbar. Wird ein bereits anderswo zugeordneter Baustein hier ausgewählt, wird er beim Speichern verbindlich zu diesem Logistik-Baustein verschoben.</div>';
        }
        echo '</div></div></div>';
        echo '<input type="hidden" name="logistics_child_ids_marker" value="1">';
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'contact_group') {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Kontakt</strong><br>Dieser Gesamtbaustein fasst vorhandene Kontaktbausteine dieses Angebots zusammen. Die Inhalte bleiben in Unternehmen, Ansprechpartner und Auftragskontakt administrierbar; hier steuerst du die gemeinsame PDF-Ausgabe mit x.1, x.2, x.3.</div></div>';
        $selectedChildIds = [];
        foreach ((array)($blockData['contact_child_ids'] ?? []) as $cid) { $cid=(int)$cid; if ($cid>0) { $selectedChildIds[$cid]=true; } }
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-body"><h3 class="w-section-title uk-margin-remove">Zugeordnete bestehende Kontaktbausteine</h3><p class="w-card-subtitle uk-margin-small-top">Wähle die bereits im Angebot vorhandenen Kontaktbausteine aus, die im PDF unter <strong>Kontakt</strong> erscheinen sollen.</p>';
        if (!$eligibleContactBlocks) {
            echo '<div class="w-empty">Noch keine zuordenbaren Kontaktbausteine vorhanden. Bitte zuerst Unternehmen, Ansprechpartner oder Auftragskontakt zum Angebot hinzufügen.</div>';
        } else {
            echo '<div class="uk-grid-small" uk-grid>';
            foreach ($eligibleContactBlocks as $candidate) {
                $cid = (int)$candidate['id'];
                $label = trim((string)($candidate['library_name'] ?? $candidate['block_code'] ?? 'Baustein'));
                $title = trim((string)($candidate['title'] ?? ''));
                $number = trim((string)($candidate['display_number'] ?? ''));
                $type = \App\Services\OfferContactBlockService::isCompany($candidate) ? 'Unternehmen' : (\App\Services\OfferContactBlockService::isPersons($candidate) ? 'Ansprechpartner' : 'Auftragskontakt');
                $hasExplicitSelection = !empty($blockData['contact_child_ids_touched']);
                $checked = $hasExplicitSelection ? !empty($selectedChildIds[$cid]) : true;
                echo '<div class="uk-width-1-2@m"><label class="uk-card uk-card-default uk-card-body" style="display:block;padding:12px 14px;cursor:pointer;border-left:4px solid #82BC21;"><input class="uk-checkbox" type="checkbox" name="contact_child_ids[]" value="'.$cid.'"'.($checked?' checked':'').'> <strong>'.e($type).'</strong><div class="w-small w-muted">'.e(($number!==''?$number.' · ':'').$label).($title!==''?'<br>'.e($title):'').'</div></label></div>';
            }
            echo '</div><div class="w-small w-muted uk-margin-small-top">Hinweis: Bereits in einem anderen Kontakt-Gesamtbaustein zugeordnete Subbausteine werden hier nicht mehr angezeigt. Vor der ersten Speicherung sind alle noch freien passenden Bausteine vorausgewählt.</div>';
        }
        echo '</div></div></div>';
        echo '<input type="hidden" name="contact_child_ids_marker" value="1">';
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'contact_placeholder') {
        $placeholderSource = \App\Services\OfferContactBlockService::placeholderSource($block, $blockData);
        $placeholderTitle = $placeholderSource === 'contact_persons' ? 'Ansprechpartner-Platzhalter' : ($placeholderSource === 'booking_contact' ? 'Auftragskontakt / Editorial Operations' : 'Kontakt-Platzhalter');
        $placeholderText = $placeholderSource === 'contact_persons'
            ? 'Die Ansprechpartner werden in den Grunddaten des Angebots gewählt. Auch der PDF-Andruck wird dort für das gesamte Angebot festgelegt.'
            : ($placeholderSource === 'booking_contact'
                ? 'Kontaktdaten kommen zentral aus den Einstellungen. Headline, Hinweistext und Zusatzhinweis sind hier im Baustein wartbar.'
                : 'Dieser Baustein ist bewusst gesperrt. Der Inhalt wird aus zentral administrierten Kontaktdaten erzeugt.');
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>'.e($placeholderTitle).'</strong><br>'.e($placeholderText).'</div></div>';
        if ($placeholderSource === 'contact_persons') {
            echo '<div class="uk-width-1-1"><a class="uk-button uk-button-default" href="/system/offers/edit?id='.(int)$offerId.'#offer-contact-pdf"><span uk-icon="users"></span> PDF-Andruck in den Angebotsgrunddaten einstellen</a></div>';
        }
        if ($placeholderSource === 'booking_contact') {
            echo '<div class="uk-width-1-1"><label>Headline / Editorial-Titel</label><input class="uk-input" name="booking_headline" value="'.e((string)($blockData['booking_headline'] ?? '')).'" placeholder="z.B. Auftragsabwicklung"><div class="w-small w-muted">Große typografische Headline der Auftragssektion.</div></div>';
            echo '<div class="uk-width-1-1"><label>Hinweistext</label><textarea class="uk-textarea" rows="4" name="booking_intro_text" placeholder="Kurzer, klarer Hinweis für Aufträge, Abrufe und Sendungsanmeldungen.">'.e((string)($blockData['booking_intro_text'] ?? '')).'</textarea></div>';
            echo '<div class="uk-width-1-1"><label>Zusatzhinweis / Fußtext</label><textarea class="uk-textarea" rows="3" name="booking_footer_text" placeholder="Optionaler, leiser Zusatzhinweis.">'.e((string)($blockData['booking_footer_text'] ?? '')).'</textarea></div>';
        }
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($isCoverCustomerBlock) {
        $coverPreviewOffer = (array)($coverCustomerPreview['offer'] ?? []);
        $coverPreviewLines = (array)($coverCustomerPreview['customer_lines'] ?? []);
        $coverPreviewAddress = trim((string)($coverCustomerPreview['address'] ?? ''));
        $coverPreviewEmail = trim((string)(($coverCustomerPreview['contact_email'] ?? '') ?: ($coverCustomerPreview['customer_email'] ?? '')));
        if (!empty($coverCustomerPreview['error']) || !$coverPreviewOffer) {
            echo '<div class="uk-width-1-1"><div class="uk-alert-danger" uk-alert>'.e((string)($coverCustomerPreview['error'] ?? 'Für dieses Angebot konnten keine Kundenstammdaten geladen werden.')).'</div></div>';
        } else {
            echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default w-card"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-section-title uk-margin-remove">Vorschau der geladenen Stammdaten</h3><div class="w-small w-muted uk-margin-small-top">Entspricht den dynamischen Kundendaten des Angebotsdeckblatts.</div></div><a class="uk-button uk-button-default uk-button-small" href="/system/customers/edit?id='.(int)$offerCustomerIdForBlock.'"><span uk-icon="pencil"></span> Kundenstamm bearbeiten</a></div></div><div class="uk-card-body">';
            echo '<dl class="uk-description-list">';
            echo '<dt>Unternehmen und Ansprechpartner</dt><dd>'.($coverPreviewLines ? implode('<br>', array_map(static fn($line): string => e((string)$line), $coverPreviewLines)) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Adresse</dt><dd>'.($coverPreviewAddress !== '' ? e($coverPreviewAddress) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>E-Mail</dt><dd>'.($coverPreviewEmail !== '' ? e($coverPreviewEmail) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Projekt</dt><dd>'.(trim((string)($coverPreviewOffer['project_name'] ?? '')) !== '' ? e((string)$coverPreviewOffer['project_name']) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Angebotsdatum</dt><dd>'.(!empty($coverPreviewOffer['offer_date']) ? e(date('d.m.Y', strtotime((string)$coverPreviewOffer['offer_date']))) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Gültig bis</dt><dd>'.(!empty($coverPreviewOffer['valid_until']) ? e(date('d.m.Y', strtotime((string)$coverPreviewOffer['valid_until']))) : '<span class="w-muted">—</span>').'</dd>';
            echo '<dt>Kundenlogo</dt><dd>'.(!empty($coverCustomerPreview['has_logo']) ? '<span class="uk-label uk-label-success">vorhanden</span>' : '<span class="w-muted">nicht hinterlegt</span>').'</dd>';
            echo '</dl></div></div></div>';
        }
        echo '<input type="hidden" name="content" value="'.e((string)($block['content'] ?? '')).'">';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Dynamischer Systeminhalt</strong><br>Die Zahlungsbedingungen werden aus dem Kundenstamm ermittelt und über die Variable <code>'.e(\App\Services\OfferPaymentTermsService::customerPaymentTermsVariable()).'</code> innerhalb der Offert- und Übernahmebedingungen ausgegeben. Dieser Systembaustein erscheint nicht eigenständig im PDF.</div></div>';
        echo '<div class="uk-width-1-1"><label>Inhaltsvariable</label><textarea class="uk-textarea" rows="2" name="content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').' readonly>'.e(\App\Services\OfferPaymentTermsService::customerPaymentTermsVariable()).'</textarea><div class="w-small w-muted">Die Variable wird in den Offertbedingungen durch die aktuell gültigen Kundenwerte ersetzt.</div></div>';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind === 'interleaf') {
        echo '<div class="uk-width-1-1"><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Zwischenblatt</h3></div></header><div class="wc-section__body"><div class="wc-form-grid">';
        echo '<div class="wc-field wc-form-grid__full"><label for="blockTitle">Überschrift</label><input class="uk-input" id="blockTitle" name="title" value="'.e((string)($block['title'] ?? '')).'" placeholder="'.e((string)($block['library_name'] ?? '')).'"><div class="wc-field__help">Große Überschrift ohne Nummerierung. Ohne Eingabe gilt der Bausteinname.</div></div>';
        echo '<div class="wc-field wc-form-grid__full"><label for="blockContent">Text</label><textarea id="blockContent" class="uk-textarea js-offer-block-content" rows="8" name="content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($block['content'] ?? '')).'</textarea></div>';
        echo '</div></div></section></div>';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($isPlainTextEditor) {
        if (isset($swapFeeState)) { require __DIR__.'/swap-fees/form.php'; }
        echo '<div class="uk-width-1-1"'.($isLvsBlock ? ' data-lvs-standard'.($lvsProhibited ? ' hidden' : '') : '').'><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title"><label for="blockContent">Text / Inhalt</label></h3></div></header><div class="wc-section__body"><textarea id="blockContent" class="uk-textarea js-offer-block-content" rows="8" name="content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e($block['content']).'</textarea></div></section></div>';
        echo '<input type="hidden" name="post_content" value="'.e((string)($blockData['post_content'] ?? '')).'">';
    } elseif ($editorKind !== 'sea_freight') {
        $introLabel = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block) ? 'Einleittext vor der Treibstoffzuschlags-Tabelle' : 'Einleittext';
        echo '<div class="uk-width-1-1" data-priority-step="2"'.($isSvsBlock ? ' data-svs-standard'.($svsProhibited ? ' hidden' : '') : '').($isLvsBlock ? ' data-lvs-standard'.($lvsProhibited ? ' hidden' : '') : '').'><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title"><label for="blockContent">'.e($introLabel).'</label></h3></div></header><div class="wc-section__body"><textarea id="blockContent" class="uk-textarea js-offer-block-content" rows="5" name="content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e($block['content']).'</textarea></div></section></div>';
        $deferStructuredPostContent = true;
    }
    if ($editorKind === 'scale') {
        $scaleRowsForEdit = $blockData['scale_rows'] ?? [];
        // v221: Bearbeitungsmaske zeigt nur echte Instanzdaten. Keine automatische
        // Anzeige der zentralen Treibstofftabelle, sonst wirkt ein leerer Baustein gefüllt.
        $scaleHelp = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)
            ? 'Treibstoffzuschläge werden als Staffelwerte gepflegt. Spalten mit <code>|</code> trennen: Dieselpreis-Bereich | Zuschlag | Hinweis/Gültigkeit.'
            : 'Eine Zeile je Staffel. Spalten mit <code>|</code> trennen: Bezeichnung | Wert | Hinweis.';
        $scaleHeadersForEdit = \App\Services\OfferBlockDataService::scaleHeadersForOutput($blockData, $block);
        if ($isSvsBlock || $isLvsBlock || \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
            require __DIR__.'/insurance-import.php';
        } else {
        echo '<div class="uk-width-1-1"'.($isSvsBlock ? ' data-svs-standard'.($svsProhibited ? ' hidden' : '') : '').($isLvsBlock ? ' data-lvs-standard'.($lvsProhibited ? ' hidden' : '') : '').'><label>Überschriften der Staffel-Tabelle</label><input class="uk-input" name="scale_headers_text" value="'.e(implode(' | ', $scaleHeadersForEdit)).'" placeholder="Staffel | Wert | Hinweis"><div class="w-small w-muted">Die Spaltenüberschriften gelten für diesen Angebotsbaustein und werden im PDF übernommen.</div></div>';
        echo '<div class="uk-width-1-1"'.($isSvsBlock ? ' data-svs-standard'.($svsProhibited ? ' hidden' : '') : '').($isLvsBlock ? ' data-lvs-standard'.($lvsProhibited ? ' hidden' : '') : '').'><label>Staffel-Zeilen</label><textarea class="uk-textarea" data-editorjs="off" rows="6" name="scale_rows_text" placeholder="z.B. Dieselpreis € 1,50 bis € 1,60 | 12,50 % | gültig ab ...">'.e(\App\Services\OfferBlockTextParser::rowsToText($scaleRowsForEdit)).'</textarea><div class="w-small w-muted">'.$scaleHelp.' Leer speichern bedeutet: keine Staffel im PDF.</div></div>';
        }
        if (\App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
            echo '<div class="uk-width-1-1"><div class="w-form-section" style="margin-top:10px;"><h3 class="w-section-title">Zusatzinfos Treibstoffzuschläge</h3><div class="uk-grid-small" uk-grid>';
            echo '<div class="uk-width-1-2@m"><label>Quelle / Link</label><input class="uk-input" name="source_url" value="'.e($blockData['source_url'] ?? '').'" placeholder="https://..."></div>';
            echo '<div class="uk-width-1-2@m"><label>Zeitpunkt der Preisanpassung</label><input class="uk-input" name="adjustment_timing" value="'.e($blockData['adjustment_timing'] ?? '').'" placeholder="z.B. monatlich gemäß Benzinpreismonitor"></div>';
            echo '<div class="uk-width-1-2@m"><label>Zusatzinfo 1</label><input class="uk-input" name="free_field_1" value="'.e($blockData['free_fields']['field_1'] ?? '').'"></div>';
            echo '<div class="uk-width-1-2@m"><label>Zusatzinfo 2</label><input class="uk-input" name="free_field_2" value="'.e($blockData['free_fields']['field_2'] ?? '').'"></div>';
            echo '<div class="uk-width-1-1"><div class="w-small w-muted">Diese Werte werden aus den Zusatz-Standardwerten der Bausteinvorlage übernommen und können pro Angebot überschrieben werden.</div></div>';
            echo '</div></div></div>';
        }
    }
    if ($editorKind === 'ftl_price_list') {
        require __DIR__.'/ftl-price-list/form.php';
    }
    if ($editorKind === 'table') {
        echo '<div class="uk-width-1-1"><label>Tabellen-Kopfzeile</label><input class="uk-input" name="table_headers_text" value="'.e(implode(' | ', $blockData['table_headers'] ?? [])).'" placeholder="Spalte 1 | Spalte 2 | Spalte 3"></div>';
        echo '<div class="uk-width-1-1"><label>Tabellen-Zeilen</label><textarea class="uk-textarea" data-editorjs="off" rows="7" name="table_rows_text" placeholder="Wert 1 | Wert 2 | Wert 3">'.e(\App\Services\OfferBlockTextParser::rowsToText($blockData['table_rows'] ?? [])).'</textarea><div class="w-small w-muted">Eine Zeile je Tabellenzeile. Spalten mit <code>|</code> trennen.</div></div>';
    }
    if ($editorKind === 'destination') {
        echo \App\Views\OfferDestinationRenderer::editorHtml($blockData, (int)$offerCustomerIdForBlock, $countryOptions);
    }
    if ($editorKind === 'warehouse_logistics') {
        echo \App\Views\OfferWarehouseRenderer::formHtml((isset($blockData['warehouse']) && is_array($blockData['warehouse'])) ? $blockData['warehouse'] : \App\Services\OfferWarehouseService::effectiveData($blockData));
    }
    if ($editorKind === 'intermodal_route') {
        if (!empty($intermodalError)) { echo '<div class="uk-width-1-1"><div class="uk-alert-danger" role="alert" data-intermodal-error>'.e($intermodalError).'</div></div>'; }
        echo \App\Services\IntermodalRenderer::formHtml($blockData['intermodal'] ?? $blockData, [], $countryOptions, isset($intermodalError) ? $_POST : [], [], '', $intermodalTerminals ?? [], (int)$offerCustomerIdForBlock, $intermodalEquipment ?? [], $intermodalIncludedCatalog ?? [], $intermodalRelationDefaults ?? [], $intermodalCatalogRelations ?? []);
    }
    if ($editorKind === 'sea_freight') {
        $seaEditorData = $blockData['sea_freight'] ?? $blockData;
        $seaEditorData = array_replace($seaEditorData, $seaFreightCatalogs ?? []);
        $seaCostDefinitions = \App\Services\SeaFreightOfferService::definitionsForBlockInstance($block);
        $seaEditorData['extra_definitions'] = $seaCostDefinitions;
        echo \App\Services\SeaFreightRenderer::formHtml($seaEditorData, $seaOfferValidUntil, $seaCostDefinitions, $seaCustomerAddresses ?? []);
        require __DIR__.'/sea-freight-additional-texts.php';
    }
    if ($editorKind === 'special_transport') {
        $specialTransportData = $specialTransportData ?? \App\Services\SpecialTransportOfferService::forBlock($block, $blockData);
        // Adresssuche: Adressen des Angebotskunden zuerst (Nutzerentscheidung 26.11.2026).
        $specialTransportCustomerId = (int)$offerCustomerIdForBlock;
        $specialTransportLibraryCatalog = \App\Services\SpecialTransportOfferService::catalogFromBlock($block);
        require __DIR__.'/special-transport/form.php';
    }
    if ($editorKind === 'service_options') {
        echo \App\Views\OfferServiceOptionsRenderer::optionsFormHtml($serviceOptionsForm);
    }
    if ($deferStructuredPostContent) {
        echo '<div class="uk-width-1-1" data-priority-step="4"'.($isSvsBlock ? ' data-svs-standard'.($svsProhibited ? ' hidden' : '') : '').($isLvsBlock ? ' data-lvs-standard'.($lvsProhibited ? ' hidden' : '') : '').'><section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title"><label for="blockPostContent">Ausleittext</label></h3></div></header><div class="wc-section__body"><textarea id="blockPostContent" class="uk-textarea" rows="5" name="post_content"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)($blockData['post_content'] ?? '')).'</textarea></div></section></div>';
    }
    echo '</div></div>';

    if ($editorKind === 'interleaf') {
        // Überschrift steht im Zwischenblatt-Bereich; Überschrift und Text werden im PDF immer zentriert.
        echo '<input type="hidden" name="text_align" value="center">';
    } else {
    echo '<details class="wc-accordion" data-block-details="advanced-settings"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="settings" aria-hidden="true"></span><span class="wc-accordion__title">Weitere Einstellungen</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label for="blockTitle">Bausteintitel</label><input class="uk-input" id="blockTitle" name="title" value="'.e($block['title']).'" placeholder="z.B. Frachtmatrix Österreich 2026"><div class="w-small w-muted">Erscheint unter der Bausteinbezeichnung in der Angebotsübersicht und wird für PDF/Inhaltsverzeichnis vorbereitet.</div></div>';
    echo '<div class="uk-width-1-2@m"><label for="blockTextAlign">PDF-Textausrichtung</label><select class="uk-select" id="blockTextAlign" name="text_align">';
    foreach (\App\Services\OfferTextAlignmentService::options() as $alignKey=>$alignLabel) { echo '<option value="'.e($alignKey).'"'.selected($currentAlign,$alignKey).'>'.e($alignLabel).'</option>'; }
    echo '</select><div class="w-small w-muted">Gilt für den gesamten freien Text dieses Bausteins.</div></div>';
    echo '</div></div></details>';
    }

    if (($block['block_code'] ?? '') === 'surcharge.svs' && $svsReady) {
        echo '<div data-svs-standard'.($svsProhibited ? ' hidden' : '').'>';
        echo '<div class="w-form-section"><h3 class="w-section-title">SVS-Preisstaffel</h3><p class="w-card-subtitle">Zentrale Staffel. Änderungen an der Staffel erfolgen unter SVS-Staffel.</p><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Warenwert</th><th>Preis pro Sendung</th><th>Hinweis</th></tr></thead><tbody>';
        foreach($svsRows as $sr) {
            $range = 'ab € '.number_format((float)$sr['goods_value_from'],2,',','.');
            if ($sr['goods_value_to'] !== null) $range = 'bis € '.number_format((float)$sr['goods_value_to'],2,',','.');
            echo '<tr><td>'.e($range).'</td><td>'.($sr['requires_request'] ? '<span class="uk-label w-badge-locked">auf Anfrage</span>' : '€ '.number_format((float)$sr['price_per_shipment'],2,',','.')).'</td><td>'.e($sr['note']).'</td></tr>';
        }
        echo '</tbody></table></div><div class="uk-margin-small-top">'.(\App\Http\TenantAreaBoundary::opens('/system/offers/svs-insurance') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/offers/svs-insurance">SVS-Staffel bearbeiten</a>' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> SVS-Staffel bearbeiten</button>').'</div></div></div>';
    }
    if ($isSvsBlock) {
        echo '<script src="/assets/admin/offer-svs-prohibited.js?v='.substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-svs-prohibited.js'), 0, 12).'"></script>';
    }
    if ($isLvsBlock) {
        echo '<script src="/assets/admin/offer-lvs-prohibited.js?v='.substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-lvs-prohibited.js'), 0, 12).'"></script>';
    }

    // Nutzerauftrag 12.11.2026: PDF-Icon ganz links vor dem Status (mobil neben der Auswahl) – speichert wie „Baustein speichern“ und öffnet danach das PDF.
    $blockPdfSubmit = 'name="save_action" value="save" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save\';}"';
    $blockPdfAllowed = !empty($offerPdfOpenAllowed);
    echo '<div class="w-block-save-dock" role="group" aria-label="Baustein bearbeiten"><div class="w-block-save-dock__info'.($blockPdfAllowed ? ' w-block-save-dock__info--pdf' : '').'">'.($blockPdfAllowed ? \App\Views\OfferSaveDockPdfAction::html((int)$offerId, isset($_GET['saved']), $blockPdfSubmit) : '').'<label for="blockEditStatus">Bearbeitungsstatus</label><select class="uk-select" id="blockEditStatus" name="edit_status"><option value="open"'.selected($block['edit_status'],'open').'>offen</option><option value="complete"'.selected($block['edit_status'],'complete').'>fertig</option><option value="skipped"'.selected($block['edit_status'],'skipped').'>übersprungen</option></select></div><div class="w-block-save-dock__actions">';
    // Save icon: Lucide Save (ISC), matching the shared tenant toolbar.
    echo '<a class="uk-button wc-button--icon w-block-action w-block-action--close" href="/system/offers/show?id='.(int)$offerId.'" title="Schließt die Bearbeitung; nicht gespeicherte Änderungen werden verworfen"><span aria-hidden="true" uk-icon="close"></span><span class="uk-hidden-visually">Schließen</span></a>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--save" type="submit" name="save_action" value="save" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save\';}" title="Speichert und bleibt in diesem Baustein"><svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/></svg><span class="uk-hidden-visually">Baustein speichern</span></button>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--overview" type="submit" name="save_action" value="save_overview" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save_overview\';}" title="Speichert und öffnet die Angebotsübersicht"><span aria-hidden="true" uk-icon="list"></span><span class="uk-hidden-visually">Speichern und zur Übersicht</span></button>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--next" type="submit" name="save_action" value="save_previous" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save_previous\';}" title="Speichert mit aktuellem Status und öffnet den vorigen Baustein"><span aria-hidden="true" uk-icon="arrow-left"></span><span class="uk-hidden-visually">Speichern und zurück</span></button>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--next" type="submit" name="save_action" value="save_next" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'save_next\';}" title="'.($isFreightBlock ? 'Speichert mit aktuellem Status und öffnet die Frachtkosten-Seite' : 'Speichert mit aktuellem Status und öffnet den nächsten Baustein').'"><span aria-hidden="true" uk-icon="arrow-right"></span><span class="uk-hidden-visually">Speichern und weiter</span></button>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--finish" type="submit" name="save_action" value="finish_save_next" onclick="var f=document.getElementById(\'wSaveActionField\'); if(f){f.value=\'finish_save_next\';}" title="'.($isFreightBlock ? 'Setzt den Status auf fertig, speichert und öffnet die Frachtkosten-Seite' : 'Setzt den Status auf fertig, speichert und öffnet den nächsten Baustein').'"><span aria-hidden="true" uk-icon="check"></span><span class="uk-hidden-visually">Fertig, Speichern und weiter</span></button>';
    echo '</div></div></form>';
    echo <<<'HTML'
<script>
(function(){
  document.querySelectorAll('[data-transit-time-service-editor]').forEach(function(editor){
    var select=editor.querySelector('[data-transit-time-service-select]');
    if(!select){return;}
    var syncPreview=function(){
      var selectedId=String(select.value||'');
      editor.querySelectorAll('[data-transit-time-service-preview]').forEach(function(preview){
        preview.hidden=preview.getAttribute('data-transit-time-service-preview')!==selectedId;
      });
    };
    select.addEventListener('change',syncPreview);
    syncPreview();
  });
})();
</script>
<script src="/assets/admin/offer-destination.js?v=2"></script>
HTML;

    page_end();
