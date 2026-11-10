<?php
$current=$state['current'];
$designPreviews=$designPreviews??[];$previewTenant=$previewTenant??null;
$accountLinks=$accountLinks??[];
$tenantShort=static fn(string $code,string $name):string=>match($code){'wenzel'=>'WZ','globalmind'=>'GM','wecombi'=>'WC',default=>mb_strtoupper(mb_substr($code!==''?$code:$name,0,3))};
$code=mb_strtolower((string)($current['code']??''));
$short=$tenantShort($code,(string)($current['name']??'—'));
// Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026): Ziel-Kürzel mit Wechselpfeil ersetzt das Mandantenkürzel.
// Lucide Arrow Left Right, ISC license: https://github.com/lucide-icons/lucide/blob/main/LICENSE
$swapIcon='<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/></svg>';
$jumpTarget=static fn(array $link):string=>(string)$link['window'];
$jumpOnly=count($accountLinks)===1&&count($state['available'])<=1&&!$designPreviews;
$linkMenuWorkspaces=$state['available']&&(count($state['available'])>1||!$current);
?>
<div class="wc-tenant-switch" data-tenant-workspace="<?= (int)($current['id']??0) ?>" data-workspace-user="<?= (int)$actor ?>" data-workspace-revision="<?= e($state['revision']) ?>">
<?php if($jumpOnly): $link=$accountLinks[0]; $linkLabel='Zu '.$link['name'].' wechseln (Konto '.$link['username'].')'; ?>
<a class="wc-tenant-label wc-tenant-jump" href="<?= e($link['url']) ?>" target="<?= e($jumpTarget($link)) ?>" data-account-link-jump data-account-link-name="von <?= e($link['name']) ?>" title="<?= e($linkLabel) ?>" aria-label="<?= e($linkLabel.($current?'. Aktiv: '.$current['name']:'')) ?>"><?= $swapIcon ?><span><?= e($tenantShort(mb_strtolower($link['code']),$link['name'])) ?></span></a>
<?php elseif(!$accountLinks&&count($state['available'])===1&&$current&&!$designPreviews): ?>
<span class="wc-tenant-label" title="Aktiver Arbeitsmandant: <?= e($current['name']) ?>" aria-label="Aktiver Arbeitsmandant: <?= e($current['name']) ?>"><?= e($short) ?></span>
<?php elseif($accountLinks): ?>
<details class="wc-tenant-menu"><summary class="wc-tenant-label wc-tenant-jump" title="Mandant wechseln<?= $current?' · Aktiv: '.e($current['name']):'' ?>" aria-label="Mandant wechseln<?= $current?'. Aktiv: '.e($current['name']):'' ?>"><?= $swapIcon ?><span><?= e($short) ?></span></summary>
<div class="wc-tenant-dropdown"><strong>Verknüpfte Konten</strong>
<?php foreach($accountLinks as $link): ?><a class="wc-button wc-button--secondary" href="<?= e($link['url']) ?>" target="<?= e($jumpTarget($link)) ?>" data-account-link-jump data-account-link-name="von <?= e($link['name']) ?>" title="Zu <?= e($link['name']) ?> wechseln"><?= e($link['name']) ?> · <?= e($link['username']) ?></a><?php endforeach; ?>
<?php if($linkMenuWorkspaces): ?><strong>Arbeitsmandant wählen</strong>
<?php foreach($state['available'] as $tenant): ?>
<form method="post" action="/system/tenant-switch" data-tenant-switch-form><?= csrf_field() ?><?php foreach($forms[(int)$tenant['id']] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<button class="wc-button wc-button--secondary" type="submit" <?= (int)($current['id']??0)===(int)$tenant['id']?'disabled':'' ?>><?= e($tenant['name']) ?><?= (int)($current['id']??0)===(int)$tenant['id']?' · Aktiv':'' ?></button></form>
<?php endforeach; ?>
<?php endif; ?>
<?php if($designPreviews): ?><strong>Designvorschau</strong>
<?php foreach($designPreviews as $designTenant): ?><a class="wc-button wc-button--secondary" href="/system?design_preview=<?= (int)$designTenant['id'] ?>" <?= (int)($previewTenant['id']??0)===(int)$designTenant['id']?'aria-current="page"':'' ?>><?= e($designTenant['name']) ?> · Vorschau</a><?php endforeach; ?>
<?php if($previewTenant): ?><a class="wc-button wc-button--secondary" href="/system">Designvorschau beenden</a><?php endif; ?>
<?php endif; ?></div></details>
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
