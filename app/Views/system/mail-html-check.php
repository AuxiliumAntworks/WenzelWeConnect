<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('Maileinstellungen HTML-Check', 'Diagnose für Header-/Navigation und Formularstruktur.');
    echo '<div class="uk-alert-primary" uk-alert>Diese Diagnose prüft die bekannte Struktur der Maileinstellungen serverseitig. Wichtig: Die Navigation selbst liegt außerhalb des Mailformulars.</div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card"><table class="uk-table uk-table-divider"><tbody>';
    echo '<tr><th>Formular</th><td>ein Formular auf der Maileinstellungsseite</td></tr>';
    echo '<tr><th>Editor.js</th><td>Standard-Nachricht verwendet Editor.js; Test-Nachricht bleibt bewusst normales Textfeld</td></tr>';
    echo '<tr><th>Navbar</th><td>Keine seitenbezogenen CSS-Regeln mehr für <code>.w-top</code>, <code>.uk-navbar</code> oder <code>.uk-navbar-dropdown</code></td></tr>';
    echo '</tbody></table></div>';
    echo '<p><a class="uk-button uk-button-default" href="/system/settings/mail">Zurück zu Maileinstellungen</a></p>';
    page_end();
