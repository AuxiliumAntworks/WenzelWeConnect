<?php
declare(strict_types=1);
page_start('Angebotsbausteine noch nicht installiert', 'Die Datenbanktabellen für Angebotsbausteine fehlen noch.');
echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die Baustein-Migration ausführen.</p></div>';
echo '<div class="w-form-panel"><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/007_offer_document_blocks.sql</pre></div>';
page_end();
