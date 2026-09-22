<?php declare(strict_types=1); page_start('Angebot anlegen','Die Angebotsanlage konnte nicht geladen werden.'); ?>
<div class="uk-alert-danger" uk-alert><h3>Angebotsanlage konnte nicht geladen werden</h3><p>Fehlerreferenz: <strong><?= e($reference) ?></strong></p><p><?= e($message) ?></p></div><p><a class="uk-button uk-button-default" href="/system/offers">Zur Angebotsübersicht</a></p>
<?php page_end(); ?>
