<?php
use App\Admin\Ui;
page_back_action('/system/settings/mail?tenant='.$tenant,'Maileinstellungen');
page_start('Absenderpostfächer', 'Microsoft-Absender je Mandant ausdrücklich freigeben oder widerrufen.', compact: true);
?>
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandanten">
<?php foreach($panel['contexts'] as $context): ?><a class="w-tab-button" href="/system/settings/mail-senders?tenant=<?= (int)$context['id'] ?>"<?= (int)$context['id']===$tenant?' aria-current="page"':'' ?>><?= e($context['name']) ?></a><?php endforeach; ?>
</nav></div>
<div class="wc-stack wc-stack--vertical">
<?php if($error!==''): ?><?= Ui::alert($error,'warning','Postfachfreigabe nicht gespeichert') ?><?php endif; ?>
<?php if(isset($_GET['saved'])): alert_saved(); endif; ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($panel['target']['name']) ?> · Absenderpostfächer</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<p>Eine Freigabe gilt nur für das angezeigte Postfach und dessen Benutzer. Microsoft-Senderechte bleiben erforderlich. Ein aktiver Sysadmin darf seine eigenen Microsoft-Postfächer auch ohne Zuordnung verwenden.</p>
<?= Ui::alert('Hier werden die Zuordnungen für die mandantengebundene Absenderauswahl vorbereitet. Der bestehende Angebotsversand wird dadurch noch nicht umgestellt.','info','Vorbereitung der Angebotsumstellung') ?>
<?php if(!$panel['rows']): ?>
<p>Für die Benutzer dieses Mandanten sind noch keine Microsoft-Postfächer vorhanden.</p>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
<thead><tr><th>Benutzer / Microsoft-Konto</th><th>Absenderpostfach</th><th>Mandantenfreigabe</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($panel['rows'] as $row): ?>
<tr>
<td data-label="Benutzer / Microsoft-Konto"><?= e($row['user_name']) ?><br><span class="w-muted"><?= e($row['connection_email']) ?></span></td>
<td data-label="Absenderpostfach"><?= e($row['display_name']) ?><br><?= e($row['mailbox_address']) ?></td>
<td data-label="Mandantenfreigabe">
<?= e($row['effective']?'Freigegeben':((int)$row['is_allowed']===1?'Freigabe derzeit nicht wirksam':'Nicht freigegeben')) ?>
<?php if(!$row['eligible']): ?><p class="wc-field__help">Benutzer, Mandantenzugehörigkeit oder Microsoft-Senderecht nicht verfügbar.</p>
<?php elseif((int)$row['is_allowed']===1&&!$row['effective']): ?><p class="wc-field__help">Die Postfachidentität wurde geändert. Erneute Freigabe erforderlich.</p><?php endif; ?>
</td>
<td data-label="Aktion">
<?php if((bool)$panel['target']['can_write']): ?>
<form method="post" action="/system/settings/mail-senders?tenant=<?= $tenant ?>">
<?= csrf_field() ?><?php foreach($row['fields'] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-stack">
<?php if($row['eligible']&&!$row['effective']): ?><?= Ui::button('Freigeben','','secondary','check',['type'=>'submit','name'=>'operation','value'=>'allow']) ?><?php endif; ?>
<?php if((int)$row['is_allowed']===1): ?><?= Ui::button('Widerrufen','','danger','close',['type'=>'submit','name'=>'operation','value'=>'revoke']) ?><?php endif; ?>
</div></form>
<?php else: ?>Nur Lesen<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div></section>
</div>
<?php page_end(); ?>
