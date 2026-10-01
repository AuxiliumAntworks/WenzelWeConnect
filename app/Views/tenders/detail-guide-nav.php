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
<a class="w-tab-button wc-workflow-nav__step" <?= !empty($item['disabled'])?'role="link" aria-disabled="true" tabindex="0" title="'.e($item['hint']).'"':'href="'.e($guideUrl($number)).'"' ?> <?= !$guideOverview&&$number===$guideStep?'aria-current="step"':'' ?>><span class="wc-workflow-nav__text"><strong><?= $number ?>. <?= e($item['title']) ?></strong><small><?= e($item['status']) ?></small></span></a>
<?php endforeach; ?>
</nav>
<script src="/assets/admin/tender-guide.js?v=<?= e($guideAsset) ?>" defer></script>
