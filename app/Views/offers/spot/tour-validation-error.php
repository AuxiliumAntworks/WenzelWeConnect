<?php page_start('Tour prüfen', 'Der Baustein wurde nicht gespeichert.'); ?>
<div class="uk-card uk-card-default uk-card-body w-card">
    <div class="uk-alert-warning" role="alert"><?= e($message) ?></div>
    <p>Bitte mit der Zurück-Funktion des Browsers zur Eingabe zurückkehren und die Tourangaben korrigieren.</p>
    <a class="uk-button uk-button-default" href="/system/offers/block-edit/?offer_id=<?= (int)$offerId ?>&amp;id=<?= (int)$blockInstanceId ?>">Gespeicherten Baustein neu laden</a>
</div>
<?php page_end(); ?>
