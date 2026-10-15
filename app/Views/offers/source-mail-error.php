<?php
declare(strict_types=1);
page_start('Originalmail nicht verfügbar', 'Die gespeicherte E-Mail konnte nicht geladen werden.');
echo '<div class="uk-alert-danger" uk-alert>'.e((string)$message).'</div>';
page_end();
