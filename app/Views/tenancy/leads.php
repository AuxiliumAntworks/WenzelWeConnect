<?php
use App\Admin\Ui;
use App\Services\LeadCatalogService;
page_start('Leads','Leads im aktiven Mandanten');
$base='/system/leads?'.http_build_query(['tenant'=>$tenant]);
?>
<section class="wc-section">
<header class="wc-section__header"><h2 class="wc-section__title">Leads</h2>
<?= Ui::button('Auswertung','/system/leads/statistics?tenant='.(int)$tenant,'secondary','table') ?>
<?php if($canCreate): ?><?= Ui::button('Lead anlegen','/system/leads/create?tenant='.(int)$tenant,'primary','plus') ?><?php endif; ?>
</header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<form method="get" action="/system/leads" class="wc-stack">
<input type="hidden" name="tenant" value="<?= (int)$tenant ?>">
<?= Ui::textField('q','Betreff, Unternehmen oder Kundennummer',$query,['maxlength'=>120,'type'=>'search']) ?>
<label class="wc-field" for="tenant-lead-status"><span class="wc-field__label">Status</span><select id="tenant-lead-status" class="wc-select" name="status"><option value="">Alle Status</option>
<?php foreach($statuses as $key=>$label): ?><option value="<?= e($key) ?>" <?= $status===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
</select></label>
<?= Ui::button('Filtern','','secondary','search',['type'=>'submit']) ?>
<?= Ui::button('Zurücksetzen',$base,'secondary') ?>
</form>
<p class="wc-field__help" data-tenant-lead-total><?= (int)$page['count'] ?> sichtbare Treffer · <?= count($page['rows']) ?> auf dieser Seite</p>
<?php if(!$page['rows']): ?>
<?= Ui::emptyState('Keine sichtbaren Leads','Für diese Suche sind im aktiven Mandanten keine Leads für dich sichtbar.','comments') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive" data-tenant-lead-list><thead><tr><th>Betreff</th><th>Unternehmen</th><th>Art</th><th>Status</th><th>Datum</th></tr></thead><tbody>
<?php foreach($page['rows'] as $row): ?>
<tr>
<td data-label="Betreff"><a href="/system/leads/show?<?= e(http_build_query(['id'=>(int)$row['id'],'tenant'=>$tenant])) ?>"><?= e($row['subject']) ?></a></td>
<td data-label="Unternehmen"><?= e($row['customer_name']) ?><div class="wc-field__help"><?= e($row['main_customer_number']) ?></div></td>
<td data-label="Art"><?= e(LeadCatalogService::typeLabel($row['lead_type_code'])) ?></td>
<td data-label="Status"><?= e(LeadCatalogService::label($statuses,$row['status_code'])) ?></td>
<td data-label="Datum"><?= e($row['activity_at']?date('d.m.Y H:i',strtotime($row['activity_at'])):'—') ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<div class="wc-stack">
<?php if($after): ?><?= Ui::button('Zur ersten Seite',$base.'&'.http_build_query(['q'=>$query,'status'=>$status]),'secondary','arrow-left') ?><?php endif; ?>
<?php if($page['more']): ?><?= Ui::button('Weitere Leads',$base.'&'.http_build_query(['q'=>$query,'status'=>$status,'after'=>$page['next']]),'secondary','arrow-right') ?><?php endif; ?>
</div>
</div></section>
<?php page_end(); ?>
