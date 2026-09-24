<?php use App\Admin\Ui; page_start($row['title'],'Ausschreibungen'); ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Ausschreibung</h2><div class="wc-stack">
<?= Ui::button('Zur Übersicht','/system/tenders?tenant='.$tenant,'secondary') ?>
<?php if($canWrite): ?><?= Ui::button('Bearbeiten','/system/tenders/edit?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'primary','edit') ?><?php endif; ?>
<?php if($canDocuments): ?><?= Ui::button('Freigabe','/system/tenders/approval-workflow?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?><?= Ui::button('Freigabevorprüfung','/system/tenders/approval-check?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary') ?><?= Ui::button('Dokumente','/system/tenders/documents?'.http_build_query(['tenant'=>$tenant,'id'=>$id]),'secondary','file-text') ?><?php endif; ?>
<?= Ui::button('Preisabfragen','/system/tenders/requests?'.http_build_query(['id'=>$id,'tenant'=>$tenant]),'secondary') ?>
</div></header><div class="wc-section__body">
<?php if(isset($_GET['saved'])): ?><p role="status">Ausschreibung gespeichert.</p><?php endif; ?>
<dl><dt>Unternehmen</dt><dd><?= e($customer['name']) ?></dd><dt>Status</dt><dd><?= e($statuses[$row['status_code']]??$row['status_code']) ?></dd><dt>Einreichfrist</dt><dd><?= e($row['submission_deadline']?date('d.m.Y H:i',strtotime($row['submission_deadline'])):'—') ?></dd></dl>
<p><?= nl2br(e($row['description'])) ?></p>
<p class="wc-field__help">Interne Preisabfragen, Vorprüfung und Freigabe mit „1 von X“ oder „X von X“ sind verfügbar. Eine interne Freigabe führt noch zu keiner externen Einreichung.</p>
</div></section><?php page_end(); ?>
