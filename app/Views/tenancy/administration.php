<?php
use App\Admin\Ui;
page_start('Mandanten & Rechte','Rollen, persönliche Ausnahmen und Angebotsumfang verwalten.');
?>
<div class="wc-stack wc-stack--vertical">
<nav class="wc-stack" aria-label="Mandantenpflege"><?= Ui::button('Mandantenpflege','/system/settings/tenants','secondary','world') ?></nav>
<?= Ui::alert('Diese Verwaltung ist lokal verfügbar. Die neuen Rechte wirken in den bereits angeschlossenen Angebots-Lesewegen. Weitere Module und schreibende Aktionen werden noch angeschlossen.','info','Lokale Rechteverwaltung') ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Mandant wählen</h2></div></header><div class="wc-section__body wc-stack">
<?php foreach($contexts as $context): ?><?= Ui::button($context['name'],'/system/settings/tenant-rights?'.http_build_query(['tenant'=>$context['tenant_id'],'user'=>$userId]),'secondary','world') ?><?php endforeach; ?>
</div></section>
<?php if($panel): $manageActions=(int)$panel['context']['max_access_level']===3; ?>
<?= Ui::badge($panel['context']['name'],'neutral','world') ?>
<nav class="wc-stack" aria-label="Rechtebereiche">
<?= Ui::button('Datenstufen und Ausnahmen','/system/tenant-permissions?tenant='.$tenant.'&scope=offers','secondary','users') ?>
<?php if($manageActions): ?><?= Ui::button('Außendienst: eigene oder alle','/system/tenant-offer-settings?tenant='.$tenant,'secondary','settings') ?><?= Ui::button('Rollenentwürfe','/system/tenant-role-actions?tenant='.$tenant,'secondary','file-edit') ?><?php endif; ?>
</nav>
<?php if(!$userId): ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Rollen · Angebote</h2></div></header><div class="wc-section__body">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Rolle</th><th>Datenstufe</th><th>Funktionsrechte</th></tr></thead><tbody>
<?php foreach($panel['roles'] as $role): ?><tr><td data-label="Rolle"><?= e($role['name']) ?></td><td data-label="Datenstufe"><?= e(['Kein Zugriff','Nur Info','Lesen','Schreiben'][(int)($role['access_level']??0)]) ?></td><td data-label="Funktionsrechte"><?php if($manageActions): ?><?= Ui::button($role['own_role']?'Eigene Rolle ansehen':'Rechte einstellen','/system/tenant-actions?'.http_build_query(['tenant'=>$tenant,'type'=>'role','subject'=>$role['id']]),'secondary','settings') ?><?php else: ?>Delegation für Aktionsrechte erforderlich<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></section>
<?php endif; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Benutzer · Persönliche Ausnahmen</h2></div></header><div class="wc-section__body">
<p class="wc-field__help">Persönliche Ausnahmen ersetzen den Rollenstandard der jeweiligen Aktion. Mandant, Datenstufe und Objektumfang bleiben zusätzlich erforderlich. Angezeigt werden bis zu 200 aktive Mitgliedschaften.</p>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Benutzer</th><th>Kontostatus</th><th>Funktionsrechte</th></tr></thead><tbody>
<?php foreach($panel['users'] as $user): ?><tr><td data-label="Benutzer"><?= e($user['name']) ?></td><td data-label="Kontostatus"><?= e(['active'=>'Aktiv','locked'=>'Gesperrt','disabled'=>'Deaktiviert','invited'=>'Eingeladen'][$user['status']] ?? $user['status']) ?></td><td data-label="Funktionsrechte"><?php if($manageActions): ?><?= Ui::button('Rechte und Ausnahmen','/system/tenant-actions?'.http_build_query(['tenant'=>$tenant,'type'=>'user','subject'=>$user['id']]),'secondary','user') ?><?php else: ?>Delegation für Aktionsrechte erforderlich<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></div></section>
<?php endif; ?></div><?php page_end(); ?>
