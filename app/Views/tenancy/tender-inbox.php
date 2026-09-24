<?php $stateLabels=['open'=>'Offen','accepted'=>'Ergebnis übernommen','review'=>'Meine Anfragen mit Antwort','withdrawn'=>'Zurückgezogen'];use App\Admin\Ui; page_start('Meine Preisabfragen','Ausschreibungen'); ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Meine Preisabfragen</h2><?= Ui::button('Ausschreibungen','/system/tenders?'.http_build_query(['tenant'=>$tenant]),'secondary') ?></header><div class="wc-section__body">
<p>Ihre internen Preisabfragen im aktiven Mandanten. „Meine Anfragen mit Antwort“ zeigt selbst erstellte Anfragen, deren Ergebnisübernahme noch aussteht.</p>
<form method="get" class="wc-stack"><input type="hidden" name="tenant" value="<?= (int)$tenant ?>">
<?= Ui::textField('q','Betreff, Ausschreibung oder Unternehmen',$q,['maxlength'=>120]) ?>
<label class="wc-field" for="inbox-state"><span class="wc-field__label">Status</span><select class="wc-select" id="inbox-state" name="state"><option value="open"<?= $state==='open'?' selected':'' ?>>Offen</option><option value="accepted"<?= $state==='accepted'?' selected':'' ?>>Ergebnis übernommen</option><option value="review"<?= $state==='review'?' selected':'' ?>>Meine Anfragen mit Antwort</option><option value="withdrawn"<?= $state==='withdrawn'?' selected':'' ?>>Zurückgezogen</option></select></label>
<?= Ui::button('Anzeigen','','secondary','search',['type'=>'submit']) ?></form>
<p role="status"><?= (int)$result['count'] ?> Preisabfragen · <?= $stateLabels[$state] ?></p>
<?php if(!$result['rows']): ?><p>Keine Preisabfragen für diese Auswahl.</p><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table" data-tender-inbox><thead><tr><th>Betreff</th><th>Ausschreibung</th><th>Unternehmen</th><th>Rückmeldefrist</th></tr></thead><tbody>
<?php foreach($result['rows'] as $item): ?><tr><td><a href="/system/tenders/requests?<?= e(http_build_query(['tenant'=>$tenant,'id'=>$item['tender_id'],'conversation'=>$item['id']])) ?>"><?= e($item['reference_text']) ?></a></td><td><?= e($item['tender_title']) ?></td><td><?= e($item['customer_name']) ?></td><td><?= e($item['internal_due_at']?date('d.m.Y H:i',strtotime($item['internal_due_at'])):'—') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<div class="wc-stack">
<?php if($page>1): ?><?= Ui::button('Zurück','/system/tenders/inbox?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'state'=>$state,'page'=>$page-1]),'secondary') ?><?php endif; ?>
<?php if($page*25<$result['count']): ?><?= Ui::button('Weiter','/system/tenders/inbox?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'state'=>$state,'page'=>$page+1]),'secondary') ?><?php endif; ?>
</div></div></section><?php page_end(); ?>
