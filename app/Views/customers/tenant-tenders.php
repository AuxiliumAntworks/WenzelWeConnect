<?php use App\Admin\Ui; ?>
<h3>Ausschreibungen</h3>
<p class="wc-field__help">Ausschreibungen des aktiven Mandanten gemäß deinem Leserecht. <?= count($customerTenders) ?> von <?= (int)$customerTenderCount ?> sichtbaren Einträgen geladen.</p>
<?php if(!$customerTenders): ?>
<?= Ui::emptyState('Keine sichtbaren Ausschreibungen','Für dieses Unternehmen sind im aktiven Mandanten keine Ausschreibungen für dich sichtbar.','file-text') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Ausschreibung</th><th>Status</th><th>Einreichfrist</th></tr></thead><tbody>
<?php foreach($customerTenders as $tenderRow): ?>
<tr id="customer-tender-<?= (int)$tenderRow['id'] ?>"><td><a href="/system/tenders/show?<?= e(http_build_query(['id'=>$tenderRow['id'],'tenant'=>$offerContext['tenant']])) ?>"><?= e($tenderRow['title']) ?></a></td><td><?= e($customerTenderStatusLabels[$tenderRow['status_code']]??$tenderRow['status_code']) ?></td><td><?= e($tenderRow['submission_deadline']?date('d.m.Y H:i',strtotime($tenderRow['submission_deadline'])):'—') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
