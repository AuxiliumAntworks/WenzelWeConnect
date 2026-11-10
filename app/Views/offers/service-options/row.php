<?php
        $idx = (string)$index;
        $title = htmlspecialchars((string)($item['title'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $priceValue = htmlspecialchars(\App\Services\OfferServiceOptionsService::priceToTwoDecimals($item['price_value'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $minimumValue = htmlspecialchars(\App\Services\OfferServiceOptionsService::priceToTwoDecimals($item['minimum_value'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $description = htmlspecialchars((string)($item['description'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $transitTime = htmlspecialchars((string)($item['transit_time'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $scaleText = htmlspecialchars(\App\Services\OfferServiceOptionsService::scaleRowsToText($item['scale_rows'] ?? []), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mode = (string)($item['price_mode'] ?? 'absolute');
        $currentTexts = \App\Services\OfferServiceParameterTexts::current();
        $priceTexts = \App\Services\OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null) + $currentTexts;
        $countryText = htmlspecialchars(implode(', ', array_values(array_filter(array_map(static fn($v) => strtoupper(trim((string)$v)), (array)($item['countries'] ?? [])), static fn($v) => $v !== ''))), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $categoryText = htmlspecialchars(implode(', ', \App\Services\OfferServiceCatalogService::categoryCodesFromDb($item['category_codes'] ?? [], $item['category_code'] ?? null)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $referenceLabel = \App\Views\OfferServiceOptionsRenderer::referenceLabel($item);
        $referenceAttribute = htmlspecialchars($referenceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<div class="w-service-option-row uk-card uk-card-default uk-card-body w-card uk-margin-small-top" data-service-row="1" data-service-reference="'.$referenceAttribute.'" style="height:auto!important;min-height:0;align-self:start;margin-top:0!important">';
        if ($accordion) {
            $summaryTitle = $title !== '' ? $title : 'Leistung';
            $summaryPrice = htmlspecialchars(\App\Views\OfferServiceOptionsRenderer::priceLabel($item, $referenceLabel), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<details class="w-service-option-row wc-accordion wc-accordion--compact" data-service-row="1" data-service-reference="'.$referenceAttribute.'">';
            $html .= '<summary class="wc-accordion__summary"><button type="button" class="wc-accordion__handle" data-accordion-sort-handle disabled aria-label="Reihenfolge ändern" aria-pressed="false" title="Reihenfolge ändern: ziehen oder Pfeiltasten verwenden; Escape bricht ab"><span class="wc-accordion__icon" uk-icon="list" aria-hidden="true"></span></button><span class="wc-accordion__heading"><span class="wc-accordion__title uk-text-break" data-service-summary-title>'.$summaryTitle.'</span><span class="wc-accordion__subtitle uk-text-break" data-service-summary-price>'.$summaryPrice.'</span></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>';
            $html .= '<div class="wc-accordion__body">';
        }
        $html .= '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom">';
        $html .= '<h4 class="uk-margin-remove">Leistung <span data-service-number="1"></span></h4>';
        $html .= '<button type="button" class="uk-button uk-button-default uk-button-small" data-service-remove="1"><span uk-icon="trash"></span> Entfernen</button>';
        $html .= '</div><div class="uk-grid-small" uk-grid>';
        $html .= '<div class="uk-width-1-2@m"><label>Titel</label><input class="uk-input" name="'.$prefix.'_title['.$idx.']" value="'.$title.'" placeholder="z.B. Standardlaufzeit Österreich"></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Laufzeit</label><input class="uk-input" name="'.$prefix.'_transit_time['.$idx.']" value="'.$transitTime.'" placeholder="z.B. 24/48h oder 1–2 Werktage"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Parameter</label><select class="uk-select" name="'.$prefix.'_price_mode['.$idx.']">'.\App\Views\OfferServiceOptionsRenderer::priceModeOptionsHtml($mode, $currentTexts).'</select></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Aufpreis</label><input class="uk-input" name="'.$prefix.'_price_value['.$idx.']" value="'.$priceValue.'" placeholder="z.B. 25,00 oder 8,5"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Mindestwert</label><input class="uk-input" name="'.$prefix.'_minimum_value['.$idx.']" value="'.$minimumValue.'" placeholder="z.B. 25,00"><div class="w-small w-muted uk-margin-small-top">Relevant bei prozentualen Aufpreisen.</div></div>';
        if (!empty($relationCalculation)) {
            $calculationId = htmlspecialchars($prefix.'-relation-calculation-'.$idx, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= '<div class="uk-width-1-4@m"><label for="'.$calculationId.'">Berechnung</label><select class="uk-select" id="'.$calculationId.'" name="'.$prefix.'_'.\App\Services\IntermodalServiceSurcharge::KEY.'['.$idx.']">'.\App\Views\OfferServiceOptionsRenderer::relationCalculationOptionsHtml($item[\App\Services\IntermodalServiceSurcharge::KEY] ?? '').'</select><div class="w-small w-muted uk-margin-small-top">Je Relation: Betrag je Preisvariante auf Basis des Relationspreises (nur %- und €-Parameter).</div></div>';
        }
        $html .= '<div class="uk-width-1-1"><label>Beschreibender Text</label><textarea class="uk-textarea" data-editorjs="off" rows="3" name="'.$prefix.'_description['.$idx.']" placeholder="Beschreibung der Leistung, Bedingungen, Hinweise ...">'.$description.'</textarea></div>';
        $html .= '<div class="uk-width-1-1"><label>Staffel-Datenbasis</label><textarea class="uk-textarea" data-editorjs="off" rows="4" name="'.$prefix.'_scale_rows['.$idx.']" placeholder="Bezeichnung | Laufzeit | Aufpreis/Hinweis | optionaler Hinweis">'.$scaleText.'</textarea><div class="w-small w-muted uk-margin-small-top">Eine Zeile je Staffel. Beispiel: Standard | 24/48h | kein Aufpreis.</div></div>';
        $html .= '<div class="uk-width-1-1"><label>Gültig für Länder</label><input class="uk-input" name="'.$prefix.'_countries_text['.$idx.']" value="'.$countryText.'" placeholder="z.B. AT, DE, IT · leer = alle Länder"><div class="w-small w-muted uk-margin-small-top">Bitte ISO-Ländercodes mit Komma trennen. Leer bedeutet: gilt für alle Länder. Die kompakte Eingabe verhindert übergroße HTML-Ausgaben bei vielen Leistungen.</div></div>';
        $html .= '<input type="hidden" name="'.$prefix.'_category_codes_text['.$idx.']" value="'.$categoryText.'">';
        $html .= '<input type="hidden" name="'.$prefix.'_service_type['.$idx.']" value="'.htmlspecialchars(\App\Services\OfferServiceCatalogService::typeNormalize($item['service_type'] ?? '', ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">';
        $html .= '<input type="hidden" name="'.$prefix.'_price_texts['.$idx.']" value="'.htmlspecialchars(json_encode($priceTexts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">';
        $linkedId = (int)($item['linked_service_option_id'] ?? 0);
        $referenceOptions = '<option value="0">Keine Verknüpfung</option>';
        $referenceFound = false;
        foreach ($referenceServices as $referenceService) {
            $id = (int)($referenceService['id'] ?? 0);
            $referenceFound = $referenceFound || $id === $linkedId;
            $referenceOptions .= '<option value="'.$id.'"'.selected($linkedId, $id).'>'.htmlspecialchars((string)$referenceService['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
        }
        // Keep an existing reference even when its catalog entry is no longer available.
        if ($linkedId > 0 && !$referenceFound) {
            $referenceOptions .= '<option value="'.$linkedId.'" data-service-reference="'.$referenceAttribute.'" selected>'.htmlspecialchars(preg_replace('/^zzgl\. /u', '', $referenceLabel) ?: 'Leistungsbezug #'.$linkedId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
        }
        $fieldId = htmlspecialchars($prefix.'-reference-'.$idx, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $noteId = htmlspecialchars($prefix.'-note-'.$idx, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html .= '<div class="uk-width-1-1"><div class="wc-form-grid"><div class="wc-field"><label for="'.$fieldId.'">Zusätzlich verweist auf</label><select class="uk-select" id="'.$fieldId.'" name="'.$prefix.'_linked_service_option_id['.$idx.']">'.$referenceOptions.'</select></div>';
        $html .= '<div class="wc-field"><label for="'.$noteId.'">Zusätzlicher Preistext</label><input class="uk-input" id="'.$noteId.'" name="'.$prefix.'_price_note['.$idx.']" value="'.htmlspecialchars((string)($item['price_note'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></div></div></div>';
        $html .= '</div></div>';
        if ($accordion) { $html .= '</details>'; }
        echo $html; return;
