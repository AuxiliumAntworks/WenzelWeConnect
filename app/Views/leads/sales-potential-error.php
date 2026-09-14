<?php declare(strict_types=1);page_start('Lead nicht gespeichert'); ?>
<div class="wc-section"><div class="wc-section__body"><p class="uk-alert-danger" role="alert"><?= e($message) ?></p><p>Bitte zur Eingabe zurückkehren und die Angaben prüfen.</p><button class="wc-button wc-button--secondary" type="button" onclick="history.back()"><span uk-icon="arrow-left"></span> Zur Eingabe zurück</button></div></div>
<?php page_end(); ?>
