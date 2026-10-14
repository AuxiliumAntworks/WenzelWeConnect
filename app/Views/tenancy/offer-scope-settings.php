<?php
use App\Admin\Ui;
use App\Tenancy\OfferScopeSettings;
page_start('Angebotseinstellungen · Kundenbetreuer','Zugriff auf eigene und andere Angebote festlegen.');
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Der Angebotsumfang gilt in den angeschlossenen mandantenbezogenen Angebotswegen. Weitere Systembereiche behalten ihre bestehenden Zugriffsregeln.','info','Angebotsumfang') ?>
<div class="wc-stack"><?= Ui::badge($panel['context']['name'],'neutral','world') ?><?php if(\App\Tenancy\OfferReadMode::enabled()): ?><?= Ui::button('Angebote prüfen','/system/offers?tenant='.(int)$tenant,'secondary','file-text') ?><?php endif; ?><?= Ui::button('Rollenrechte','/system/tenant-role-actions?tenant='.(int)$tenant,'secondary','settings') ?></div>
<?php if($error!==''): ?><?= Ui::alert($error,'danger','Änderung nicht gespeichert') ?><?php elseif(isset($_GET['saved'])): Ui::alertSaved(); endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Datenumfang Kundenbetreuer</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p>Ein Angebot ist eigen, wenn der Benutzer es erstellt hat oder ausdrücklich als zuständiger Kundenbetreuer zugeordnet ist.</p>
<p>Die Einstellung gilt nur innerhalb dieses Mandanten. Aktionsrechte und fachliche Freigaben gelten zusätzlich. Weitere zugewiesene Rollen können einen größeren Datenumfang erlauben.</p>
<?php if($panel['role']['own_role']): ?><?= Ui::badge('Eigener Rollenumfang: nicht bearbeitbar','neutral','lock') ?><?php else: ?>
<form method="post" action="/system/tenant-offer-settings" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><input type="hidden" name="context" value="<?= e($fields['context']) ?>"><input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<div class="wc-field"><label class="wc-field__label" for="sales-offer-scope">Eigene und andere Angebote</label><?= Ui::dropdown('mode',OfferScopeSettings::MODES,$panel['role']['scope_mode'],'sales-offer-scope') ?></div>
<?= Ui::button('Einstellung speichern','','secondary','check',['type'=>'submit']) ?>
</form><?php endif; ?>
<p class="wc-field__help">„Alle lesen, nur eigene bearbeiten“ erlaubt bei anderen Angeboten nur lesende Aktionen. Versand, Kommentare, Statusänderungen und weitere schreibende Aktionen bleiben dort gesperrt.</p>
</div></section></div><?php page_end(); ?>
