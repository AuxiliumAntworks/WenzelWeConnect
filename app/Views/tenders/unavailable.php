<?php
declare(strict_types=1);
\page_start($title ?? 'Ausschreibung bearbeiten', 'Ausschreibung auswählen');
?>
<div class="uk-alert uk-alert-warning" role="alert"><?= \e($message) ?></div>
<p><a class="uk-button uk-button-default" href="/system/tenders">Zur Ausschreibungsübersicht</a></p>
<?php \page_end(); ?>
