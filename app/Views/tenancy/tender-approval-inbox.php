<?php use App\Admin\Ui; page_start('Meine Freigaben','Ausschreibungen'); ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Offene Entscheidungen</h2><?= Ui::button('Ausschreibungen','/system/tenders?'.http_build_query(['tenant'=>$tenant]),'secondary') ?></header><div class="wc-section__body">
<p>Hier finden Sie Ausschreibungen im aktiven Mandanten, für die Ihre Entscheidung noch aussteht und Sie aktuell freigabeberechtigt sind.</p>
<form method="get" class="wc-stack"><input type="hidden" name="tenant" value="<?= (int)$tenant ?>"><?= Ui::textField('q','Ausschreibung oder Unternehmen',$q,['maxlength'=>120]) ?><?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?></form>
<p role="status" data-approval-inbox-count><?= (int)$result['count'] ?> offene Entscheidung(en)</p>
<?php if(!$result['rows']): ?><p>Keine offenen Freigaben für diese Auswahl.</p><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table" data-approval-inbox><thead><tr><th>Ausschreibung</th><th>Unternehmen</th><th>Freigaberegel</th><th>Angefordert</th><th>Einreichfrist</th></tr></thead><tbody>
<?php foreach($result['rows'] as $item): ?><tr><td><a href="/system/tenders/approval-workflow?<?= e(http_build_query(['tenant'=>$tenant,'id'=>$item['tender_id']])) ?>"><?= e($item['title']) ?></a></td><td><?= e($item['customer_name']) ?></td><td><?= $item['mode']==='any'?'1 von X':'X von X' ?></td><td><?= e(date('d.m.Y H:i',strtotime($item['created_at']))) ?></td><td><?= e($item['submission_deadline']?date('d.m.Y H:i',strtotime($item['submission_deadline'])):'—') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<div class="wc-stack">
<?php if($page>1): ?><?= Ui::button('Zurück','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'page'=>$page-1]),'secondary') ?><?php endif; ?>
<?php if($page*25<$result['count']): ?><?= Ui::button('Weiter','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'page'=>$page+1]),'secondary') ?><?php endif; ?>
</div></div></section><?php page_end(); ?>
