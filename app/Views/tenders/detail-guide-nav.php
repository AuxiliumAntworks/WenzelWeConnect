<?php
$detailUrl=static fn(string $path,array $extra=[]):string=>'/system/tenders/'.$path.'?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra);
$guideUrl=static fn(int $step):string=>'/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'step'=>$step]);
$guideAsset=substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-guide.js'),0,12);
$guideStyles=substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-guide.css'),0,12);
?>
<link rel="stylesheet" href="/assets/admin/tender-guide.css?v=<?= e($guideStyles) ?>">
<nav class="w-tabs-nav wc-workflow-nav" aria-label="Ausschreibung – Übersicht und Schritte 1 bis 7" data-tender-guide>
<a class="w-tab-button wc-workflow-nav__step" href="<?= e($guideUrl($guideStep).'&tab=overview') ?>" <?= $guideOverview?'aria-current="step"':'' ?>><span class="wc-workflow-nav__text"><strong>Übersicht</strong><small>Status, Termine, Notizen</small></span></a>
<?php foreach($guide['steps'] as $number=>$item): ?>
<a class="w-tab-button wc-workflow-nav__step<?= !empty($item['complete'])?' wc-workflow-nav__step--complete':'' ?>" <?= !empty($item['disabled'])?'role="link" aria-disabled="true" tabindex="0" title="'.e($item['hint']).'"':'href="'.e($guideUrl($number)).'"' ?> <?= !$guideOverview&&$number===$guideStep?'aria-current="step"':'' ?>><span class="wc-workflow-nav__text"><strong><?= $number ?>. <?= e($item['title']) ?></strong><small><?= e($item['status']) ?></small></span></a>
<?php endforeach; ?>
</nav>
<?php if(!empty($guide['contentBlockers'])): ?>
<div class="uk-alert-warning" role="alert" data-tender-content-warning><strong>Dokumentinhalte prüfen</strong>
<?php foreach($guide['contentBlockers'] as $blocker): ?><p><?= e($blocker) ?></p><?php endforeach; ?>
<?php if(!empty($guide['contentDuplicates'])): ?><ul><?php foreach($guide['contentDuplicates'] as $pair): ?><li>Ergebnis „<?= e($pair['result_name']) ?>“ ist inhaltsgleich mit Original „<?= e($pair['original_name']) ?>“.</li><?php endforeach; ?></ul><?php endif; ?>
</div>
<?php endif; ?>
<script src="/assets/admin/tender-guide.js?v=<?= e($guideAsset) ?>" defer></script>
