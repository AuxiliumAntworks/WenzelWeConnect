<?php page_back_action('/system','Zurück zum Dashboard');page_start('System-News','',kicker:'News');echo \App\Admin\Ui::alert($error??'News sind noch nicht eingerichtet.','warning');page_end(); ?>
