<?php
    if ($isAdditionalServicesContext) {
        $html = '<div class="uk-width-1-1"><div class="uk-alert-success" uk-alert><strong>'.(!empty($isSurchargeContext) ? 'Zuschläge' : 'Zusatzleistungen').' im Angebot bearbeiten</strong><br>Diese Leistungen sind als Angebotskopie gespeichert. Änderungen betreffen nur dieses Angebot. Bearbeiten Sie die einzelnen Leistungen direkt in den Feldern darunter und speichern Sie anschließend den Baustein.</div></div>';
    } else {
        $html = '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Laufzeiten / Leistungen</strong><br>Beliebig viele Leistungen mit Titel, Beschreibung, Aufpreis und Länder-Gültigkeit erfassen. Leere Leistungen werden beim Speichern ignoriert.</div></div>';
    }
    $listClass = $isAdditionalServicesContext ? ' wc-accordion-list--compact' : '';
    $listStyle = $isAdditionalServicesContext ? '' : ' style="display:grid;gap:12px;align-items:start"';
    $html .= '<div class="uk-width-1-1'.$listClass.'" id="'.$uid.'" data-service-options="1" data-next-index="'.count($items).'"'.$listStyle.\App\Services\EditorVariableCatalogService::attributes(\App\Services\OfferServiceDestinationVariables::editorItems()).'>';
    foreach ($items as $i => $item) {
        $html .= \App\Views\OfferServiceOptionsRenderer::rowHtml($item, $i, $prefix, $isAdditionalServicesContext, $referenceServices ?? [], !empty($relationCalculationContext));
    }
    $emptyItem = \App\Services\OfferServiceOptionsService::emptyItem();
    if ($isAdditionalServicesContext && ($serviceFilters['type_override'] ?? '') === 'surcharge') $emptyItem['service_type'] = 'surcharge';
    $empty = \App\Views\OfferServiceOptionsRenderer::rowHtml(\App\Services\OfferServiceParameterTexts::capture($emptyItem), '__INDEX__', $prefix, $isAdditionalServicesContext, $referenceServices ?? [], !empty($relationCalculationContext));
    $html .= '<template data-service-template="1">'.str_replace('</template>', '<\/template>', $empty).'</template>';
    if (isset($catalogItems)) {
        $catalogId = htmlspecialchars($uid.'-catalog', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html .= '<div class="uk-margin-top" data-service-catalog><div class="wc-form-grid"><div class="wc-field"><label for="'.$catalogId.'">'.(!empty($isSurchargeContext) ? 'Zuschlag' : 'Zusatzleistung').' aus dem Katalog</label><select id="'.$catalogId.'" class="uk-select" data-service-catalog-select disabled><option value="">'.($catalogItems ? 'Leistung auswählen' : (!empty($isSurchargeContext) ? 'Kein passender aktiver Zuschlag vorhanden' : 'Keine passende aktive Zusatzleistung vorhanden')).'</option>';
        foreach ($catalogItems as $catalogIndex => $catalogItem) {
            $referenceLabel = \App\Views\OfferServiceOptionsRenderer::referenceLabel($catalogItem);
            $label = $catalogItem['title'].' · '.\App\Views\OfferServiceOptionsRenderer::priceLabel($catalogItem, $referenceLabel);
            $html .= '<option value="'.(int)$catalogIndex.'" data-service-reference="'.htmlspecialchars($referenceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
        }
        $html .= '</select></div></div><div class="w-actions uk-margin-small-top"><button type="button" class="uk-button uk-button-default" data-service-catalog-add disabled><span uk-icon="copy"></span> Aus Katalog übernehmen</button></div><div class="w-small w-muted uk-margin-small-top" role="status" data-service-catalog-status></div>';
        $html .= '<script type="application/json" data-service-catalog-items>'.json_encode(array_values($catalogItems), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).'</script></div>';
    }
    $html .= '<div class="uk-margin-top"><button type="button" class="uk-button uk-button-default" data-service-add="1"><span uk-icon="plus"></span> Leistung hinzufügen</button></div>';
    $html .= '</div>';
    if ($isAdditionalServicesContext) {
        $sortVersion = substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/accordion-sort.js'), 0, 16);
        $html .= '<script src="/assets/admin/accordion-sort.js?v='.$sortVersion.'"></script>';
    }
    $assetVersion = substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/offer-service-options.js'), 0, 16);
    $html .= '<script src="/assets/admin/offer-service-options.js?v='.$assetVersion.'" data-service-root="'.htmlspecialchars($uid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></script>';
    echo $html;
