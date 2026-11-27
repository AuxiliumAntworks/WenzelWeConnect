<?php
        // Zuschläge und Zusatzleistungen: mehr Platz für Leistungsname und Beschreibung.
        // Weitere Laufzeiten behalten ihre bisherige hälftige Aufteilung.
        if (\App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $pdfBaseFontSize = max(7.8, ($capturedBaseFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize()) - 0.3);
            $pdfDescriptionFontSize = max(7.0, ($capturedDescriptionFontSize ?? \App\Services\OfferPdfSettingsService::descriptionFontSize()) - 0.2);
            $pdfCountryFontSize = max(5.0, $pdfDescriptionFontSize - 0.5);
            $groups = \App\Services\OfferServiceOptionsService::pdfGroups($items);
            $html = '';
            foreach ($groups as $group => $groupItems) {
                if (!$groupItems) continue;
                $descriptionWidth = $group === 'transit' ? 50 : 75;
                $priceWidth = 100 - $descriptionWidth;
                // Leistung links und Aufpreis rechts bündig mit dem Textrand, alle Gruppen, Vorlagen und Mandanten
                // (Nutzerauftrag 26.11.2026); bisher war nur „Weitere Laufzeiten“ links bündig.
                $leftEdgePadding = 'padding-left:0;';
                $rightEdgePadding = 'padding-right:0;';
                $priceCellClass = $group === 'transit' ? ' class="transit-price-cell"' : ' class="pdf-table-numeric"';
                $priceHeadingAlignment = '';
                if ($group === 'transit' && ($groups['additional'] || $groups['surcharge']) && !empty($additionalTransitPageBreak)) {
                    $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
                }
                if ($group === 'transit') $html .= '<h4 style="font-size:10.8pt;line-height:1.25;font-weight:bold;color:#111429;margin:4mm 0 3mm 0;padding:0 0 1.2mm 0;border-bottom:0.25mm solid #d8dde6;page-break-after:avoid;">Weitere Laufzeiten</h4>';
                if ($group === 'surcharge' && !\App\Services\OfferServiceSections::isSurcharge($block)) $html .= '<h4>Zuschläge</h4>';
                $html .= '<table class="data service-options-compact" style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;margin:0 0 4px 0;">';
                $html .= '<thead><tr>';
                // HR bleibt auch im verwendeten mPDF-simpleTables-Modus sichtbar;
                // eine gemeinsame Kopfzeile verbindet beide Spalten ohne Unterbrechung.
                $html .= '<th style="width:'.$descriptionWidth.'%;padding:5px 7px 0;'.$leftEdgePadding.'text-align:left;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;">Leistung</th>';
                $html .= '<th'.$priceCellClass.' style="width:'.$priceWidth.'%;padding:5px 7px 0;'.$rightEdgePadding.$priceHeadingAlignment.'font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;">Aufpreis / Hinweis</th>';
                $html .= '</tr><tr><td colspan="2" style="padding:0 7px 5px;'.$leftEdgePadding.$rightEdgePadding.'"><hr style="height:0.2mm;color:#999;background-color:#999;margin:1mm 0 0;" /></td></tr></thead><tbody>';
                foreach ($groupItems as $item) {
                    // Intermodal-Zuschläge „je Relation berechnen“: Beträge als Folgezeilen derselben Tabelle.
                    $relationAmounts = array_values(array_filter((array)($item[\App\Services\IntermodalServiceSurcharge::AMOUNTS_KEY] ?? []), 'is_array'));
                    $rowBorder = $relationAmounts ? 'border-bottom:0;' : 'border-bottom:1px solid #e7ebf0;';
                    $title = trim((string)($item['title'] ?? ''));
                    $description = trim((string)($item['description'] ?? ''));
                    $countryLabel = \App\Views\OfferServiceOptionsRenderer::countriesLabel($item, $countryOptions);
                    $priceLabel = !empty($item['included']) ? 'im Angebot enthalten · kein Aufpreis' : (isset($priceLabelRenderer) ? $priceLabelRenderer($item) : \App\Views\OfferServiceOptionsRenderer::priceLabel($item));
                    $priceHtml = htmlspecialchars($priceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    if (empty($item['included'])) {
                        // Split only the known formatted price prefix; captured references stay in the existing label.
                        $priceOnly = \App\Views\OfferServiceOptionsRenderer::priceLabel(
                            array_replace($item, ['linked_service_option_id' => 0, 'price_note' => '']), ''
                        );
                        $priceNote = trim(substr($priceLabel, strlen($priceOnly)));
                        $priceUnit = '';
                        if (preg_match('/^((?:€ )?-?[0-9]+,[0-9]{2}(?: %)?) (.+)$/u', $priceOnly, $priceParts)) {
                            $priceOnly = $priceParts[1];
                            $priceUnit = $priceParts[2];
                        }
                        $priceHtml = '<div class="transit-price-amount">'.htmlspecialchars($priceOnly, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                        if ($priceUnit !== '') {
                            $priceHtml .= '<div class="transit-price-note">'.htmlspecialchars($priceUnit, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                        }
                        if ($priceNote !== '') {
                            $priceHtml .= '<div class="transit-price-note">'.htmlspecialchars($priceNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                        }
                    }
                    $html .= '<tr style="page-break-inside:avoid;">';
                    $html .= '<td style="width:'.$descriptionWidth.'%;padding:5px 7px;'.$leftEdgePadding.$rowBorder.'vertical-align:top;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;">';
                    if ($title !== '') {
                        $html .= '<div style="font-weight:bold;color:#111429;margin:0 0 2px 0;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;">'.htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                    }
                    $runtimeLabel = \App\Views\OfferServiceOptionsRenderer::runtimeLabel($item);
                    if ($runtimeLabel !== '' && mb_strtolower($runtimeLabel, 'UTF-8') !== 'gemäß vereinbarung') {
                        $html .= '<div style="color:#111429;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;margin:0 0 2px 0;">Laufzeit: '.htmlspecialchars($runtimeLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                    }
                    if ($description !== '') {
                        $html .= '<div style="color:#4b5563;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;margin:0;">'.(isset($descriptionRenderer) ? $descriptionRenderer($description) : \App\Views\OfferServiceOptionsRenderer::descriptionHtml($description)).'</div>';
                    }
                    if ($countryLabel !== 'alle Länder') {
                        $html .= '<div style="color:#6b7280;font-size:'.htmlspecialchars((string)$pdfCountryFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.18;margin-top:2px;">Gültig für: '.htmlspecialchars($countryLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
                    }
                    $html .= '</td>';
                    $html .= '<td'.$priceCellClass.' style="width:'.$priceWidth.'%;padding:5px 7px;'.$rightEdgePadding.$rowBorder.'vertical-align:top;font-weight:bold;color:#111429;white-space:normal;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;">'.$priceHtml.'</td>';
                    $html .= '</tr>';
                    $scaleChunks = isset($scaleRenderer) ? $scaleRenderer($item, $pdfBaseFontSize, $pdfDescriptionFontSize) : array_map(
                        static fn($rows) => \App\Views\OfferServiceOptionsRenderer::scaleRowsPdfHtml(['scale_rows' => $rows], $pdfBaseFontSize, $pdfDescriptionFontSize),
                        array_chunk(\App\Services\OfferServiceOptionsService::scaleRowsNormalize($item['scale_rows'] ?? ($item['scale_json'] ?? [])), 3)
                    );
                    foreach ($scaleChunks as $scaleChunk) {
                        $html.='<tr><td colspan="2" style="padding:0 7px;'.$leftEdgePadding.$rightEdgePadding.'">'.$scaleChunk.'</td></tr>';
                    }
                    $lastAmount = count($relationAmounts) - 1;
                    foreach ($relationAmounts as $amountIndex => $amountLine) {
                        $amountBorder = $amountIndex === $lastAmount ? 'border-bottom:1px solid #e7ebf0;' : 'border-bottom:0;';
                        $amountPadding = $amountIndex === $lastAmount ? '1px 7px 5px' : '1px 7px';
                        $html .= '<tr style="page-break-inside:avoid;">';
                        $html .= '<td style="width:'.$descriptionWidth.'%;padding:'.$amountPadding.';'.$leftEdgePadding.$amountBorder.'vertical-align:top;color:#4b5563;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;">'.htmlspecialchars((string)($amountLine['label'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
                        $html .= '<td'.$priceCellClass.' style="width:'.$priceWidth.'%;padding:'.$amountPadding.';'.$rightEdgePadding.$amountBorder.'vertical-align:top;color:#111429;white-space:nowrap;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.22;">'.htmlspecialchars((string)($amountLine['amount'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
                        $html .= '</tr>';
                    }
                }
                $html .= '</tbody></table>';
            }
            echo $html; return;
        }

        $optionalTransit = [];
        if (\App\Services\OfferServiceSections::ownsOptionalTransit($block)) {
            $optionalTransit = array_values(array_filter($items, static fn(array $item): bool => (int)($item['source_service_id'] ?? 0) > 0));
            $items = array_values(array_filter($items, static fn(array $item): bool => (int)($item['source_service_id'] ?? 0) === 0));
        }
        // Gewählte Laufzeit: gemeinsame PDF-Hierarchie, Details im vorhandenen Dreispaltenraster.
        $pdfBaseFontSize = max(8.0, ($capturedBaseFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize()) - 0.15);
        $pdfDescriptionFontSize = max(7.1, ($capturedDescriptionFontSize ?? \App\Services\OfferPdfSettingsService::descriptionFontSize()) - 0.2);
        $pdfMetaFontSize = max(6.4, $pdfDescriptionFontSize - 0.6);
        $html = '<div class="service-options-transit-clean">';
        foreach ($items as $item) {
            $isIncluded = !empty($item['included']);
            $title = trim((string)($item['title'] ?? ''));
            $description = trim((string)($item['description'] ?? ''));
            $runtimeLabel = \App\Views\OfferServiceOptionsRenderer::runtimeLabel($item);
            $priceLabel = $isIncluded ? '' : (isset($priceLabelRenderer) ? $priceLabelRenderer($item) : \App\Views\OfferServiceOptionsRenderer::priceLabel($item));
            $scaleHtml = isset($scaleRenderer) ? implode('', $scaleRenderer($item, $pdfBaseFontSize, $pdfDescriptionFontSize, true)) : \App\Views\OfferServiceOptionsRenderer::scaleRowsPdfHtml($item, $pdfBaseFontSize, $pdfDescriptionFontSize, true);

            if ($title === '' && $description === '' && $runtimeLabel === '' && $scaleHtml === '') {
                continue;
            }

            $html .= '<div class="transit-choice"><div class="transit-choice-heading">';
            if ($title !== '') {
                $html .= '<div class="transit-choice-title" style="font-size:'.htmlspecialchars((string)($pdfBaseFontSize + 2), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.24;">'.htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            }
            if ($runtimeLabel !== '') {
                $html .= '<div class="transit-choice-runtime" style="font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;margin:0 0 3px 0;">'.htmlspecialchars($runtimeLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            }
            $html .= '</div>';
            if ($description !== '') {
                $html .= '<div class="transit-choice-description" style="font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.28;margin:0 0 4px 0;">'.(isset($descriptionRenderer) ? $descriptionRenderer($description) : \App\Views\OfferServiceOptionsRenderer::descriptionHtml($description)).'</div>';
            }
            if ($scaleHtml !== '') {
                $html .= $scaleHtml;
            }
            if ($priceLabel !== '') {
                $html .= '<div style="color:#6b7280;font-size:'.htmlspecialchars((string)$pdfMetaFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.2;margin-top:3px;">Aufpreis: '.htmlspecialchars($priceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            }
            $html .= '</div>';
        }
        $html .= '</div>';
        if ($optionalTransit) {
            if ($items && !empty($additionalTransitPageBreak)) $html .= \App\Views\OfferContentRenderer::pageBreakHtml();
            $tableBlock = array_replace($block, ['block_code'=>'surcharge.additional_services']);
            $html .= (new \App\Views\ViewRenderer())->render('offers/service-options/pdf', array_replace(get_defined_vars(), ['block'=>$tableBlock, 'items'=>$optionalTransit, 'additionalTransitPageBreak'=>false]));
        }
        echo $html; return;
