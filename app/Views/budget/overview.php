<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\BudgetRenderer as B;

$deadline=$year?($years[$year]['deadline']??null):null;
$subtitle=$year?('Planjahr '.$year.($deadline?' · Abgabetermin '.date('d.m.Y',strtotime((string)$deadline)):'').' · Umsatzerlöse und Aufwendungen je Budget-Abteilung'):'Umsatzerlöse und Aufwendungen je Budget-Abteilung';
Layout::pageStart('Budgetplanung',$subtitle,$user,'Controlling');
foreach ($flash as $type=>$message) Ui::toast((string)$message,(string)$type);
echo B::assetTags();
$departments=$overview['departments'];
$all=$access->canViewAll();
// Abteilungen, denen der angemeldete Benutzer als Bearbeiter zugeordnet ist, hervorheben (Nutzerentscheidung 18.11.2026):
// globales Muster wc-record-highlight plus Badge „Meine Abteilung“.
$mine=array_flip($access->assignedDepartments());
?>
<div class="w-actionbar wc-budget-toolbar">
    <?php if ($years): ?>
    <form method="get" action="/system/controlling/budget" class="wc-budget-year-form" data-budget-year-form>
        <div class="wc-field"><label class="wc-field__label" for="budgetYear">Planjahr</label>
            <select class="wc-select" id="budgetYear" name="year"><?php foreach ($years as $y): ?><option value="<?= (int)$y['year'] ?>"<?= (int)$y['year']===$year?' selected':'' ?>><?= (int)$y['year'] ?></option><?php endforeach; ?></select></div>
        <?= Ui::button('Anzeigen','', 'secondary','refresh',['type'=>'submit','data-budget-year-submit'=>'']) ?>
    </form>
    <?php endif; ?>
    <div class="wc-actions">
        <?php if ($year && $all && $departments): ?><?= Ui::button('Export alle Abteilungen','/system/controlling/budget/export?year='.$year,'secondary','download') ?><?php endif; ?>
        <?php if ($access->canManage()): ?><?= Ui::button('Mail an Bearbeiter','/system/controlling/budget/mail','secondary','mail') ?><?php endif; ?>
        <?php if ($access->canManage()): ?><?= Ui::button('Einstellungen','/system/settings/budget','secondary','settings') ?><?php endif; ?>
    </div>
</div>
<?php if (!$years): ?>
    <section class="wc-section wc-budget-section"><div class="wc-section__body"><?= Ui::emptyState('Noch kein Planungsjahr angelegt',$access->canManage()?'Planungsjahr und Abgabetermin in den Einstellungen anlegen.':'Die Budgetplanung wird vom Controlling eröffnet.','calendar') ?></div></section>
<?php else: ?>
    <section class="wc-section wc-budget-section">
        <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span><div class="wc-section__heading"><h2 class="wc-section__title"><?= $all?'Budget-Abteilungen':'Meine Budget-Abteilungen' ?></h2><p class="wc-section__subtitle"><?= count($departments) ?> <?= count($departments)===1?'Abteilung':'Abteilungen' ?> · Beträge in Euro, Planjahr <?= (int)$year ?></p></div></div>
        <div class="wc-section__body">
        <?php if (!$departments): ?>
            <?= Ui::emptyState('Keine Budget-Abteilungen',$access->canManage()?'Budget-Abteilungen in den Einstellungen anlegen und Bearbeiter zuordnen.':'Ihnen ist keine aktive Budget-Abteilung zugeordnet.','users') ?>
        <?php else: ?>
            <div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-list">
                <thead><tr><th scope="col">Budget-Abteilung</th><th scope="col">Status</th><th scope="col" class="wc-budget-num">Umsatzerlöse</th><th scope="col" class="wc-budget-num">Aufwendungen</th><th scope="col" class="wc-budget-num">DB 1</th><th scope="col" class="wc-budget-num">Marge</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                <tbody>
                <?php // Summen-Abteilungen (Nutzerauftrag 18.11.2026): Summenzeile an ihrer Sortierposition, Sub-Abteilungen eingerückt darunter.
                foreach ($departments as $d): $t=$d['totals']; $isSum=$d['kind']==='sum'; $editable=!$isSum && $access->canEditDepartment((int)$d['id']) && ($d['plan']===null || $d['plan']['status']!=='closed');
                    $meta=array_filter([$d['manager_name'],$isSum?($d['cost_center']!==''?'KST '.$d['cost_center']:''):'KST '.$d['cost_center']]);
                    $isMine=isset($mine[(int)$d['id']]);
                    $classes=array_filter([$isSum?'is-sum-department':((int)$d['depth']===1?'is-sub-department':''),$isMine?'wc-record-highlight':'']);
                    $badges=($isSum?Ui::badge('Summe','info','album'):'').($isMine?Ui::badge('Meine Abteilung','primary','user'):''); ?>
                    <tr id="budget-department-<?= (int)$d['id'] ?>"<?= $classes?' class="'.e(implode(' ',$classes)).'"':'' ?><?= $isMine?' data-budget-mine':'' ?>>
                        <td data-label="Budget-Abteilung"><a class="wc-budget-name" href="/system/controlling/budget/department?id=<?= (int)$d['id'] ?>&amp;year=<?= (int)$year ?>" title="<?= e($d['number'].' – '.$d['name']) ?>"><strong><?= e($d['number']) ?></strong> <?= e($d['name']) ?></a><?php if ($badges!=='' || $meta): ?><div class="w-small w-muted wc-budget-meta"><?= $badges ?><?= $meta?($badges!==''?' ':'').e(implode(' · ',$meta)):'' ?></div><?php endif; ?></td>
                        <td data-label="Status"><?= $isSum?B::sumStatus((int)$d['sub_closed'],(int)$d['sub_total']):B::status($d['plan']) ?></td>
                        <td class="wc-budget-num" data-label="Umsatzerlöse"><?= e($t?B::money($t['revenue']['year']):'–') ?></td>
                        <td class="wc-budget-num" data-label="Aufwendungen"><?= e($t?B::money($t['cost_total']['year']):'–') ?></td>
                        <td class="wc-budget-num" data-label="DB 1"><strong><?= e($t?B::money($t['db1']['year']):'–') ?></strong></td>
                        <td class="wc-budget-num" data-label="Marge"><?= e($t?B::percent($t['margin']['year']):'–') ?></td>
                        <td data-label="Aktion"><?= Ui::button($editable?'Bearbeiten':'Ansehen','/system/controlling/budget/department?id='.(int)$d['id'].'&year='.(int)$year,$editable?'primary':'secondary',$editable?'pencil':'eye',['aria-label'=>($editable?'Bearbeiten: ':'Ansehen: ').$d['number'].' '.$d['name']]) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
        </div>
    </section>
    <?php if ($all && $departments): ?>
    <section class="wc-section wc-budget-section">
        <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="album"></span><div class="wc-section__heading"><h2 class="wc-section__title">Gesamtsicht</h2><p class="wc-section__subtitle">Summe über alle aktiven Budget-Abteilungen, unabhängig vom Status.</p></div></div>
        <?php // Keine eigenen Zeilen je Summen-Abteilung (Nutzerentscheidung 18.11.2026): die Subs sind in der Gesamttabelle enthalten. ?>
        <div class="wc-section__body"><?= B::resultTable('Budget '.$year.' · alle Abteilungen',$overview['totals'],'budget-total-title') ?></div>
    </section>
    <?php endif; ?>
<?php endif; ?>
<?php Layout::pageEnd(); ?>
