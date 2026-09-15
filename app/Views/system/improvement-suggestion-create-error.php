<?php
\page_start('Verbesserungsvorschlag konnte nicht gespeichert werden','Bitte Eingaben und Systemvoraussetzungen prüfen.');
?>
<div class="uk-alert-danger" uk-alert><strong><?= \e($message) ?></strong>
    <div class="w-small uk-margin-small-top">Fehlerreferenz: <code><?= \e($errorReference) ?></code></div>
    <div class="w-small uk-margin-small-top">Übertragung: Titel <?= (int)$diagnostics['subject_length'] ?> Zeichen · Beschreibung <?= (int)$diagnostics['suggestion_description_length'] ?>/<?= (int)$diagnostics['description_payload_length'] ?>/<?= (int)$diagnostics['description_length'] ?> Zeichen · Request <?= (int)$diagnostics['content_length'] ?> Byte</div>
</div>
<p><a class="uk-button uk-button-default" href="<?= \e($returnUrl) ?>">Zurück zur vorherigen Seite</a></p>
<?php \page_end();
