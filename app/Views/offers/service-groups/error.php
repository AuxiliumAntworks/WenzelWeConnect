<?php
page_back_action($serviceGroupReturnUrl ?? ('/system/offers/show?id='.$offerId.'#offer-blocks'),'Zurück zum Angebot');
page_start('Leistungsgruppen','Änderung nicht gespeichert');
?>
<div class="uk-alert-danger" role="alert"><?= e($error) ?></div>
<p>Die vorhandenen Bausteine wurden nicht verändert. Bitte die Auswahl in der Angebotsansicht prüfen.</p>
<?php page_end(); ?>
