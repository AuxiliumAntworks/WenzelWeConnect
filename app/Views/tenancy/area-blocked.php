<?php
use App\Admin\Ui;
page_back_action('/system/tenant-home','Zur Mandanten-Startseite');
page_start('Bereich nicht freigegeben','Dieser Bereich steht im aktuellen Mandanten noch nicht zur Verfügung.');
?>
<?= Ui::alert('Dieser Bereich ist für '.$tenantName.' noch nicht freigegeben. Freigeschaltete Bereiche finden Sie auf der Mandanten-Startseite. Für Bereiche eines anderen Mandanten wechseln Sie dort den Arbeitsmandanten.','warning','Nicht freigegeben') ?>
<?php page_end(); ?>
