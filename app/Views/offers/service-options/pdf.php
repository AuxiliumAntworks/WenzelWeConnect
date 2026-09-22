<?php
        // Zusatzleistungen: PDF-kompakt mit 50:50-Aufteilung. Dadurch bleibt die Tabelle
        // schmal, ruhig und spart Höhe, ohne rechts einen zu engen Preisblock zu erzeugen.
        if (\App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $pdfBaseFontSize = max(7.8, ($capturedBaseFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize()) - 0.3);
            $pdfDescriptionFontSize = max(7.0, ($capturedDescriptionFontSize ?? \App\Services\OfferPdfSettingsService::descriptionFontSize()) - 0.2);
            $pdfCountryFontSize = max(5.0, $pdfDescriptionFontSize - 0.5);
            $html = '<table class="data service-options-compact" style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;margin:0 0 4px 0;">';
            $html .= '<thead><tr>';
            $html .= '<th style="width:50%;padding:5px 7px;text-align:left;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;">Leistung</th>';
            $html .= '<th style="width:50%;padding:5px 7px;text-align:left;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;">Aufpreis / Hinweis</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($items as $item) {
                $title = trim((string)($item['title'] ?? ''));
                $description = trim((string)($item['description'] ?? ''));
                $countryLabel = \App\Views\OfferServiceOptionsRenderer::countriesLabel($item, $countryOptions);
                $priceLabel = !empty($item['included']) ? 'im Angebot enthalten · kein Aufpreis' : (isset($priceLabelRenderer) ? $priceLabelRenderer($item) : \App\Views\OfferServiceOptionsRenderer::priceLabel($item));
                $html .= '<tr style="page-break-inside:avoid;">';
                $html .= '<td style="width:50%;padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;">';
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
                $html .= '<td style="width:50%;padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;font-weight:bold;color:#111429;white-space:normal;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;">'.htmlspecialchars($priceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
                $html .= '</tr>';
                if(isset($scaleRenderer))foreach($scaleRenderer($item,$pdfBaseFontSize,$pdfDescriptionFontSize) as $scaleChunk){
                    $html.='<tr><td colspan="2" style="padding:0 7px;">'.$scaleChunk.'</td></tr>';
                }
            }
            $html .= '</tbody></table>';
            echo $html; return;
        }

        // Laufzeiten: volle PDF-Breite ohne Tabellenoptik. Der gewählte Service wird als
        // ruhiger Kopfbereich ausgegeben; Staffel-/Detaildaten darunter als 3-Spalten-Grid.
        $pdfBaseFontSize = max(8.0, ($capturedBaseFontSize ?? \App\Services\OfferPdfSettingsService::baseFontSize()) - 0.15);
        $pdfDescriptionFontSize = max(7.1, ($capturedDescriptionFontSize ?? \App\Services\OfferPdfSettingsService::descriptionFontSize()) - 0.2);
        $pdfMetaFontSize = max(6.4, $pdfDescriptionFontSize - 0.6);
        $html = '<div class="service-options-transit-clean" style="margin:0 0 6px 0;page-break-inside:auto;width:100%;">';
        foreach ($items as $item) {
            $isIncluded = !empty($item['included']);
            $title = trim((string)($item['title'] ?? ''));
            $description = trim((string)($item['description'] ?? ''));
            $runtimeLabel = \App\Views\OfferServiceOptionsRenderer::runtimeLabel($item);
            $priceLabel = $isIncluded ? '' : (isset($priceLabelRenderer) ? $priceLabelRenderer($item) : \App\Views\OfferServiceOptionsRenderer::priceLabel($item));
            $scaleHtml = isset($scaleRenderer) ? implode('', $scaleRenderer($item, $pdfBaseFontSize, $pdfDescriptionFontSize)) : \App\Views\OfferServiceOptionsRenderer::scaleRowsPdfHtml($item, $pdfBaseFontSize, $pdfDescriptionFontSize);

            if ($title === '' && $description === '' && $runtimeLabel === '' && $scaleHtml === '') {
                continue;
            }

            $html .= '<div style="width:100%;margin:0 0 8px 0;padding:0;page-break-inside:'.(isset($scaleRenderer)?'auto':'avoid').';">';
            if ($title !== '') {
                $html .= '<div style="font-weight:bold;color:#111429;margin:0 0 3px 0;font-size:'.htmlspecialchars((string)$pdfBaseFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.24;">'.htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            }
            if ($runtimeLabel !== '') {
                $html .= '<div style="color:#111429;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.25;margin:0 0 3px 0;">'.htmlspecialchars($runtimeLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
            }
            if ($description !== '') {
                $html .= '<div style="color:#374151;font-size:'.htmlspecialchars((string)$pdfDescriptionFontSize, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'pt;line-height:1.28;margin:0 0 4px 0;">'.(isset($descriptionRenderer) ? $descriptionRenderer($description) : \App\Views\OfferServiceOptionsRenderer::descriptionHtml($description)).'</div>';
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
        echo $html; return;
