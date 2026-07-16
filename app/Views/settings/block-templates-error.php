<?php
/** @var string $title */
/** @var string $message */
/** @var string $returnUrl */
\page_start($title, 'Datenbankfehler');
?>
<div class="uk-alert-danger" uk-alert><h3>Aktion fehlgeschlagen</h3><p><?= e($message) ?></p></div>
<p><a class="uk-button uk-button-default" href="<?= e($returnUrl) ?>">Zurück zur Vorlage</a></p>
<?php \page_end(); ?>
