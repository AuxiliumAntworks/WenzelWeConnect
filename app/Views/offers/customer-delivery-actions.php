<?php declare(strict_types=1);
    echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="mail"></span><span>Kundenversand</span></div><div class="w-offer-action-cluster__buttons">';
    $offerDeliveryPreference = \App\Services\CustomerOfferDeliveryPreference::value($o['customer_preferred_offer_delivery'] ?? null);
    if ($offerCustomerSendAllowed) {
        if ($canOfferAction('link.send')) echo '<a class="w-offer-action-button'.\App\Services\CustomerOfferDeliveryPreference::buttonClass($offerDeliveryPreference, 'link').'" href="/system/offers/send-link-mail?id='.(int)$o['id'].'"><span uk-icon="link"></span><span>Link senden</span></a>';
        if ($canOfferAction('pdf.send')) echo '<a class="w-offer-action-button'.\App\Services\CustomerOfferDeliveryPreference::buttonClass($offerDeliveryPreference, 'pdf').'" href="/system/offers/send-mail?id='.(int)$o['id'].'"><span uk-icon="file-pdf"></span><span>PDF senden</span></a>';
    } else {
        echo '<span class="w-offer-action-button is-disabled" title="Kundenversand erst nach Freigabe möglich"><span uk-icon="lock"></span><span>PDF senden</span></span>';
        echo '<span class="w-offer-action-button is-disabled" title="Kundenversand erst nach Freigabe möglich"><span uk-icon="lock"></span><span>Link senden</span></span>';
    }
    if ($offerPortalReady) {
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

