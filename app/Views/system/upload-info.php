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

page_start('Upload-Informationen', 'Serverlimits für Datei-Uploads prüfen.');
    echo '<div class="w-form-panel"><table class="uk-table uk-table-divider">';
    foreach(['upload_max_filesize','post_max_size','max_execution_time','max_input_time','memory_limit'] as $key){
        echo '<tr><th>'.e($key).'</th><td><code>'.e((string)ini_get($key)).'</code></td></tr>';
    }
    echo '</table><a class="uk-button uk-button-default" href="/system/settings/design">Zurück zu Design</a></div>';
    page_end();
