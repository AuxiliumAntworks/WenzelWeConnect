<?php
echo '<div class="uk-alert-warning w-sent-offer-block-lock" uk-alert><h3>Bearbeitung dieses Angebots ist gesperrt</h3><p>Grund: <strong>'.e($reason).'</strong>.</p><p>Für Änderungen den Status auf der Angebotsdetailseite bewusst auf <strong>Entwurf</strong> oder <strong>Kalkulation</strong> zurücksetzen. Alternativ eine neue Version anlegen.</p>';
if ($withActions) {
    echo '<style>.w-sent-offer-lock-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.w-sent-offer-lock-actions .uk-button{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px;min-height:34px;line-height:1.15!important;padding-top:0!important;padding-bottom:0!important;vertical-align:middle}.w-sent-offer-lock-actions .uk-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;margin:0!important}.w-sent-offer-lock-actions .w-button-label{display:inline-block;line-height:1.15;white-space:nowrap}</style>';
    echo '<div class="uk-margin-small-top w-sent-offer-lock-actions">';
    if ($actionRights === null || !empty($actionRights['status.change'])) echo '<a class="uk-button uk-button-default uk-button-small" href="/system/offers/show?id='.(int)$offerId.'"><span uk-icon="settings"></span><span class="w-button-label">Status ändern</span></a>';
    if ($actionRights === null || !empty($actionRights['version.create'])) echo '<a class="uk-button w-primary uk-button-small" href="/system/offers/create-version?source_id='.(int)$offerId.'"><span uk-icon="copy"></span><span class="w-button-label">Neue Version anlegen</span></a>';
    if ($actionRights === null || !empty($actionRights['duplicate'])) echo '<a class="uk-button uk-button-default uk-button-small" href="/system/offers/duplicate?source_id='.(int)$offerId.'"><span uk-icon="copy"></span><span class="w-button-label">Duplizieren</span></a>';
    if ($allowOverride) {
        echo '<a class="uk-button uk-button-danger uk-button-small" href="'.e($overrideUrl).'" onclick="return confirm(&quot;Wirklich trotzdem bearbeiten? Dadurch können Kundenstand und interner Stand voneinander abweichen.&quot;);"><span uk-icon="warning"></span><span class="w-button-label">Trotzdem bearbeiten</span></a>';
    }
    echo '</div>';
}
echo '</div>';
