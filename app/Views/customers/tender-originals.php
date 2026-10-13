<?php
use App\Admin\Ui;
$url=static fn(string $action,array $extra=[]):string=>'/system/customers/tender-originals/'.$action.'?'.http_build_query(['customer_id'=>$customer,'tenant'=>$tenant]+$extra);
$hidden=static function(array $fields):void {echo csrf_field();foreach ($fields as $name=>$value) echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';};
?>
<section class="wc-section w-tab-panel" data-customer-tab-panel="documents" role="tabpanel" aria-labelledby="customer-tab-button-documents" hidden>
<header class="wc-section__header"><h3 class="wc-section__title">Originaldokumente für Ausschreibungen</h3></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if (!empty($flash['success'])): ?><p role="status"><?= e($flash['success']) ?></p><?php endif; ?>
<?php if (!empty($flash['error'])): ?><?= Ui::alert(e($flash['error']),'danger') ?><?php endif; ?>
<?php if (!$documents): ?><p>Noch keine Originaldokumente beim Kunden gespeichert.</p><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Dokument</th><th scope="col">Verwendungsjahre</th><th scope="col">Gespeichert</th></tr></thead><tbody>
<?php foreach ($documents as $document): $documentId=(int)$document['id']; ?>
<tr><td data-label="Dokument"><a href="<?= e($url('download',['document_id'=>$documentId])) ?>"><?= e($document['original_name']) ?></a><br><small><?= e(number_format($document['size_bytes']/1024,1,',','.')) ?> KiB</small></td>
<td data-label="Verwendungsjahre">
<?php if ($canWrite): ?><form method="post" action="<?= e($url('years')) ?>" class="wc-stack wc-stack--vertical">
<?php $hidden($forms[$documentId]); ?>
<label class="wc-field"><span class="wc-visually-hidden">Verwendungsjahre</span><input class="wc-input" name="years" aria-label="Verwendungsjahre für <?= e($document['original_name']) ?>" value="<?= e(($flash['document']??0)===$documentId?($flash['years']??''):$document['years']) ?>" placeholder="2026, 2027" required maxlength="1000"></label>
<div class="wc-actions"><?= Ui::button('Jahre speichern','','secondary','check',['type'=>'submit']) ?></div>
</form><?php else: ?><?= e($document['years']) ?><?php endif; ?>
</td><td data-label="Gespeichert"><?= e(date('d.m.Y H:i',strtotime($document['created_at']))) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if ($canWrite): ?>
<form method="post" enctype="multipart/form-data" action="<?= e($url('upload')) ?>" class="wc-stack wc-stack--vertical">
<?php $hidden($uploadFields); ?>
<div class="wc-form-grid">
<div class="wc-field"><label class="wc-field__label" for="customerOriginalFiles">Originaldokumente</label><?= Ui::filePicker('original_files[]','customerOriginalFiles',true,'.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip',['required'=>true]) ?></div>
<label class="wc-field"><span class="wc-field__label">Verwendungsjahre</span><input class="wc-input" name="years" placeholder="2026, 2027" value="<?= e(($flash['document']??0)===0?($flash['years']??''):'') ?>" required maxlength="1000"></label>
</div>
<p class="wc-field__help">Mehrere Verwendungsjahre sind möglich und nachträglich änderbar. Maximal 20 Dateien und 64 MiB insgesamt.</p>
<div class="wc-actions"><?= Ui::button('Originaldokumente speichern','','primary','upload',['type'=>'submit']) ?></div>
</form>
<?php endif; ?>
</div></section>
