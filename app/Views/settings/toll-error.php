<?php
page_back_action($returnUrl,'Zurück zu den Einstellungen');
page_start($title);
?>
<div class="uk-alert-danger" role="alert"><?= e($message) ?></div>
<?php page_end(); ?>
