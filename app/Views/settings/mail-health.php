<?php
    if ($problems) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Maileinstellungen prüfen</strong><ul class="uk-margin-small-top">';
        foreach ($problems as $problem) { echo '<li>'.e((string)$problem).'</li>'; }
        echo '</ul><div class="w-small">Bitte die Migrationen <code>050</code>, <code>051</code> und <code>052/053</code> prüfen und danach die Einstellungen speichern.</div></div>';
    } else {
        echo '<div class="uk-alert-success" uk-alert><strong>Mail-Grundkonfiguration geladen.</strong><br>Aktiver Versandweg: <code>'.e($transport).'</code>'.($transport === 'smtp' ? ' · SMTP: <code>'.e($smtpHost.':'.$smtpPort.' / '.$smtpEnc).'</code>' : '').'</div>';
    }
