<?php
            $transitTimeHint = 'Laufzeiten · '.$freightTypeLabel.'. Die Leistungen werden zentral gepflegt. Es werden nur Leistungen angezeigt, die zur Frachtart dieser Logistik-Gruppe und zum Empfängerland passen. In diesem Angebot wird genau eine enthaltene Leistung ausgewählt; diese hat keinen Aufpreis. Die Staffel-Datenbasis der ausgewählten Laufzeit kann für dieses Angebot angepasst werden. Neue Leistungen und allgemeine Aufpreise werden zentral unter Angebote → Leistungen gepflegt.';
            if (isset($additionalTransitItems)) $transitTimeHint .= ' Optionale Laufzeiten und ihre angebotsspezifischen Preise bearbeiten Sie darunter im Bereich Weitere Laufzeiten.';
            $serviceHeadingId = htmlspecialchars((string)($prefix ?? 'service').'-included-service-heading', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<div class="uk-width-1-1" data-transit-time-service-editor><div class="wc-focus-surface"><div class="wc-focus-surface__content"><h3 id="'.$serviceHeadingId.'" class="wc-focus-surface__title uk-flex uk-flex-middle"><span>Enthaltene Leistung</span><span class="uk-margin-small-left" data-transit-time-info role="img" tabindex="0" aria-label="Hinweis zu Laufzeiten" title="'.htmlspecialchars($transitTimeHint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" uk-icon="info" uk-tooltip></span></h3><select aria-labelledby="'.$serviceHeadingId.'" class="uk-select" name="selected_service_id" data-transit-time-service-select>';
            foreach ($services as $service) {
                $label = trim((string)($service['title'] ?? '')) ?: ('Leistung #'.(int)($service['id'] ?? 0));
                $countries = \App\Views\OfferServiceOptionsRenderer::countriesLabel($service, $countryOptions);
                $html .= '<option value="'.(int)$service['id'].'"'.selected((string)$selectedId, (string)(int)$service['id']).'>'.htmlspecialchars($label.' · '.$countries, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
            }
            $html .= '</select><div class="uk-margin-top" data-transit-time-service-previews>';
            foreach ($services as $service) {
                $serviceId = (int)($service['id'] ?? 0);
                if ($serviceId <= 0) { continue; }
                $html .= '<div data-transit-time-service-preview="'.$serviceId.'"'.($serviceId === $selectedId ? '' : ' hidden').'><div class="wc-focus-surface__content"><strong class="wc-focus-surface__summary">'.htmlspecialchars((string)$service['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</strong>';
                if (trim((string)$service['description']) !== '') { $html .= '<div class="uk-margin-small-top">'.\App\Views\OfferServiceOptionsRenderer::descriptionHtml((string)$service['description']).'</div>'; }
                $html .= '<div class="wc-focus-surface__meta">Im Angebot enthalten · kein Aufpreis</div></div>';
                // Nutzerauftrag 12.11.2026: einfache Laufzeit je Angebot, über der Staffel-Datenbasis.
                $timeValue = trim((string)($service['transit_time'] ?? ''));
                $timeFieldId = 'transit-time-'.$serviceId;
                $html .= '<fieldset class="uk-fieldset uk-margin-top" data-transit-scale="'.$serviceId.'"'.($serviceId === $selectedId ? '' : ' disabled').'>'
                    .'<input type="hidden" name="transit_time_original['.$serviceId.']" value="'.e($timeValue).'">'
                    .'<div class="wc-form-grid"><div class="wc-field"><label class="wc-field__label" for="'.$timeFieldId.'">Laufzeit</label>'
                    .'<input class="wc-input" id="'.$timeFieldId.'" name="transit_time_value['.$serviceId.']" value="'.e($timeValue).'" aria-describedby="'.$timeFieldId.'-help">'
                    .'<div class="wc-field__help" id="'.$timeFieldId.'-help">Vorbelegt aus der zentralen Leistung; gilt nur für dieses Angebot.</div></div></div></fieldset>';
                $html .= (new \App\Views\ViewRenderer())->render('offers/service-options/transit-scale', compact('service', 'selectedId'));
                $html .= '</div>';
            }
            $html .= '</div></div></div></div>';
            $version = substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/transit-scale-editor.js'), 0, 16);
            echo $html.'<script src="/assets/admin/transit-scale-editor.js?v='.$version.'"></script>'; return;
