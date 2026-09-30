<?php
    view_header('Zugang aktivieren');
    echo '<main class="uk-section uk-section-muted uk-flex uk-flex-center uk-flex-middle w-auth-shell" style="min-height:100vh">';
    echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card" style="max-width:520px;width:100%">';
    echo '<h2 class="uk-margin-remove-bottom">Zugang aktivieren</h2><p class="w-muted uk-margin-small-top">Wenzel Angebots- und Kalkulationstool</p>';
    if ($error !== '') { echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div>'; }
    if ($validInvite) {
        echo '<p class="uk-text-break">Benutzer: <strong>'.e((string)$user['name']).'</strong><br><span class="w-muted">'.e((string)$user['email']).'</span></p>';
        echo '<form method="post" action="/system/login/invite">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'">';
        echo '<p>Die Anmeldung erfolgt über Ihr freigegebenes Microsoft-365-Konto (O365). Ein separates WeConnect-Passwort ist nicht erforderlich.</p>';
        echo '<button class="uk-button w-primary uk-width-1-1" type="submit">Weiter zu Microsoft 365</button>';
        echo '</form>';
    }
    echo '<div class="uk-text-center uk-margin-top"><a href="/system/login">Zum Login</a></div>';
    echo '</div></main>';
    view_footer();
