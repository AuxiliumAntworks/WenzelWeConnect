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

page_start('500-Fehlerseite testen', 'Sysadmins können prüfen, ob die statische Fehlerseite bei HTTP 500 korrekt ausgeliefert wird.');
    echo '<div class="uk-alert-warning" uk-alert><strong>Achtung:</strong> Der echte Test löst absichtlich einen Serverfehler aus. Das ist gewünscht und dient nur zur Prüfung der Fehlerseite.</div>';
    echo '<div class="uk-card uk-card-default w-card"><div class="uk-card-body">';
    echo '<h2 class="w-card-title">Fehlerseite prüfen</h2><p class="w-card-subtitle">Nutzen Sie zuerst die sichere Vorschau. Der echte Test erzeugt danach bewusst einen HTTP-500-Fehler und sollte die neutrale Fehlerseite anzeigen.</p>';
    echo '<div class="uk-grid-small uk-child-width-1-2@m" uk-grid>';
    echo '<div><div class="uk-card uk-card-small uk-card-muted"><div class="uk-card-body"><h3 class="uk-card-title">Sichere Vorschau</h3><p class="w-muted">Zeigt die statische 500-Seite mit HTTP-Status 500, ohne einen Fatal Error auszulösen.</p><a class="uk-button uk-button-default" href="/system/system/test-500?preview=1" target="_blank"><span uk-icon="search"></span> Vorschau öffnen</a></div></div></div>';
    echo '<div><div class="uk-card uk-card-small uk-card-muted"><div class="uk-card-body"><h3 class="uk-card-title">Echten 500-Test auslösen</h3><p class="w-muted">Löst absichtlich einen Fehler im PHP-Prozess aus. Danach muss die 500-Fehlerseite erscheinen.</p><form method="post" onsubmit="return confirm(&quot;Jetzt absichtlich einen HTTP-500-Fehler auslösen?&quot;);">'.csrf_field().'<button class="uk-button uk-button-danger"><span uk-icon="bolt"></span> Fehler 500 testen</button></form></div></div></div>';
    echo '</div><hr><p class="w-small w-muted">Direkte Fehlerseite: <code>/_error/500.html</code> · Logo: <code>/storage/branding/logos/wenzel-logo-dark.svg</code></p>';
    echo '</div></div>';
    page_end();
    exit;
