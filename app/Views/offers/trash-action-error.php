<?php

if ($restore) {
    page_start('Wiederherstellen fehlgeschlagen', 'Das Angebot konnte nicht aus dem Papierkorb wiederhergestellt werden.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Wiederherstellen fehlgeschlagen</h3><p>'.e($message).'</p></div>';
    echo '<p><a class="uk-button uk-button-default" href="/system/offers/trash">Zum Papierkorb</a></p>';
} else {
    page_start('Angebot ausblenden fehlgeschlagen', 'Das Angebot konnte nicht in den Papierkorb verschoben werden.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Ausblenden fehlgeschlagen</h3><p>'.e($message).'</p></div>';
    echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a> <a class="uk-button uk-button-default" href="/system/offers">Zur Übersicht</a></p>';
}
page_end();
