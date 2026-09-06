<?php
declare(strict_types=1);
page_start('Baustein-Editor noch nicht installiert', 'Die Baustein-Bearbeitung benötigt ein Datenbankupdate.');
echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt oder wurde unvollständig ausgeführt</h3><p>Bitte die Fix-Migration ausführen. Danach funktionieren Baustein laden und Baustein bearbeiten.</p></div>';
echo '<div class="w-form-panel"><h2 class="w-card-title">Auszuführender Befehl</h2><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/014_fix_offer_block_editor.sql</pre></div>';
page_end();
