<?php
declare(strict_types=1);

page_back_action($backUrl,$backLabel);
page_start('Kooperationsvereinbarung nicht verfügbar','Das PDF konnte nicht erzeugt werden.');
echo '<div class="uk-alert-danger" uk-alert><strong>Kooperationsvereinbarung konnte nicht erzeugt werden.</strong><br>'.e($message).'<br><span class="w-small">Fehlerreferenz: '.e($reference).'</span></div>';
page_end();
