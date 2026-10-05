<?php
use App\Admin\Ui;
use App\Services\TenderCatalogService;
use App\Views\TenderRenderer;
$overviewUrl=$guideUrl($guideStep).'&tab=overview';
$overviewSections=['status'=>'Status','reminders'=>'Reminder','notes'=>'Notizen','activity'=>'Aktivitätsprotokoll'];
$overviewSection=match($_GET['tab']??''){'notes'=>'notes','reminder'=>'reminders','activity'=>'activity',default=>(string)($_GET['section']??'status')};
if(isset($_GET['reminder_saved'])||isset($_GET['reminder_deleted']))$overviewSection='reminders';
if(!isset($overviewSections[$overviewSection]))$overviewSection='status';
?>
<?php if(!empty($tenantDetail)&&$canDocuments): ?>
<div class="w-actionbar" aria-label="Ausschreibungsübersicht – Aktionen">
<div><h2 class="w-card-title">Ausschreibungsübersicht</h2></div>
<div class="w-actions">
<?php if(!empty($canEditNotes)): ?><?= Ui::button('Intern senden',$detailUrl('overview-send'),'primary','mail') ?><?php endif; ?>
<?= Ui::button('PDF',$detailUrl('overview-pdf'),'secondary','file-pdf') ?>
<?php require __DIR__.'/detail-delete.php'; ?>
</div></div>
<?php endif; ?>
<nav class="wc-tabs uk-margin-bottom" aria-label="Bereiche der Ausschreibungsübersicht" data-tender-overview-nav>
<?php foreach($overviewSections as $section=>$label): ?>
<a class="wc-tabs__item" data-guide-step-link href="<?= e($overviewUrl.'&section='.$section) ?>"<?= $overviewSection===$section?' aria-current="page"':'' ?>><?= e($label) ?><?php if($section==='notes'): ?><?= Ui::badge((string)count($tenderNotes),'neutral') ?><?php endif; ?></a>
<?php endforeach; ?>
</nav>
<div data-tender-overview-page>
<?php if($overviewSection==='status'):
$statusLabel=TenderCatalogService::statusLabel((string)$t['status_code']);
$nextRequestDue=null;
foreach($requests as $request){
    if(in_array($request['status_code'],['accepted','declined','done','not_usable','cancelled','withdrawn'],true))continue;
    $due=trim((string)($request['internal_due_at']??''));
    if($due!==''&&$due!=='0000-00-00 00:00:00'&&($nextRequestDue===null||strcmp($due,$nextRequestDue)<0))$nextRequestDue=$due;
}
$overviewFacts=[
    'Status'=>Ui::badge($statusLabel,'neutral'),
    'Abgabefrist'=>TenderRenderer::deadlineBadgeHtml($t['submission_deadline']??''),
    'Nächste offene Antwortfrist'=>$nextRequestDue?TenderRenderer::deadlineBreakHtml($nextRequestDue):'Keine offene Frist',
    'Verantwortlich'=>e(trim((string)($t['processor_name']??''))?:'Nicht zugeordnet'),
    'Offene Preisanfragen'=>(int)$counts['open_requests'].' / '.(int)$counts['requests'],
];
if($guide['stopped'])$overviewFacts['Fortschritt']='Teilnahme beendet';
elseif(!$canDocuments)$overviewFacts['Fortschritt']='Ohne Dokumentleserecht nicht vollständig verfügbar';
else{
    $overviewProgress=max(0,min(100,(int)$progress));
    $overviewFacts['Fortschritt']=$overviewProgress.' %<div class="w-tender-progress uk-margin-small-top" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$overviewProgress.'" aria-label="Bearbeitungsfortschritt"><span style="width:'.$overviewProgress.'%"></span></div>';
}
if($canDocuments){$overviewFacts['Freigabe']=e($guide['steps'][6]['status']);$overviewFacts['Abgabe']=e($guide['steps'][7]['status']);}
?>
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid data-tender-status-layout>
<div><section class="wc-section" data-tender-overview-status>
<header class="wc-section__header"><h2 class="wc-section__title">Status</h2></header>
<div class="wc-section__body"><dl class="uk-grid-small uk-child-width-1-2@m uk-margin-remove-top" uk-grid>
<?php foreach($overviewFacts as $label=>$value): ?><div><dt class="wc-field__label"><?= e($label) ?></dt><dd class="uk-margin-remove-left uk-text-break"><?= $value ?></dd></div><?php endforeach; ?>
</dl>
<?php if(!empty($overviewStatusForm)): ?><div class="uk-margin-top"><?= $overviewStatusForm ?></div><?php endif; ?>
</div>
</section></div>
<div><section class="wc-section" data-tender-timeline data-tender-status-timeline>
<header class="wc-section__header"><h2 class="wc-section__title">Zeitachse</h2></header>
<div class="wc-section__body">
<?php TenderRenderer::renderGeneralReminders($t,$reminderRules,true,null,$guideStep,'timeline',$canDocuments?($workflow['submitted_at']??null):null); ?>
</div>
</section></div>
</div>
<?php elseif($overviewSection==='reminders'): ?>
<div class="uk-grid-small uk-child-width-1-2@m" uk-grid data-tender-reminder-layout>
<div><section class="wc-section" id="tender-general-reminders" data-tender-timeline>
<header class="wc-section__header"><h2 class="wc-section__title"><?= e($overviewSections[$overviewSection]) ?></h2></header>
<div class="wc-section__body">
<?php TenderRenderer::renderGeneralReminders($t,$reminderRules,!isset($reminderFields),$reminderFields??null,$guideStep,$overviewSection); ?>
</div>
</section></div>
<div><section class="wc-section" data-tender-timeline data-tender-status-timeline>
<header class="wc-section__header"><h2 class="wc-section__title">Zeitachse</h2></header>
<div class="wc-section__body">
<?php TenderRenderer::renderGeneralReminders($t,$reminderRules,true,null,$guideStep,'timeline',$canDocuments?($workflow['submitted_at']??null):null); ?>
</div>
</section></div>
</div>
<?php elseif($overviewSection==='notes'): ?>
<div id="tender-notes"><?php require __DIR__.'/detail-notes.php'; ?></div>
<?php else: require __DIR__.'/detail-activity.php'; endif; ?>
</div>
