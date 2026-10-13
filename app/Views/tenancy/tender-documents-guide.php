<?php
use App\Admin\Ui;
$documentUrl=static fn(string $path,array $extra=[]):string=>'/system/tenders/'.$path.'?'.http_build_query(['id'=>$id,'tenant'=>$tenant]+$extra);
$stepUrl=static fn(array $extra=[]):string=>$documentUrl('show',['step'=>$guideStep]+$extra);
$hidden=static function(array $signed):void{echo csrf_field();foreach($signed as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';};
?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title"><?= e($groups[$selectedGroup]) ?></h2><?php if(array_filter($documents,static fn(array $document):bool=>empty($document['is_hidden']))): ?><?= Ui::button('Alle Dokumente herunterladen',$documentUrl('document-group-download',['group'=>$selectedGroup]),'secondary','download') ?><?php endif; ?></header><div class="wc-section__body">
<?php if(isset($_GET['saved'])): ?><p role="status">Dokument gespeichert.</p><?php endif; ?>
<?php if(isset($_GET['removed'])): ?><p role="status">Dokument entfernt.</p><?php endif; ?>
<?php if(!$documents): ?><p>Noch keine Dokumente in diesem Bereich.</p><?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col" class="uk-text-left uk-width-1-4 uk-width-1-3@l">Dokument</th><th scope="col" class="uk-text-left uk-width-1-6">Version</th><th scope="col" class="uk-text-left uk-width-1-6">Hochgeladen</th><th scope="col" class="uk-text-left uk-width-1-4 uk-width-1-6@l">Notiz</th><th scope="col" class="uk-text-left uk-width-1-6">Aktion</th></tr></thead><tbody>
<?php foreach($documents as $document): ?><tr><td class="uk-text-top" data-label="Dokument"><a href="<?= e($documentUrl('document-download',['document_id'=>$document['id']])) ?>"><?= e($document['original_name']) ?></a><?php if(!empty($document['is_hidden'])): ?><br><?= Ui::badge('Ausgeblendet','neutral','eye-slash') ?><?php endif; ?><br><small><?= e(number_format($document['size_bytes']/1024,1,',','.')) ?> KiB</small></td><td class="uk-text-top" data-label="Version">V<?= (int)$document['version_no'] ?><?= !empty($document['successor_id'])?' · Vorversion':'' ?><?php if(!empty($document['previous_id'])): ?><br><a href="<?= e($documentUrl('document-download',['document_id'=>$document['previous_id']])) ?>">Vorherigen Stand öffnen</a><?php endif; ?></td><td class="uk-text-top" data-label="Hochgeladen"><?= e(date('d.m.Y H:i',strtotime($document['created_at']))) ?></td><td class="uk-text-top" data-label="Notiz"><?= e($document['note']??'') ?></td><td class="uk-text-top" data-label="Aktion"><div class="wc-actions">
<?php if(isset($versionable[$document['id']])): ?><?= Ui::button('',$stepUrl(['version_of'=>$document['id']]).'#tender-document-upload','secondary','upload',['class'=>'wc-button--icon','aria-label'=>'Neue Version','title'=>'Neue Version','uk-tooltip'=>'Neue Version']) ?><?php endif; ?>
<?php if(isset($removalForms[$document['id']])): ?><form method="post" action="<?= e($documentUrl('document-delete',['guide'=>$guideStep])) ?>" data-tender-document-remove><?php $hidden($removalForms[$document['id']]); ?><?= Ui::button('','','secondary','trash',['type'=>'submit','class'=>'wc-button--icon','aria-label'=>'Entfernen','title'=>'Entfernen','uk-tooltip'=>'Entfernen']) ?></form><?php elseif(!isset($versionable[$document['id']])): ?>—<?php endif; ?>
</div></td></tr><?php endforeach; ?>
</tbody></table></div>
<p class="wc-field__help">ZIP enthält auch Vorversionen, bis zu 100 Dateien und 32 MiB.</p>
<?php endif; ?>
<?php if($canUpload): ?>
<form method="post" action="<?= e($documentUrl('document-upload',['guide'=>$guideStep])) ?>" enctype="multipart/form-data" data-tender-document-upload id="tender-document-upload" class="wc-stack wc-stack--vertical">
<?php if(!empty($uploadError)): ?><div class="uk-alert-danger" role="alert" tabindex="-1" data-tender-upload-error><?= e($uploadError) ?></div><?php endif; ?>
<?php if($versionSelection): $hidden($fields); ?>
<p role="status">Neue Version von <strong><?= e($versionSelection['original_name']) ?></strong> (V<?= (int)$versionSelection['version_no'] ?>). Der bisherige Stand bleibt unverändert erhalten.</p>
<input type="hidden" name="group" value="<?= e($selectedGroup) ?>">
<div class="wc-form-grid"><div class="wc-field"><label class="wc-field__label" for="tenderDocumentVersion">Neue Datei</label><?= Ui::filePicker('document','tenderDocumentVersion') ?></div></div>
<div class="wc-actions"><?= Ui::button('Neue Version speichern','','primary','upload',['type'=>'submit']) ?><?= Ui::button('Versionsanlage abbrechen',$stepUrl(),'secondary') ?></div>
<?php else: $hidden($batchFields); ?>
<input type="hidden" name="document_group" value="<?= e($selectedGroup) ?>">
<div class="wc-form-grid"><div class="wc-field"><label class="wc-field__label" for="tenderDocumentFiles">Dokumente</label><?= Ui::filePicker('tender_files[]','tenderDocumentFiles',true) ?></div><label class="wc-field"><span class="wc-field__label">Notiz</span><input class="wc-input" name="note" value="<?= e($uploadNote??'') ?>"></label></div>
<div class="wc-actions"><?= Ui::button('Hochladen','','primary','upload',['type'=>'submit']) ?></div>
<?php endif; ?>
<p class="wc-field__help">Bis 64 MiB je Datei; für Mehrfachuploads maximal 20 Dateien und 64 MiB insgesamt. PDF, Bilder, Text, Office-Dokumente oder ZIP.</p>
</form>
<?php else: ?><p>Hochladen ist mit den aktuellen Rechten oder in diesem Ausschreibungsstatus nicht verfügbar.</p>
<?php if($guideStep===2&&isset($originalsAvailable)&&!$originalsAvailable&&in_array($row['status_code'],['approval','submitted','won','lost'],true)): ?>
<p>Zum Nachtragen der Originale den bestehenden Vorgang zuerst zur Bearbeitung öffnen. Bereits dokumentierte Ergebnisse und Abgaben müssen gegebenenfalls vorher zurückgenommen werden.</p>
<?= Ui::button('Zur Bearbeitung öffnen',$documentUrl('approval-workflow'),'secondary','unlock') ?>
<?php endif; endif; ?>
</div></section>

<?= $customerOriginalsPanel??'' ?>
<script src="/assets/admin/tender-document-upload.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-document-upload.js'),0,12)) ?>" defer></script>
