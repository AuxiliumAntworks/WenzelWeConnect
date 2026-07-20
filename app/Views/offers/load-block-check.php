<?php declare(strict_types=1);
page_start('Baustein-Ladeprüfung','Diagnose für Routing und Baustein-Laden.');
echo '<div class="w-form-panel"><h2 class="w-card-title">Route OK</h2><p>Diese Seite wird über den echten Frontcontroller geladen.</p><table class="uk-table uk-table-divider"><tr><th>REQUEST_URI</th><td><code>'.e($_SERVER['REQUEST_URI']??'').'</code></td></tr><tr><th>SCRIPT_FILENAME</th><td><code>'.e($_SERVER['SCRIPT_FILENAME']??'').'</code></td></tr><tr><th>offer_blocks_ready</th><td>'.(offer_blocks_ready()?'OK':'FEHLT').'</td></tr><tr><th>offer_block_editor_ready</th><td>'.(offer_block_editor_ready()?'OK':'FEHLT / nicht vollständig').'</td></tr></table><p><a class="uk-button uk-button-default" href="/admin/offers">Zur Angebotsliste</a></p></div>';
page_end();
