<?php use App\Admin\Ui; $patternsOnly = $patternsOnly ?? false; ?>
<link rel="stylesheet" href="/assets/admin/tenant-design.css">
<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="Mandantendesign">
<?php foreach($panel['contexts'] as $context): $active=(int)$context['scope_id']===$scope; ?>
<a class="w-tab-button" href="<?= e(($patternsOnly?'/system/settings/design-patterns?':'/system/settings/tenant-design?').http_build_query(['scope'=>$context['scope_id'],'mode'=>$mode==='css'?'edit':$mode])) ?>" <?= $active?'aria-current="page"':'' ?>><?= e($context['name']) ?></a>
<?php endforeach; ?></nav></div>
<p class="wc-field__help"><strong><?= e($panel['target']['name']) ?></strong> · <?= $scope===0?'Gemeinsamer Standard für geerbte Werte':'Designkontext; der operative Mandant bleibt unverändert' ?><?= $draft?' · Ungespeicherte Vorschau':'' ?></p>
<?php if (!$patternsOnly): ?>
<nav class="wc-stack" aria-label="Designansichten">
<?php foreach(['edit'=>'Designwerte','patterns'=>'Musterseite','pdf'=>'PDF-Vorschau'] as $view=>$label): ?><?= Ui::button($label,'/system/settings/tenant-design?'.http_build_query(['scope'=>$scope,'mode'=>$view]+($draftId?['draft'=>$draftId]:[])),'secondary','file-text') ?><?php endforeach; ?></nav>

<?php endif; ?>

<?php if ($scope > 0 && \App\Auth\Auth::isSysadmin()): ?>
<div class="wc-actions"><?= Ui::button('Menüstruktur bearbeiten und prüfen','/system/settings/tenant-menu?tenant='.$scope,'secondary','list') ?></div>
<?php endif; ?>
