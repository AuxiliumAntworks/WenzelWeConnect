<?php
use App\Admin\Ui;
if(empty($smsPermissionRows))return;
?>
<section class="wc-section uk-margin-top" id="sms-permissions">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">SMS-Berechtigungen</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if(isset($_GET['sms_saved']))alert_saved(); ?>
<p class="uk-margin-remove">Ohne Einsicht in fremde SMS sieht der Benutzer nur seine eigenen. Ein aktiver globaler Sysadmin hat Vollzugriff.</p>
<?php foreach($smsPermissionRows as $row): ?>
<form method="post" action="/system/users/sms-permissions" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach($row['fields'] as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<h3 class="uk-margin-remove"><?= e($row['name']) ?></h3>
<?php if($row['membership']!=='active'): ?><p class="uk-margin-remove">Mandantenzuordnung inaktiv. Bestehende Rechte sind nicht wirksam.</p><?php endif; ?>
<div class="wc-form-grid">
<div class="wc-field"><label><input class="uk-checkbox" type="checkbox" name="can_send" value="1"<?= (int)$row['can_send']?' checked':'' ?>> Darf SMS senden</label></div>
<div class="wc-field"><label><input class="uk-checkbox" type="checkbox" name="view_others" value="1"<?= (int)$row['view_others']?' checked':'' ?>> Darf SMS anderer Benutzer sehen</label></div>
</div>
<div class="wc-stack"><?= Ui::button('SMS-Rechte speichern','','secondary','check',['type'=>'submit']) ?></div>
</form><?php endforeach; ?>
</div></section>
