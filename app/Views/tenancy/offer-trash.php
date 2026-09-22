<?php use App\Admin\Ui; page_start('Angebotspapierkorb',$tenant['name']); ?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Angebote im Papierkorb werden in den angeschlossenen Angebotsansichten ausgeblendet. Es werden keine Daten oder Dateien gelöscht. Öffentliche Links und weitere Folgewege sind noch gesondert abzusichern.','info','Lokaler Mandantenpilot') ?>
<?= Ui::button('Zur Angebotsübersicht','/system/offers?tenant='.$tenantId,'secondary','arrow-left') ?>
<?php if(isset($_GET['restored'])): Ui::alertSaved(); endif; ?>
<form method="get" action="/system/offers/trash" class="wc-stack"><input type="hidden" name="tenant" value="<?= (int)$tenantId ?>"><?= Ui::textField('q','Suche',$query,['maxlength'=>200]) ?><?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?></form>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Ausgeblendete Angebote</h2></div></header><div class="wc-section__body">
<?php if(!$page['rows']): ?><?= Ui::emptyState('Keine Angebote','Keine zugänglichen Angebote im Papierkorb für diese Suche.','trash') ?><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Angebot</th><th>Kunde</th><th>Ausgeblendet</th><th>Grund</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($page['rows'] as $row): ?><tr><td data-label="Angebot"><?= e($row['offer_number']) ?><br><?= e($row['title']) ?></td><td data-label="Kunde"><?= e($row['customer_name']) ?></td><td data-label="Ausgeblendet"><?= e($row['hidden_at']) ?> · Benutzer #<?= (int)$row['hidden_by'] ?></td><td data-label="Grund"><?= e($row['hidden_reason']??'—') ?></td><td data-label="Aktion">
<?php if(isset($forms[(int)$row['id']])): ?><form method="post" action="/system/offers/restore"><?= csrf_field() ?><?php foreach($forms[(int)$row['id']] as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?><?= Ui::button('Wiederherstellen','','secondary','refresh',['type'=>'submit']) ?></form><?php else: ?><span class="wc-field__help">Kein Wiederherstellungsrecht</span><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if($page['more']): ?><?= Ui::button('Weitere Angebote','/system/offers/trash?'.http_build_query(['tenant'=>$tenantId,'q'=>$query,'after'=>$page['next']]),'secondary','arrow-right') ?><?php endif; ?>
</div></section></div><?php page_end(); ?>
