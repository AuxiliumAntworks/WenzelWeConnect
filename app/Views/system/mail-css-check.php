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

page_start('Maileinstellungen CSS-Check', 'Prüft, ob die neue CSS-Version geladen werden muss.');
    echo '<div class="uk-alert-primary" uk-alert><strong>CSS-Version erwartet:</strong> Der Zeitstempel der aktuellen <code>admin-pro.css</code>.<br>Eine abweichende Versionsnummer im Browser weist auf einen alten HTML- oder Proxy-Cache hin.</div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card"><table class="uk-table uk-table-divider"><tbody>';
    echo '<tr><th>Problemursache</th><td>Alte gecachte CSS-Datei konnte Navbar-Regeln enthalten, die Untermenüs blockieren.</td></tr>';
    echo '<tr><th>Fix</th><td>Das Layout erzeugt die Versionsnummer von <code>/assets/admin/admin-pro.css</code> automatisch aus dem Änderungszeitpunkt der Datei.</td></tr>';
    echo '<tr><th>Maileinstellungen</th><td>Keine seitenbezogenen Regeln für Header/Navbar/Dropdown.</td></tr>';
    echo '</tbody></table></div>';
    echo '<p><a class="uk-button uk-button-default" href="/system/settings/mail">Zurück zu Maileinstellungen</a></p>';
    page_end();
