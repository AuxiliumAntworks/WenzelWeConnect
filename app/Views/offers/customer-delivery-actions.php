<?php declare(strict_types=1);
    echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="mail"></span><span>Kundenversand</span></div><div class="w-offer-action-cluster__buttons">';
    $offerDeliveryPreference = \App\Services\CustomerOfferDeliveryPreference::value($o['customer_preferred_offer_delivery'] ?? null);
    if ($offerCustomerSendAllowed && !\App\Http\TenantAreaBoundary::opens('/system/offers/send-mail')) {
        // Further tenants: delivery is the second step of Paket C (decision C3); shown disabled.
        if ($canOfferAction('pdf.send')) echo '<span class="w-offer-action-button is-disabled" title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span><span>PDF senden</span></span>';
        if ($canOfferAction('link.send')) echo '<span class="w-offer-action-button is-disabled" title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span><span>Link senden</span></span>';
    } elseif ($offerCustomerSendAllowed) {
        if ($canOfferAction('link.send')) echo '<a class="w-offer-action-button'.\App\Services\CustomerOfferDeliveryPreference::buttonClass($offerDeliveryPreference, 'link').'" href="/system/offers/send-link-mail?id='.(int)$o['id'].'"><span uk-icon="link"></span><span>Link senden</span></a>';
        if ($canOfferAction('pdf.send')) echo '<a class="w-offer-action-button'.\App\Services\CustomerOfferDeliveryPreference::buttonClass($offerDeliveryPreference, 'pdf').'" href="/system/offers/send-mail?id='.(int)$o['id'].'"><span uk-icon="file-pdf"></span><span>PDF senden</span></a>';
    } else {
        echo '<span class="w-offer-action-button is-disabled" title="Kundenversand erst nach Freigabe möglich"><span uk-icon="lock"></span><span>PDF senden</span></span>';
        echo '<span class="w-offer-action-button is-disabled" title="Kundenversand erst nach Freigabe möglich"><span uk-icon="lock"></span><span>Link senden</span></span>';
    }
    if ($offerPortalReady && !\App\Http\TenantAreaBoundary::opens((string)parse_url((string)$offerPortalUrl, PHP_URL_PATH))) {
        // Further tenants: creating a customer link is part of delivery (decision C3); shown disabled.
        echo '<span class="w-offer-action-button is-disabled" title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span><span>Kundenlink</span></span>';
    } elseif ($offerPortalReady && ($offerPortalMode ?? '') === 'create') {
        // Nutzerentscheidung 27.11.2026: before the first link mail the button creates and opens the real customer link.
        if ($offerCustomerSendAllowed && !empty($offerPortalFields['context']) && !empty($offerPortalFields['signature'])) {
            echo '<form method="post" action="/system/offers/customer-link" target="_blank">'.csrf_field().'<input type="hidden" name="context" value="'.e((string)$offerPortalFields['context']).'"><input type="hidden" name="signature" value="'.e((string)$offerPortalFields['signature']).'"><button class="w-offer-action-button" type="submit"><span uk-icon="world"></span><span>Kundenlink</span></button></form>';
        } else {
            echo '<span class="w-offer-action-button is-disabled" title="Kundenlink erst nach Freigabe möglich"><span uk-icon="lock"></span><span>Kundenlink</span></span>';
        }
    } elseif ($offerPortalReady) {
        $portalWindow = ($offerPortalMode ?? 'existing') === 'manage' ? '' : ' target="_blank" rel="noopener noreferrer"';
        echo '<a class="w-offer-action-button" href="'.e($offerPortalUrl).'"'.$portalWindow.'><span uk-icon="world"></span><span>Kundenlink</span></a>';
    } else {
        echo '<span class="w-offer-action-button is-disabled" title="Kundenportal nicht verfügbar"><span uk-icon="world"></span><span>Kundenlink</span></span>';
    }
    echo '</div>';
    if ($offerDeliveryPreference !== '') {
        echo '<p class="w-small uk-margin-small-top uk-margin-remove-bottom">Im Unternehmensstamm ist „'.e(\App\Services\CustomerOfferDeliveryPreference::OPTIONS[$offerDeliveryPreference]).'“ als bevorzugter Versandweg hinterlegt.</p>';
    }
    echo '</div>';

