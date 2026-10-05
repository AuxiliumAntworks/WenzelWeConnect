<?php
$current=$state['current'];
$designPreviews=$designPreviews??[];$previewTenant=$previewTenant??null;
$code=mb_strtolower((string)($current['code']??''));
$short=match($code){'wenzel'=>'WZ','globalmind'=>'GM','wecombi'=>'WC',default=>mb_strtoupper(mb_substr($code!==''?$code:(string)($current['name']??'—'),0,3))};
?>
<div class="wc-tenant-switch" data-tenant-workspace="<?= (int)($current['id']??0) ?>" data-workspace-user="<?= (int)$actor ?>" data-workspace-revision="<?= e($state['revision']) ?>">
<?php if(count($state['available'])===1&&$current&&!$designPreviews): ?>
<span class="wc-tenant-label" title="Aktiver Arbeitsmandant: <?= e($current['name']) ?>" aria-label="Aktiver Arbeitsmandant: <?= e($current['name']) ?>"><?= e($short) ?></span>
<?php elseif($state['available']||$designPreviews): ?>
<details class="wc-tenant-menu"><summary class="wc-tenant-label" title="<?= e($current['name']??'Mandant wählen') ?>" aria-label="<?= $designPreviews?'Arbeitsmandant und Designvorschau':'Arbeitsmandant wählen' ?>: <?= e($current['name']??'Keine Auswahl') ?>"><?= e($short) ?></summary>
<div class="wc-tenant-dropdown"><strong>Arbeitsmandant wählen</strong>
<?php foreach($state['available'] as $tenant): ?>
<form method="post" action="/system/tenant-switch" data-tenant-switch-form><?= csrf_field() ?><?php foreach($forms[(int)$tenant['id']] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<button class="wc-button wc-button--secondary" type="submit" <?= (int)($current['id']??0)===(int)$tenant['id']?'disabled':'' ?>><?= e($tenant['name']) ?><?= (int)($current['id']??0)===(int)$tenant['id']?' · Aktiv':'' ?></button></form>
<?php endforeach; ?>
<?php if($designPreviews): ?><strong>Designvorschau</strong>
<?php foreach($designPreviews as $designTenant): ?><a class="wc-button wc-button--secondary" href="/system?design_preview=<?= (int)$designTenant['id'] ?>" <?= (int)($previewTenant['id']??0)===(int)$designTenant['id']?'aria-current="page"':'' ?>><?= e($designTenant['name']) ?> · Vorschau</a><?php endforeach; ?>
<?php if($previewTenant): ?><a class="wc-button wc-button--secondary" href="/system">Designvorschau beenden</a><?php endif; ?>
<?php endif; ?></div></details>
<?php else: ?><span class="wc-tenant-label">Kein Arbeitsmandant freigegeben</span><?php endif; ?>
</div>
