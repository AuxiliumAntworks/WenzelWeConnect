<?php
declare(strict_types=1);

\page_start('Matrix-Import testen / Fehler', 'CSV-/Excel-Import prüfen.');
echo '<div class="uk-alert-danger" uk-alert><strong>CSV konnte nicht getestet werden.</strong><br>'.nl2br(\e($error)).'</div>';
echo '<a class="uk-button uk-button-default" href="/system/settings/tariff-matrix?set_id='.(int)$setId.'">Zurück zur Matrix</a>';
\page_end();
