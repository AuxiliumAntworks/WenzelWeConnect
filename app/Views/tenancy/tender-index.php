<?php use App\Admin\Ui; page_start('Ausschreibungen','Ausschreibungen'); ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Ausschreibungen</h2><?php if($canWrite): ?><?= Ui::button('Neue Ausschreibung','/system/tenders/create?'.http_build_query(['tenant'=>$tenant]+($customerId?['customer_id'=>$customerId]:[])),'primary','plus') ?><?php endif; ?></header><div class="wc-section__body">
<p><?= Ui::button('Meine Freigaben','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant]),'secondary') ?> <?= Ui::button('Meine Preisabfragen','/system/tenders/inbox?'.http_build_query(['tenant'=>$tenant]),'secondary') ?></p>
<form method="get" class="wc-stack"><?php if($customerId): ?><input type="hidden" name="customer_id" value="<?= (int)$customerId ?>"><?php endif; ?><input type="hidden" name="tenant" value="<?= (int)$tenant ?>"><?= Ui::textField('q','Titel oder Unternehmen',$q,['maxlength'=>120]) ?><?= Ui::button('Suchen','','secondary','search',['type'=>'submit']) ?></form>
<p><?= (int)$result['count'] ?> Ausschreibungen</p>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Titel</th><th>Unternehmen</th><th>Status</th><th>Einreichfrist</th></tr></thead><tbody>
<?php foreach($result['rows'] as $row): ?><tr><td><a href="/system/tenders/show?<?= e(http_build_query(['tenant'=>$tenant,'id'=>$row['id']])) ?>"><?= e($row['title']) ?></a></td><td><?= e($row['customer_name']) ?></td><td><?= e($statuses[$row['status_code']]??$row['status_code']) ?></td><td><?= e($row['submission_deadline']?date('d.m.Y H:i',strtotime($row['submission_deadline'])):'—') ?></td></tr><?php endforeach; ?>
</tbody></table></div><div class="wc-stack">
<?php if($page>1): ?><?= Ui::button('Zurück','/system/tenders?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'page'=>$page-1]+($customerId?['customer_id'=>$customerId]:[])),'secondary') ?><?php endif; ?>
<?php if($page*25<$result['count']): ?><?= Ui::button('Weiter','/system/tenders?'.http_build_query(['tenant'=>$tenant,'q'=>$q,'page'=>$page+1]+($customerId?['customer_id'=>$customerId]:[])),'secondary') ?><?php endif; ?></div>
</div></section><?php page_end(); ?>
