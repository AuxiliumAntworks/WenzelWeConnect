<?php
use App\Admin\Ui;
use App\Services\LeadCatalogService;
page_start('Lead', $lead['subject']);
?>
<div class="wc-stack wc-stack--vertical">
<div class="wc-stack">
<?= Ui::button('Zur Leadliste','/system/leads?tenant='.(int)$tenant,'secondary','list') ?>
<?php if (!empty($canEdit)): ?>
<?= Ui::button('Bearbeiten','/system/leads/edit?'.http_build_query(['id'=>$lead['id'],'tenant'=>$tenant]),'primary','pencil') ?>
<?php endif; ?>
<?= Ui::button('Zum Unternehmen','/system/customers/show?'.http_build_query(['id'=>$lead['customer_id'],'tenant'=>$tenant]).'#customer-leads-activities','secondary','arrow-left') ?>
<?php if ($lead['offer_id']): ?>
<?= Ui::button('Angebot öffnen','/system/offers/show?'.http_build_query(['id'=>$lead['offer_id'],'tenant'=>$tenant]),'secondary','file-text') ?>
<?php endif; ?>
</div>
<section class="wc-section">
<header class="wc-section__header"><h2 class="wc-section__title">Lead</h2></header>
<div class="wc-section__body">
<dl>
<dt>Betreff</dt><dd><?= e($lead['subject']) ?></dd>
<dt>Art</dt><dd><?= e(LeadCatalogService::typeLabel($lead['lead_type_code'])) ?></dd>
<dt>Status</dt><dd><?= e($statusLabel) ?></dd>
<dt>Datum</dt><dd><?= e($lead['activity_at'] ? date('d.m.Y H:i',strtotime($lead['activity_at'])) : '—') ?></dd>
</dl>
</div>
</section>
<section class="wc-section">
<header class="wc-section__header"><h2 class="wc-section__title">Beschreibung</h2></header>
<div class="wc-section__body"><p><?= nl2br(e($lead['description'] ?: 'Keine Beschreibung vorhanden.')) ?></p></div>
</section>
</div>
<?php page_end(); ?>
