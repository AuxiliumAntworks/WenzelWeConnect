<?php if(!empty($workflow)): ?>
<section class="wc-section uk-margin-bottom" data-tender-workflow-summary>
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Status und Freigabe</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<div class="wc-form-grid">
<div class="wc-field"><span class="wc-field__label">Ausschreibungsstatus</span><span class="wc-field__value"><?= e($workflow['status']) ?></span></div>
<div class="wc-field"><span class="wc-field__label">Freigabestatus</span><span class="wc-field__value"><?= e($workflow['approval']) ?></span></div>
<div class="wc-field"><span class="wc-field__label">Abgabe</span><span class="wc-field__value"><?= e($workflow['submission']) ?></span></div>
<div class="wc-field"><span class="wc-field__label">Kundenrunde</span><span class="wc-field__value"><?php foreach($workflow['series']['rows'] as $customerRound)if((int)$customerRound['id']===$id)echo (int)$customerRound['number']; ?></span></div>
</div>
<?php if($workflow['legacy']): ?>
<div class="uk-alert-warning" role="status">Der übernommene Status belegt keine interne Freigabe. Es fehlen eine Freigaberunde und dokumentierte Prüferentscheidungen.
<?php if($workflow['legacy_sent']): ?>Historischer Freigabeversand protokolliert am <?= e(date('d.m.Y H:i',strtotime($workflow['legacy_sent']['created_at']))) ?> von <?= e($workflow['legacy_sent']['actor_name']??'nicht mehr verfügbarem Benutzer') ?>.<?php else: ?>Ein früherer Freigabeversand ist im Aktivitätsprotokoll nicht nachgewiesen.<?php endif; ?>
</div>
<?php endif; ?>
<?php if(!empty($workflow['legacy_reopened'])): ?><p>Altstatus zur Bearbeitung geöffnet am <?= e(date('d.m.Y H:i',strtotime($workflow['legacy_reopened']['occurred_at']))) ?> · <?= e($workflow['legacy_reopened']['actor_name']??'Benutzer') ?>: <?= e($workflow['legacy_reopened']['reason']) ?></p><?php endif; ?>
<?php if(count($workflow['series']['rows'])>1): ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Kundenrunde</th><th scope="col">Ausschreibung</th><th scope="col">Status</th><th scope="col">Abgabefrist</th></tr></thead><tbody>
<?php foreach($workflow['series']['rows'] as $customerRound): ?>
<tr><td data-label="Kundenrunde"><?= (int)$customerRound['number'] ?><?= (int)$customerRound['id']===$id?' · Aktuell geöffnet':'' ?></td><td data-label="Ausschreibung"><?php if(!empty($customerRound['trashed'])): ?><?= e($customerRound['title']) ?> · Papierkorb<?php else: ?><a href="<?= e('/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$customerRound['id']])) ?>"><?= e($customerRound['title']) ?></a><?php endif; ?><?php if($customerRound['reason']!==''): ?><p><?= e($customerRound['reason']) ?></p><?php endif; ?></td><td data-label="Status"><?= e(\App\Services\TenderCatalogService::statusLabel($customerRound['status_code'])) ?></td><td data-label="Abgabefrist"><?= $customerRound['submission_deadline']?e(date('d.m.Y H:i',strtotime($customerRound['submission_deadline']))):'Ohne Frist' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
</div></section>
<?php endif; ?>
