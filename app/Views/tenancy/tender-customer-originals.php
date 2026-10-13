<?php use App\Admin\Ui; ?>
<section class="wc-section" id="customer-original-selection">
<header class="wc-section__header"><h2 class="wc-section__title">Originaldokumente aus der Kundenakte</h2></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if (!empty($flash['success'])): ?><p role="status"><?= e($flash['success']) ?></p><?php endif; ?>
<?php if (!empty($flash['error'])): ?><?= Ui::alert(e($flash['error']),'danger') ?><?php endif; ?>
<?php if (!$years): ?><p>Noch keine Originaldokumente mit Verwendungsjahren beim Kunden gespeichert.</p><?php else: ?>
<form method="get" action="/system/tenders/<?= $embedded?'show':'documents' ?>#customer-original-selection" class="wc-stack wc-stack--vertical">
<input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tenant" value="<?= $tenant ?>">
<?php if ($embedded): ?><input type="hidden" name="step" value="2"><?php else: ?><input type="hidden" name="group" value="original"><?php endif; ?>
<div class="wc-form-grid"><label class="wc-field"><span class="wc-field__label">Verwendungsjahr</span><select class="wc-select" name="usage_year" required><option value="">Jahr wählen</option><?php foreach ($years as $year): ?><option value="<?= $year ?>" <?= $year===$selectedYear?'selected':'' ?>><?= $year ?></option><?php endforeach; ?></select></label></div>
<div class="wc-actions"><?= Ui::button('Dokumente anzeigen','','secondary','search',['type'=>'submit']) ?></div>
</form>
<?php if ($choices): ?>
<form method="post" action="/system/tenders/customer-originals?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical">
<?= csrf_field() ?><?php foreach ($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-form-grid">
<?php foreach ($choices as $document): ?>
<div class="wc-field"><?= Ui::checkbox('originals[]',$document['original_name'],in_array((int)$document['id'],$flash['selected']??[],true),$document['value'],'Verwendungsjahre: '.$document['years'].' · '.number_format($document['size_bytes']/1024,1,',','.').' KiB',['id'=>'customer-original-'.(int)$document['id']]) ?></div>
<?php endforeach; ?>
</div>
<div class="wc-actions"><?= Ui::button('Als Originaldokumente übernehmen','','primary','check',['type'=>'submit']) ?></div>
</form>
<?php endif; endif; ?>
<div class="wc-actions"><?= Ui::button('Kundenakte öffnen','/system/customers/show?'.http_build_query(['id'=>$customer,'tenant'=>$tenant]).'#customer-tab-documents','secondary','folder') ?></div>
</div></section>
