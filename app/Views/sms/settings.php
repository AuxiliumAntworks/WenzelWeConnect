<?php
use App\Admin\Ui;
use App\Services\LinkMobilitySmsClient;
page_back_action('/system/settings/offers','Einstellungen');
page_start('SMS-Einstellungen','LINK Mobility · Zugang und Absender je Mandant',compact:true,kicker:'Einstellungen');
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten">
<?php foreach($contexts as $t): ?><a class="w-tab-button" href="/system/settings/sms?tenant=<?= (int)$t['id'] ?>"<?= (int)$t['id']===$tenant?' aria-current="page"':'' ?>><?= e($t['name']) ?></a><?php endforeach; ?>
</nav></div>
<?php if($error!==''): ?><?= Ui::alert($error,'warning','Nicht gespeichert') ?><?php endif; ?>
<?php if(isset($_GET['saved']))alert_saved(); ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">SMS-Zugang</h2></div></header><div class="wc-section__body">
<form method="post" action="/system/settings/sms?tenant=<?= $tenant ?>" class="wc-stack wc-stack--vertical" autocomplete="off">
<?= csrf_field() ?><?php foreach($fields as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<div class="wc-form-grid">
<div class="wc-field"><label for="sms-enabled">Versandfreigabe</label><select id="sms-enabled" class="uk-select" name="enabled"><option value="0"<?= !(int)$values['enabled']?' selected':'' ?>>Deaktiviert</option><option value="1"<?= (int)$values['enabled']?' selected':'' ?>>Aktiviert</option></select></div>
<div class="wc-field"><label for="sms-test">Betriebsmodus</label><select id="sms-test" class="uk-select" name="test_mode"><option value="1"<?= (int)$values['test_mode']?' selected':'' ?>>Test · keine Zustellung</option><option value="0"<?= !(int)$values['test_mode']?' selected':'' ?>>Echtversand · kostenpflichtig</option></select></div>
<div class="wc-field"><label for="sms-endpoint">LINK-Mobility-Plattform</label><select id="sms-endpoint" class="uk-select" name="endpoint"><?php foreach(LinkMobilitySmsClient::ENDPOINTS as $url): ?><option<?= $values['endpoint']===$url?' selected':'' ?>><?= e($url) ?></option><?php endforeach; ?></select></div>
<div class="wc-field"><label for="sms-token">API-Zugangstoken</label><input id="sms-token" class="uk-input" name="token" type="password" autocomplete="new-password" maxlength="2000"><div class="wc-field__help"><?= $values['has_token']?'Zugang hinterlegt. Leer lassen, um ihn beizubehalten.':'Noch kein Zugang hinterlegt.' ?></div></div>
<div class="wc-field"><label for="sms-sender">Absender</label><input id="sms-sender" class="uk-input" name="sender" value="<?= e($values['sender']) ?>"<?= $values['sender_type']==='international'?' required':'' ?> maxlength="30"><div class="wc-field__help">Optional bei dynamischem Absender; leer vergibt LINK Mobility den Absender.</div></div>
<div class="wc-field"><label for="sms-sender-type">Absendertyp</label><select id="sms-sender-type" class="uk-select" name="sender_type"><option value="alphanumeric"<?= $values['sender_type']==='alphanumeric'?' selected':'' ?>>Dynamischer Absender</option><option value="international"<?= $values['sender_type']==='international'?' selected':'' ?>>Rufnummer</option></select><div class="wc-field__help">Rufnummer international; eigener Name maximal 11 Zeichen und im Konto freigegeben.</div></div>
<div class="wc-field"><label for="sms-max">Maximale SMS-Segmente je Nachricht</label><input id="sms-max" class="uk-input" type="number" name="max_segments" min="1" max="10" value="<?= (int)$values['max_segments'] ?>" required></div>
<div class="wc-field"><label for="sms-clear">Zugang entfernen</label><label><input id="sms-clear" class="uk-checkbox" type="checkbox" name="clear_token" value="1"> Gespeicherten API-Zugang löschen</label></div>
</div>
<div class="wc-stack"><?= Ui::button('Speichern','','primary','check',['data-tenant-save' => '', 'type'=>'submit']) ?></div>
</form></div></section>
<script src="/assets/admin/sms-settings.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/sms-settings.js'),0,16) ?>" defer></script>
<?php page_end(); ?>
