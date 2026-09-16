<?php
    page_start('Angebotstool noch nicht installiert', 'Die Datenbanktabellen für Angebote fehlen noch.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die Angebots-Migration ausführen. Danach funktioniert der Angebotsbereich.</p></div>';
    echo '<div class="w-form-panel"><h2 class="w-card-title">Auszuführender Befehl</h2><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/006_offer_tool_preparation.sql</pre>';
    echo '<p class="w-card-subtitle">Wenn die Migration bereits ausgeführt wurde, bitte prüfen, ob sie gegen die richtige Datenbank <strong>wenzel_db</strong> gelaufen ist.</p></div>';
    page_end();

