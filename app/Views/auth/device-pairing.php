<?php
    view_header('Gerät registrieren');
    echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell w-auth-shell-image" style="background-image:linear-gradient(rgba(17,20,41,.46),rgba(17,20,41,.38)),url(/asset/login-background);background-size:cover;background-position:center;background-repeat:no-repeat;min-height:100vh">';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card" style="max-width:520px;width:100%">';
    echo '<div class="w-auth-brand"><img src="/asset/login-logo?v=337" alt="Wenzel" class="w-login-logo" style="'.\App\Services\BrandingService::loginLogoStyle().'"><div><strong class="w-auth-brand-title">'.e($brandTitle).'</strong><span class="w-auth-brand-subtitle">'.e($brandSubtitle).'</span></div></div>';
    echo '<h2 class="uk-margin-remove-bottom">Gerät registrieren</h2>';
    if (!$validInvite) {
        echo '<div class="uk-alert-danger" uk-alert>Dieser Registrierungslink ist ungültig, bereits verwendet oder abgelaufen. Bitte einen Administrator um einen neuen Link bitten.</div>';
    } else {
        echo '<p class="w-muted uk-margin-small-top">Für: <strong>'.e((string)$invite['name']).'</strong><br>Dieses Gerät wird über Face ID, Fingerabdruck oder Geräte-PIN als vertrauenswürdig registriert.</p>';
        echo '<div id="device-pairing-error" class="uk-alert-danger" uk-alert hidden></div>';
        echo '<button id="device-pairing-start" class="uk-button w-primary uk-width-1-1" type="button">Dieses Gerät jetzt registrieren</button>';
        echo '<script id="device-pairing-options" type="application/json">' . $optionsJson . '</script>';
        echo '<script src="/assets/admin/webauthn.js?v=4-system1"></script>';
        echo '<script>document.getElementById("device-pairing-start").addEventListener("click", function(){ wenzelDevicePairingStart(document.getElementById("device-pairing-options").textContent, window.location.href, '.json_encode(csrf_token()).'); });</script>';
    }
    echo '<div class="uk-text-center uk-margin-top"><a href="/system/login/">Zum Login</a></div>';
    echo '</div></main>';
    view_footer();

