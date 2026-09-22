<?php use App\Admin\Ui; ?>
<section id="customer-leads-activities" class="wc-section w-tab-panel" data-customer-tab-panel="leads" role="tabpanel" aria-labelledby="customer-tab-button-leads" hidden>
<header class="wc-section__header"><h3 class="wc-section__title">Leads & Aktivitäten</h3></header><div class="wc-section__body">
<p class="wc-field__help"><?= count($customerLeads) ?> von <?= (int)$customerLeadCount ?> sichtbaren Einträgen des aktiven Mandanten geladen.</p>
<?php if(!empty($canCreateTenantLead)): ?>
<?= Ui::button('Lead anlegen','/system/leads/create?'.http_build_query(['customer_id'=>$id,'tenant'=>$offerContext['tenant']]),'primary','plus') ?>
<?php endif; ?>
<?php if(!$customerLeads): ?>
<?= Ui::emptyState('Keine sichtbaren Leads','Für dieses Unternehmen sind im aktiven Mandanten keine Leads für dich sichtbar.','comments') ?>
<?php else: ?>
<?= Ui::textField('tenant_lead_search','Leads durchsuchen','',['type'=>'search','data-tenant-lead-search'=>'1'],'Filtert die geladenen Einträge.') ?>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Datum</th><th>Betreff</th><th>Status</th></tr></thead><tbody>
<?php foreach($customerLeads as $lead): $status=$leadStatusLabels[$lead['status_code']]??$lead['status_code']; ?>
<tr data-tenant-lead-row data-search="<?= e(mb_strtolower($lead['subject'].' '.$status,'UTF-8')) ?>"><td><?= e($lead['activity_at']?date('d.m.Y H:i',strtotime($lead['activity_at'])):'—') ?></td><td><a href="/system/leads/show?<?= e(http_build_query(['id'=>(int)$lead['id'],'tenant'=>(int)$offerContext['tenant']])) ?>"><?= e($lead['subject']) ?></a></td><td><?= e($status) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><p data-tenant-lead-empty hidden>Keine passenden Leads gefunden.</p>
<?php endif; ?>
</div></section>
<script src="/assets/admin/customer-tenant-leads.js" defer></script>
