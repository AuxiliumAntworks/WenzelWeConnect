<?php
use App\Admin\Ui;
$url=static fn(string $path,array $extra=[]):string=>$path.'?'.http_build_query(['tenant'=>$tenant,'id'=>$id]+$extra);
$backUrl=$url('/system/tenders/show');
if(empty($embedded)){page_back_action($backUrl,'Zur Ausschreibung');page_start('Ausschreibungsablauf',(string)$row['title']);}
$labels=['stopped'=>'Teilnahme beendet','pending'=>'Freigabe ausstehend','approved'=>'Freigegeben','prepared'=>'Keine Freigabe nötig – bestätigt','rejected'=>'Abgelehnt','not_required'=>'Nicht mehr erforderlich','withdrawn'=>'Zur Bearbeitung geöffnet'];
$hidden=static function(array $fields):void { echo csrf_field(); foreach($fields as $name=>$value)echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">'; };
$documentGroups=['original'=>[],'working'=>[],'final'=>[]];
foreach($workflowDocuments??[] as $document)if(isset($documentGroups[$document['document_group']])&&empty($document['successor_id']))$documentGroups[$document['document_group']][]=$document;
$hasReviewDocuments=$hasReviewDocuments??(bool)($documentGroups['working']||$documentGroups['final']);
$contentBlockers=$workflow['document_content']['blockers']??[];
$resolved=$round&&!$contentBlockers&&in_array($round['status'],['approved','prepared'],true);
$activeStep=$resolved?7:($hasReviewDocuments?6:($documentGroups['original']?5:2));
$steps=[1=>['Ausschreibung erfassen','file-edit','Erfasst'],2=>['Originaldokumente erfassen','file-text',$documentGroups['original']?'Erfasst':'Offen'],3=>['Preisanfragen an Disponenten','users','Optional'],4=>['Bearbeitete Dokumente erfassen','file-edit',$documentGroups['working']?'Erfasst · optional':'Optional'],5=>['Ergebnisdokumente erfassen','copy',$documentGroups['final']?'Erfasst':'Offen'],6=>['Freigabe der Ausschreibung','check',$round?($labels[$round['status']]??'Offen'):($hasReviewDocuments?'Entscheidung erforderlich':'Nach Dokumenterfassung')],7=>['Dokumente absenden oder im Portal hochladen','upload',$submission?'Abgabe dokumentiert':($resolved?'Bereit':'Nach Klärung der Freigabe')]];
$asset=static fn(string $name):string=>substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/'.$name),0,12);
?>
<?php if(isset($originalsAvailable)&&!$originalsAvailable): ?><?= Ui::alert(\App\Tenancy\TenantTenderRequests::ORIGINALS_REQUIRED,'warning') ?><?php endif; ?>

<?php if(empty($embedded)&&$contentBlockers): ?><?= Ui::alert(implode(' ',$contentBlockers),'warning','Dokumentinhalte prüfen') ?><?php endif; ?>
<link rel="stylesheet" href="/assets/admin/tender-approval.css?v=<?= e($asset('tender-approval.css')) ?>">
<div class="wc-stack wc-stack--vertical" data-tender-guided-workflow>
<?php if(empty($embedded)): ?><p><?= e($customer['name']) ?> · <?= e($workflow['status']??'') ?>. Folgen Sie den Schritten; Preisanfragen und bearbeitete Dokumente können Sie überspringen.</p><?php endif; ?>
<?php if(!empty($readiness['blockers'])): ?><div class="uk-alert-warning" role="status"><strong>Voraussetzungen der Freigabe</strong><ul><?php foreach($readiness['blockers'] as $blocker): ?><li><?= e($blocker) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php foreach($steps as $number=>[$title,$icon,$status]): if(!empty($embedded)&&$number!==$guideStep)continue; $plainApproval=!empty($embedded)&&$number===6; ?>
<?php if($plainApproval): ?>
<section class="wc-section" id="tender-step-6" data-tender-step="6" aria-labelledby="tender-approval-title">
<header class="wc-section__header"><span class="wc-section__icon" uk-icon="icon: check" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="tender-approval-title">6. <?= e($title) ?></h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php else: ?>
<details class="wc-accordion" id="tender-step-<?= $number ?>" data-tender-step="<?= $number ?>" <?= !empty($embedded)||$number===$activeStep?'open':'' ?>>
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: <?= e($icon) ?>" aria-hidden="true"></span><span class="wc-accordion__title"><?= $number ?>. <?= e($title) ?><small class="w-tender-step-status"><?= e($status) ?></small></span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary>
<div class="wc-accordion__body wc-stack wc-stack--vertical">
<?php endif; ?>
<?php if($number===1): ?>
<div class="wc-form-grid"><div class="wc-field"><span class="wc-field__label">Ausschreibung</span><span><?= e($row['title']) ?></span></div><div class="wc-field"><span class="wc-field__label">Unternehmen</span><span><?= e($customer['name']) ?></span></div></div>
<div class="wc-actions"><?= Ui::button('Ausschreibung ansehen',$backUrl,'secondary') ?><?php if(!empty($canEdit)): ?><?= Ui::button('Ausschreibung bearbeiten',$url('/system/tenders/edit'),'secondary','pencil') ?><?php endif; ?></div>
<?php elseif(in_array($number,[2,4,5],true)): $group=[2=>'original',4=>'working',5=>'final'][$number]; ?>
<p><?= [2=>'Legen Sie hier die vom Kunden erhaltenen Ausschreibungsunterlagen ab.',4=>'Hinterlegen Sie bei Bedarf Zwischenstände und bearbeitete Unterlagen.',5=>'Legen Sie hier die fertigen Dokumente für die Abgabe an den Kunden ab.'][ $number ] ?></p>
<?php if($documentGroups[$group]): ?><div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Dokument</th><th scope="col">Version</th><th scope="col">Erfasst am</th></tr></thead><tbody><?php foreach($documentGroups[$group] as $document): ?><tr><td data-label="Dokument"><a href="<?= e($url('/system/tenders/document-download',['document_id'=>$document['id']])) ?>"><?= e($document['original_name']) ?></a></td><td data-label="Version">V<?= (int)$document['version_no'] ?></td><td data-label="Erfasst am"><?= e(date('d.m.Y H:i',strtotime($document['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p>Noch keine Dokumente erfasst.</p><?php endif; ?>
<div class="wc-actions"><?= Ui::button(!empty($canEdit)?'Dokumente erfassen':'Dokumente ansehen',$url('/system/tenders/documents',['group'=>$group]).(!empty($canEdit)?'#tender-document-upload':''),'secondary','file-text') ?></div>
<?php if($number===5){require __DIR__.'/tender-result-text-summary.php';} ?>
<?php elseif($number===3): ?>
<p>Holen Sie bei Bedarf Preise von Disponenten ein. Bereits gestartete Preisanfragen müssen vor der Freigabe geklärt werden.</p>
<div class="wc-actions"><?= Ui::button('Preisanfragen öffnen',$url('/system/tenders/requests'),'secondary','users') ?></div>
<?php elseif($number===6): ?>
<?php require __DIR__.'/tender-result-text-summary.php'; ?>
<?php if($hasReviewDocuments||$round||isset($forms['reopen'])): ?>
<?php if($hasReviewDocuments&&isset($forms['confirm_no_approval'])): ?>
<p>Fordern Sie eine Freigabe an oder bestätigen Sie selbst, dass Sie keine Freigabe einholen.</p>
<?php if(empty($documentGroups['final'])&&empty($resultText['body'])): ?><p role="status">Die Auswahl ist bereits möglich. Erfassen Sie vor dem Bestätigen oder Anfordern Ergebnisdokumente oder einen Ergebnistext in Schritt 5.</p><?php endif; ?>
<div class="wc-form-grid"><label class="wc-field"><span class="wc-field__label">Freigabeentscheidung</span><select class="wc-select" data-approval-choice aria-controls="tender-confirm-no-approval tender-request-approval"><option value="request" <?= !empty($approvalRequired)?'selected':'' ?>>Freigabe einholen</option><option value="none" <?= empty($approvalRequired)?'selected':'' ?>>Keine Freigabe nötig</option></select><span class="wc-field__help">Die Vorauswahl folgt Ihrer Benutzer- und Rolleneinstellung. Sie können sie für diese Ausschreibung ändern.</span></label></div>
<form method="post" action="<?= e($url('/system/tenders/approval-workflow',['guide'=>!empty($embedded)?$guideStep:0])) ?>" id="tender-confirm-no-approval" data-tender-confirm-no-approval class="wc-stack wc-stack--vertical">
<?php $hidden($forms['confirm_no_approval']); ?>
<label><input class="uk-checkbox" type="checkbox" name="confirm_no_approval" value="1" required> Ich bestätige, dass ich für diese Ausschreibung keine Freigabe einhole.</label>
<div class="wc-actions"><button type="submit" class="wc-button wc-button--primary">Ohne Freigabe fortfahren</button></div>
</form>
<?php endif; ?>
<?php if(!$round&&!isset($forms['request'])): ?><p>Für die Freigabeentscheidung ist Schreibrecht für diese Ausschreibung erforderlich.</p><?php endif; ?>
<?php require __DIR__.'/tender-workflow-approval.php'; ?>
<?php if(isset($forms['request'])||!$plainApproval): ?><div class="wc-actions"><?php if(isset($forms['request'])): ?><?= Ui::button('Voraussetzungen prüfen',$url('/system/tenders/approval-check'),'secondary') ?><?php endif; ?><?php if(!$plainApproval): ?><?= Ui::button('Meine Freigaben','/system/tenders/approvals?'.http_build_query(['tenant'=>$tenant]),'secondary') ?><?php endif; ?></div><?php endif; ?>
<?php else: ?><p>Die Freigabeoptionen erscheinen, sobald bearbeitete Dokumente oder Ergebnisdokumente erfasst sind.</p><?php endif; ?>
<?php elseif($number===7): ?>
<?php require __DIR__.'/tender-result-text-summary.php'; ?>
<?php if(!empty($embedded)): ?>
<?php require __DIR__.'/tender-submission-tabs.php'; ?>
<?php elseif($resolved): ?>
<p><?= $round['status']==='prepared'?'Sie haben bestätigt, dass Sie keine Freigabe einholen.':'Die interne Freigabe liegt vor.' ?> Die Ergebnisdokumente stehen für die Abgabe bereit.</p>
<div class="wc-actions"><?= Ui::button('Ergebnisdokumente herunterladen',$url('/system/tenders/approval-package',['round'=>(int)$round['id']]),'secondary','download') ?><?= Ui::button('Per E-Mail absenden',!empty($embedded)?'#tender-guide-delivery':$url('/system/tenders/delivery'),'primary','mail') ?><?= Ui::button('Kundenlinks',!empty($embedded)?'#tender-guide-links':$url('/system/tenders/public-links'),'secondary','link') ?><?php if(!empty($portalUrl)&&filter_var($portalUrl,FILTER_VALIDATE_URL)&&in_array(strtolower(parse_url($portalUrl,PHP_URL_SCHEME)??''),['http','https'],true)): ?><?= Ui::button('Portal öffnen',$portalUrl,'secondary','link',['target'=>'_blank','rel'=>'noopener noreferrer']) ?><?php endif; ?></div>
<p>Für die Portalabgabe laden Sie das Ergebnispaket herunter, laden die Dokumente im Kundenportal hoch und dokumentieren anschließend die Abgabe.</p>
<?php require __DIR__.'/tender-workflow-submission.php'; ?>
<?php else: ?><p>Versand und Portalabgabe werden sichtbar, sobald die Freigabe geklärt ist.</p><?php endif; ?>
<?php endif; ?>
</div><?php if($plainApproval): ?></section><?php else: ?></details><?php endif; ?>
<?php if($plainApproval)require __DIR__.'/tender-workflow-reopen.php'; ?>
<?php endforeach; ?>
<?php require __DIR__.'/tender-workflow-after.php'; ?>
<?php if(empty($embedded)): ?>
<details class="wc-accordion" data-tender-workflow-details><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: history" aria-hidden="true"></span><span class="wc-accordion__title">Status, Kundenrunden und Verlauf</span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body wc-stack wc-stack--vertical">
<?php require __DIR__.'/tender-workflow-summary.php'; ?>
<?php require __DIR__.'/tender-approval-history.php'; ?>
<?php require __DIR__.'/tender-participation-evidence.php'; ?>
</div></details>
<?php endif; ?>
</div>
<script src="/assets/admin/tender-approval.js?v=<?= e($asset('tender-approval.js')) ?>" defer></script>
<?php if(empty($embedded))page_end(); ?>
