<?php
            $transitTimeHint = 'Laufzeiten · '.$freightTypeLabel.'. Die Leistungen werden zentral gepflegt. Es werden nur Leistungen angezeigt, die zur Frachtart dieser Logistik-Gruppe und zum Empfängerland passen. In diesem Angebot wird genau eine enthaltene Leistung ausgewählt; diese hat keinen Aufpreis. Änderungen, neue Leistungen und Aufpreise erfolgen zentral unter Angebote → Leistungen.';
            $html = '<div class="uk-width-1-1" data-transit-time-service-editor><label class="uk-flex uk-flex-middle"><span>Enthaltene Leistung</span><span class="uk-margin-small-left" data-transit-time-info role="img" tabindex="0" aria-label="Hinweis zu Laufzeiten" title="'.htmlspecialchars($transitTimeHint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" uk-icon="info" uk-tooltip></span></label><select class="uk-select" name="selected_service_id" data-transit-time-service-select>';
            foreach ($services as $service) {
                $label = trim((string)($service['title'] ?? '')) ?: ('Leistung #'.(int)($service['id'] ?? 0));
                $countries = \App\Views\OfferServiceOptionsRenderer::countriesLabel($service, $countryOptions);
                $html .= '<option value="'.(int)$service['id'].'"'.selected((string)$selectedId, (string)(int)$service['id']).'>'.htmlspecialchars($label.' · '.$countries, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
            }
            $html .= '</select><div class="uk-margin-top" data-transit-time-service-previews>';
            foreach ($services as $service) {
                $serviceId = (int)($service['id'] ?? 0);
                if ($serviceId <= 0) { continue; }
                $html .= '<div data-transit-time-service-preview="'.$serviceId.'"'.($serviceId === $selectedId ? '' : ' hidden').'><div class="uk-card uk-card-default uk-card-body w-card"><strong>'.htmlspecialchars((string)$service['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</strong>';
                if (trim((string)$service['description']) !== '') { $html .= '<div class="uk-margin-small-top">'.\App\Views\OfferServiceOptionsRenderer::descriptionHtml((string)$service['description']).'</div>'; }
                $html .= '<div class="w-small w-muted uk-margin-small-top">Im Angebot enthalten · kein Aufpreis</div></div></div>';
            }
            $html .= '</div></div>';
            echo $html; return;
