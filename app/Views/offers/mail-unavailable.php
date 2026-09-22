<?php
if ($error === 'migration') {
    page_start('Mailversand noch nicht installiert', 'KAL-014/KAL-017 benötigt die Mail-Migration.');
    echo '<div class="uk-alert-warning" uk-alert><h3>Migration erforderlich</h3><p>Bitte <code>database/migrations/050_kal014_017_mail_settings_templates.sql</code> ausführen.</p></div>';
} else {
    page_start('Kundenversand gesperrt', 'Dieses Angebot ist noch nicht freigegeben.');
    echo '<div class="uk-alert-warning" uk-alert><h3>Freigabe erforderlich</h3><p>Das Angebot darf erst nach bestätigter Freigabe an Kunden gesendet werden.</p><p>Für interne Abstimmung kannst du das Angebot weiterhin intern senden.</p></div>';
    echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$id.'">Zurück zum Angebot</a> <a class="uk-button w-primary" href="/system/offers/send-internal-mail?id='.(int)$id.'"><span uk-icon="mail"></span> Intern senden</a></p>';
}
page_end();
