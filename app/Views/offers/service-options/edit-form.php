<?php
    if ($isAdditionalServicesContext) {
        $html = '<div class="uk-width-1-1"><div class="uk-alert-success" uk-alert><strong>Zusatzleistungen im Angebot bearbeiten</strong><br>Diese Leistungen sind als Angebotskopie gespeichert. Änderungen betreffen nur dieses Angebot. Bearbeiten Sie die einzelnen Leistungen direkt in den Feldern darunter und speichern Sie anschließend den Baustein.</div></div>';
    } else {
        $html = '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Laufzeiten / Leistungen</strong><br>Beliebig viele Leistungen mit Titel, Beschreibung, Aufpreis und Länder-Gültigkeit erfassen. Leere Leistungen werden beim Speichern ignoriert.</div></div>';
    }
    $html .= '<div class="uk-width-1-1" id="'.$uid.'" data-service-options="1" data-next-index="'.count($items).'" style="display:grid;gap:12px;align-items:start">';
    foreach ($items as $i => $item) {
        $html .= \App\Views\OfferServiceOptionsRenderer::rowHtml($item, $i, $prefix);
    }
    $empty = \App\Views\OfferServiceOptionsRenderer::rowHtml(\App\Services\OfferServiceOptionsService::emptyItem(), '__INDEX__', $prefix);
    $html .= '<template data-service-template="1">'.str_replace('</template>', '<\/template>', $empty).'</template>';
    $html .= '<div class="uk-margin-top"><button type="button" class="uk-button uk-button-default" data-service-add="1"><span uk-icon="plus"></span> Leistung hinzufügen</button></div>';
    $html .= '</div>';
    $html .= '<script src="/assets/admin/offer-service-options.js?v=1" data-service-root="'.htmlspecialchars($uid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"></script>';
    echo $html;
