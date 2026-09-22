<?php use App\Admin\Ui; ?>
<section id="customer-tab-panel-revenue" class="wc-section w-tab-panel" data-customer-tab-panel="revenue" role="tabpanel" aria-labelledby="customer-tab-button-revenue" hidden>
<header class="wc-section__header"><h3 class="wc-section__title">Umsätze</h3></header><div class="wc-section__body">
<p class="wc-field__help">Nur dieses Unternehmen im aktiven Mandanten. Währungen werden getrennt ausgewiesen. <?= (int)$tenantRevenue['count'] ?> Buchungen im gewählten Zeitraum.</p>
<nav class="wc-stack" aria-label="Umsatzzeitraum">
<?php foreach(['all'=>'Gesamt']+array_combine(array_map('strval',$tenantRevenue['years']),array_map('strval',$tenantRevenue['years'])) as $year=>$label): ?>
<?= Ui::button($label,'/system/customers/show?'.http_build_query(['id'=>$id,'tenant'=>$offerContext['tenant'],'revenue_year'=>$year]).'#customer-tab-revenue',(string)$year===$tenantRevenue['selection']?'primary':'secondary') ?>
<?php endforeach; ?>
</nav>
<?php if(!$tenantRevenue['currencies']): ?>
<?= Ui::emptyState('Keine sichtbaren Umsätze','Im gewählten Zeitraum sind keine berechtigten Buchungen vorhanden.','database') ?>
<?php else: ?>
<?php foreach(['currencies'=>'Gesamt je Währung','sources'=>'Nach Quelle und Währung'] as $key=>$heading): ?>
<h4><?= e($heading) ?></h4><div class="wc-table-wrap"><table class="wc-table"><thead><tr><?php if($key==='sources'): ?><th>Quelle</th><?php endif; ?><th>Währung</th><th>Buchungen</th><th>Umsatz</th><th>Kosten</th><th>Deckungsbeitrag</th></tr></thead><tbody>
<?php foreach($tenantRevenue[$key] as $row): ?>
<tr><?php if($key==='sources'): ?><td><?= e(\App\Services\RevenueReportingService::sourceLabel($row['source'])) ?></td><?php endif; ?><td><?= e($row['currency_code']) ?></td><td><?= (int)$row['booking_count'] ?></td><?php foreach(['revenue','costs','contribution_margin'] as $field): ?><td><?= e(number_format((float)$row[$field],2,',','.')) ?></td><?php endforeach; ?></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?>
<?php endif; ?>
</div></section>
