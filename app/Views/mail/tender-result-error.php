<?php
declare(strict_types=1);
page_back_action($backUrl,'Zurück zu WeMail');
page_start('Mailzuordnung nicht möglich');
echo '<div class="uk-alert-danger" role="alert">'.e($error).'</div>';
page_end();
