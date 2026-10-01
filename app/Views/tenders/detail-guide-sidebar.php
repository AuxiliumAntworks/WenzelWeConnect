<?php
use App\Admin\Ui;
use App\Services\TenderCatalogService;
use App\Views\TenderRenderer;
$statusLabel=TenderCatalogService::statusLabel((string)$t['status_code']);
$nextRequestDue=null;
foreach($requests as $request){
    if(in_array($request['status_code'],['accepted','declined','done','not_usable','cancelled','withdrawn'],true))continue;
    $due=trim((string)($request['internal_due_at']??''));
    if($due!==''&&$due!=='0000-00-00 00:00:00'&&($nextRequestDue===null||strcmp($due,$nextRequestDue)<0))$nextRequestDue=$due;
}
$sharedOpen=in_array($_GET['tab']??'', ['notes','activity'],true);
?>
<aside class="uk-width-1-4@l uk-width-1-1" aria-label="Ausschreibungsübersicht" data-tender-sidebar>
<div data-tender-sidebar-sticky>
<details class="wc-accordion" open data-tender-overview>
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="info" aria-hidden="true"></span><span class="wc-accordion__title">Übersicht · <?= e($statusLabel) ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
<div class="wc-accordion__body">
<dl class="uk-description-list uk-margin-remove-top">
<dt>Status</dt><dd><?= Ui::badge($statusLabel,'neutral') ?></dd>
<dt>Abgabefrist</dt><dd><?= TenderRenderer::deadlineBreakHtml($t['submission_deadline']??'') ?><br><span class="w-small w-muted"><?= e(empty($t['submission_deadline'])?'Keine Abgabefrist':$ampelText) ?></span></dd>
<dt>Nächste offene Antwortfrist</dt><dd><?= $nextRequestDue?TenderRenderer::deadlineBreakHtml($nextRequestDue):'Keine offene Frist' ?></dd>
<dt>Fortschritt</dt><dd>
<?php if($guide['stopped']): ?>Teilnahme beendet
<?php elseif(!$canDocuments): ?>Ohne Dokumentleserecht nicht vollständig verfügbar
<?php else: $sidebarProgress=max(0,min(100,(int)$progress)); ?>
<?= $sidebarProgress ?> %<div class="w-tender-progress uk-margin-small-top" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $sidebarProgress ?>" aria-label="Bearbeitungsfortschritt"><span style="width:<?= $sidebarProgress ?>%"></span></div>
<?php endif; ?></dd>
<dt>Offene Preisanfragen</dt><dd><?= (int)$counts['open_requests'] ?> / <?= (int)$counts['requests'] ?></dd>
<?php if($canDocuments): ?>
<dt>Freigabe</dt><dd><?= e($guide['steps'][6]['status']) ?></dd>
<dt>Abgabe</dt><dd><?= e($guide['steps'][7]['status']) ?></dd>
<?php endif; ?>
<dt>Verantwortlich</dt><dd class="uk-text-break"><?= e(trim((string)($t['processor_name']??''))?:'Nicht zugeordnet') ?></dd>
<dt><?= $guideStep ?>. <?= e($guide['steps'][$guideStep]['title']) ?></dt><dd><?= e($guide['steps'][$guideStep]['hint']) ?></dd>
</dl>
</div>
</details>
<details class="wc-accordion uk-margin-small-top" id="tender-general-reminders" data-tender-timeline <?= (($_GET['tab']??'')==='reminder'||isset($_GET['reminder_saved'])||isset($_GET['reminder_deleted']))?'open':'' ?>>
<summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="clock" aria-hidden="true"></span><span class="wc-accordion__title">Zeitachse</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
<div class="wc-accordion__body">
<?php TenderRenderer::renderGeneralReminders($t,$reminderRules,!isset($reminderFields),$reminderFields??null,$guideStep); ?>
</div>
</details>
<div class="wc-actions uk-margin-small-top">
<?php if($sharedOpen): ?><a class="wc-button wc-button--secondary uk-width-1-1" data-guide-step-link href="<?= e($guideUrl($guideStep)) ?>">Zurück zu <?= $guideStep ?>. <?= e($guide['steps'][$guideStep]['title']) ?></a><?php endif; ?>
<?php foreach(['notes'=>'Notizen ('.count($tenderNotes).')','activity'=>'Aktivitätsprotokoll'] as $sharedName=>$sharedLabel): if(($_GET['tab']??'')===$sharedName)continue; ?>
<a class="wc-button wc-button--secondary uk-width-1-1" data-guide-step-link href="<?= e($guideUrl($guideStep).'&tab='.$sharedName) ?>"><?= e($sharedLabel) ?></a>
<?php endforeach; ?>
</div>
</div>
</aside>
