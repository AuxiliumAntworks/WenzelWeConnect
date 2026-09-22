<?php \page_start('PDF mit Dokumenten konnte nicht erstellt werden','Mindestens ein gespeichertes Dokument konnte nicht verarbeitet werden.'); ?>
<div class="uk-alert-danger" uk-alert><strong>PDF-Erstellung fehlgeschlagen.</strong><br><?= e($message) ?><div class="w-small uk-margin-small-top">Fehlerreferenz: <?= e($reference) ?></div></div>
<p><a class="uk-button uk-button-default" href="/system/leads/show?id=<?= (int)$leadId ?>"><span uk-icon="arrow-left"></span> Zurück zum Lead</a></p>
<?php \page_end(); ?>
