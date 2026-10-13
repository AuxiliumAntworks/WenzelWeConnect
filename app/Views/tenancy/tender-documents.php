<?php use App\Admin\Ui; page_back_action('/system/tenders/approval-workflow?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'Zum Ablauf'); page_start('Dokumente – '.$row['title'],'Ausschreibungen'); ?>
<?= $resultTextPanel??'' ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Dokumente</h2><?= Ui::button('Zur Ausschreibung','/system/tenders/show?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary') ?></header><div class="wc-section__body">
<?php if(isset($_GET['saved'])): ?><p role="status">Dokument gespeichert.</p><?php endif; ?>
<?php if(isset($_GET['removed'])): ?><p role="status">Dokument entfernt.</p><?php endif; ?>
<div class="wc-stack">
<?php foreach(array_unique(array_column(array_filter($documents,static fn(array $document):bool=>empty($document['is_hidden'])),'document_group')) as $group): ?>
<?= Ui::button(($groups[$group]??$group).' als ZIP','/system/tenders/document-group-download?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'group'=>$group]),'secondary','download') ?>
<?php endforeach; ?></div>
<p class="wc-field__help">ZIP-Download: bis zu 100 Dateien und 32 MiB pro Dokumentgruppe, einschließlich erhaltener Vorversionen.</p>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Datei</th><th>Version</th><th>Gruppe</th><th>Größe</th><th>Hochgeladen</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($documents as $document): ?><tr><td><a href="/system/tenders/document-download?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant,'document_id'=>$document['id']])) ?>"><?= e($document['original_name']) ?></a><?php if(!empty($document['is_hidden'])): ?><br><?= Ui::badge('Ausgeblendet','neutral','eye-slash') ?><?php endif; ?></td><td>V<?= (int)$document['version_no'] ?><?= $document['successor_id']?' · Vorversion':'' ?><?php if($document['previous_id']): ?><br><a href="/system/tenders/document-download?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant,'document_id'=>$document['previous_id']])) ?>">Vorherigen Stand öffnen</a><?php endif; ?></td><td><?= e($groups[$document['document_group']]??$document['document_group']) ?></td><td><?= e(number_format($document['size_bytes']/1024,1,',','.')) ?> KiB</td><td><?= e(date('d.m.Y H:i',strtotime($document['created_at']))) ?></td><td><?php if(isset($versionable[$document['id']])): ?><?= Ui::button('','/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant,'version_of'=>$document['id']]).'#tender-document-upload','secondary','upload',['class'=>'wc-button--icon','aria-label'=>'Neue Version','title'=>'Neue Version','uk-tooltip'=>'Neue Version']) ?><?php endif; ?><?php if(isset($removalForms[$document['id']])): ?>
<form method="post" action="/system/tenders/document-delete?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" data-tender-document-remove>
<?= csrf_field() ?><?php foreach($removalForms[$document['id']] as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?= Ui::button('','','secondary','trash',['type'=>'submit','class'=>'wc-button--icon','aria-label'=>'Entfernen','title'=>'Entfernen','uk-tooltip'=>'Entfernen']) ?></form>
<?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($canUpload): ?>
<form method="post" enctype="multipart/form-data" action="/system/tenders/document-upload?<?= e(http_build_query(['id'=>$id,'tenant'=>$tenant])) ?>" class="wc-stack wc-stack--vertical" data-tender-document-upload id="tender-document-upload">
<?php if(!empty($uploadError)): ?><div class="uk-alert-danger" role="alert" tabindex="-1" data-tender-upload-error><?= e($uploadError) ?></div><?php endif; ?>
<?= csrf_field() ?><?php foreach($fields as $key=>$value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<?php if($versionSelection): ?><p role="status">Neue Version von <strong><?= e($versionSelection['original_name']) ?></strong> (V<?= (int)$versionSelection['version_no'] ?>). Der bisherige Stand bleibt unverändert erhalten.</p><input type="hidden" name="group" value="<?= e($versionSelection['document_group']) ?>">
<?= Ui::button('Versionsanlage abbrechen','/system/tenders/documents?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary') ?>
<?php else: ?><label class="wc-field" for="tender-document-group"><span class="wc-field__label">Dokumentgruppe</span><select id="tender-document-group" class="wc-select" name="group"><?php foreach($uploadGroups as $value=>$label): ?><option value="<?= e($value) ?>" <?= ($selectedGroup??null)===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label class="wc-field" for="tender-document-file"><span class="wc-field__label">Datei</span><input id="tender-document-file" type="file" name="document" required class="wc-input"><span class="wc-field__help">Bis 64 MiB: PDF, Bilder, Text, Office-Dokumente oder ZIP. Jeder Upload bleibt als eigene Datei erhalten.</span></label>
<?= Ui::button($versionSelection?'Neue Version speichern':'Hochladen','','primary','upload',['type'=>'submit']) ?>
</form><?php endif; ?>
</div></section>
<?= $customerOriginalsPanel??'' ?>
<script src="/assets/admin/tender-document-upload.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tender-document-upload.js'),0,12)) ?>" defer></script>
<?php page_end(); ?>
