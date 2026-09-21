<?php
use App\Admin\Ui;
page_start('Angebote · Mandantenprüfung','Angebote im ausdrücklich gewählten Mandanten.');
$listPath = $listPath ?? '/admin/tenant-offers';
$base=$listPath.'?tenant='.(int)$tenantId;
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Diese lokale Prüfansicht zeigt nur Angebotsgrunddaten. Die vollständige Detailansicht sowie Bearbeiten, Versand und Dateien sind noch nicht an die Mandantenprüfung angeschlossen.','info','Lokaler Lesepilot') ?>
<div class="wc-stack"><?= Ui::badge($tenant['name'],'neutral','world') ?><?= Ui::button('Rollenstandards','/admin/tenant-role-actions?tenant='.(int)$tenantId,'secondary','settings') ?></div>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= $offer?'Angebotsgrunddaten':'Angebotsübersicht' ?></h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<?php if($offer): ?>
<dl><dt>Angebotsnummer</dt><dd><?= e($offer['offer_number']) ?></dd><dt>Titel</dt><dd><?= e($offer['title']) ?></dd><dt>Kunde</dt><dd><?= e($offer['customer_name']) ?></dd><dt>Status</dt><dd><?= e($offer['status']) ?></dd></dl>
<?= Ui::button('Zur Übersicht',$base,'secondary','arrow-left') ?>
<?php else: ?>
<form method="get" action="<?= e($listPath) ?>" class="wc-stack"><input type="hidden" name="tenant" value="<?= (int)$tenantId ?>"><?= Ui::textField('q','Angebot oder Kunde',$query,['maxlength'=>200]) ?><?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?></form>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Angebot</th><th>Titel</th><th>Kunde</th><th>Status</th></tr></thead><tbody>
<?php foreach($page['rows'] as $row): ?><tr><td data-label="Angebot"><a href="<?= e($base.'&id='.(int)$row['id']) ?>"><?= e($row['offer_number']) ?></a></td><td data-label="Titel"><?= e($row['title']) ?></td><td data-label="Kunde"><?= e($row['customer_name']) ?></td><td data-label="Status"><?= e($row['status']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if(!$page['rows']): ?><?= Ui::emptyState('Keine Angebote','Keine zugänglichen Angebote für diese Suche.','file-text') ?><?php endif; ?>
<?php if($page['more']): ?><?= Ui::button('Weitere Angebote',$base.'&'.http_build_query(['after'=>$page['next'],'q'=>$query]),'secondary','arrow-right') ?><?php endif; ?>
<p class="wc-field__help">Bis zu 50 Angebote pro Seite. Nicht zugeordnete oder im Papierkorb liegende Angebote werden nicht angezeigt.</p>
<?php endif; ?></div></section></div><?php page_end(); ?>
