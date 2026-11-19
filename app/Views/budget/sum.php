<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Admin\Ui;
use App\Services\BudgetPositionCatalog as C;
use App\Views\BudgetRenderer as B;

// Summen-Abteilung (Nutzerauftrag 18.11.2026): nur lesend, Aufbau wie die Erfassung – Umsatzerlöse je Sub-Abteilung,
// Aufwendungen je Position summiert, Ergebnis der Summe, darunter die Sub-Abteilungen mit Status.
$title=$department['number'].' – '.$department['name'];
$children=$sumData['children'];$totals=$sumData['totals'];$closed=(int)$sumData['closed'];
$subtitle=array_filter(['Budget '.$year,'Summen-Abteilung',$department['manager_name']!==''?'Abteilungs-/Bereichsleitung: '.$department['manager_name']:'',$deadline?'Abgabetermin '.date('d.m.Y',strtotime((string)$deadline)):'']);
page_back_action('/system/controlling/budget?year='.$year,'Zurück zur Übersicht');
Layout::pageStart($title,implode(' · ',$subtitle),$user,'Controlling');
foreach ($flash as $type=>$text) Ui::toast((string)$text,(string)$type);
echo B::assetTags();

$months=static function(array $series): string {
    $html='';
    for ($m=1;$m<=12;$m++) $html.='<td class="wc-budget-num" data-label="'.e(C::MONTHS[$m-1]).'" data-month="'.$m.'">'.e(B::money((float)$series[$m])).'</td>';
    return $html.'<td class="wc-budget-num wc-budget-year" data-label="Gesamt" data-month="year">'.e(B::money((float)$series['year'])).'</td>';
};
$head=static function(string $first): string {
    $html='<thead><tr><th scope="col">'.e($first).'</th>';
    foreach (C::MONTHS as $month) $html.='<th scope="col" class="wc-budget-num">'.e($month).'</th>';
    return $html.'<th scope="col" class="wc-budget-num">Gesamt</th></tr></thead>';
};
$childLabel=static function(array $child) use ($access,$year): string {
    $text=$child['number'].' '.$child['name'];
    return $access->canViewDepartment((int)$child['id'])
        ?'<a href="/system/controlling/budget/department?id='.(int)$child['id'].'&amp;year='.(int)$year.'">'.e($text).'</a>'
        :e($text);
};
$accordion=static function(string $id,string $icon,string $heading,string $subheading,string $body): string {
    return '<details class="wc-accordion wc-budget-accordion" id="'.e($id).'"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="'.e($icon).'"></span>'
        .'<span class="wc-accordion__heading"><span class="wc-accordion__title" id="'.e($id).'-title">'.e($heading).'</span><span class="wc-accordion__subtitle">'.e($subheading).'</span></span>'
        .'<span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body wc-budget-area">'.$body.'</div></details>';
};

if ($message!=='') echo Ui::alert($message,'danger');
echo Ui::alert('Summen-Abteilung ohne eigene Erfassung: Die Werte sind die Summe der aktiven Sub-Abteilungen'.($children?' ('.$closed.' von '.count($children).' final abgeschlossen)':'').'. Änderungen erfolgen in den Sub-Abteilungen.','info');
?>
<?php if ($children): ?>
<div class="wc-budget-form" data-budget-form>
    <div class="wc-accordion-list wc-budget-accordions">
    <?php foreach (C::REVENUES as $code=>$position):
        $body='<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-grid" aria-labelledby="budget-'.e($code).'-title">'.$head('Sub-Abteilung').'<tbody>';
        foreach ($children as $child) $body.='<tr class="is-customer" data-budget-sub="'.(int)$child['id'].'"><th scope="row" data-label="Sub-Abteilung">'.$childLabel($child).'</th>'.$months($child['totals']['regions'][$code]).'</tr>';
        $body.='<tr class="is-sum" data-budget-region="'.e($code).'"><th scope="row" data-label="Position">'.e($position['label']).'</th>'.$months($totals['regions'][$code]).'</tr></tbody></table></div>';
        echo $accordion('budget-'.$code,'database',$position['label'],'Je Sub-Abteilung, summiert.',$body);
    endforeach;
    $body='<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-grid" aria-labelledby="budget-costs-title">'.$head('Position').'<tbody>';
    foreach (C::COSTS as $code=>$position) $body.='<tr class="is-cost"><th scope="row" data-label="Position">'.B::shortLabel($position['short'],$position['label']).'</th>'.$months($totals['costs'][$code]).'</tr>';
    $body.='<tr class="is-sum" data-budget-costs><th scope="row" data-label="Position">Summe Kosten</th>'.$months($totals['cost_total']).'</tr></tbody></table></div>';
    echo $accordion('budget-costs','credit-card','Aufwendungen','Summe aller Sub-Abteilungen je Position.',$body);
    echo '<details class="wc-accordion wc-budget-accordion" id="budget-result" data-budget-result><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="bolt"></span><span class="wc-accordion__heading"><span class="wc-accordion__title" id="budget-result-title">Ergebnis</span><span class="wc-accordion__subtitle">DB 1 = Umsatzerlöse − Aufwendungen, Marge = DB 1 / Umsatzerlöse.</span></span><span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body wc-budget-area">'
        .B::resultTable('Budget '.$year.' · '.$title,$totals,'budget-result-table').'</div></details>'; ?>
    </div>
</div>
<?php endif; ?>
<section class="wc-section wc-budget-section" id="budget-sub-departments">
    <div class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span><div class="wc-section__heading"><h2 class="wc-section__title">Sub-Abteilungen</h2><p class="wc-section__subtitle"><?= count($children) ?> <?= count($children)===1?'Sub-Abteilung':'Sub-Abteilungen' ?> · Beträge in Euro, Planjahr <?= (int)$year ?></p></div></div>
    <div class="wc-section__body">
    <?php if (!$children): ?>
        <?= Ui::emptyState('Keine Sub-Abteilungen',$access->canManage()?'In den Einstellungen bei den Budget-Abteilungen „Gehört zu Summe“ wählen.':'Dieser Summen-Abteilung ist noch keine aktive Budget-Abteilung zugeordnet.','users') ?>
    <?php else: ?>
        <div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-list">
            <thead><tr><th scope="col">Budget-Abteilung</th><th scope="col">Status</th><th scope="col" class="wc-budget-num">Umsatzerlöse</th><th scope="col" class="wc-budget-num">Aufwendungen</th><th scope="col" class="wc-budget-num">DB 1</th><th scope="col" class="wc-budget-num">Marge</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
            <tbody>
            <?php foreach ($children as $d): $t=$d['plan']!==null?$d['totals']:null; $visible=$access->canViewDepartment((int)$d['id']); $editable=$access->canEditDepartment((int)$d['id']) && ($d['plan']===null || $d['plan']['status']!=='closed');
                $meta=array_filter([$d['manager_name'],'KST '.$d['cost_center']]); ?>
                <tr id="budget-department-<?= (int)$d['id'] ?>">
                    <td data-label="Budget-Abteilung"><?php if ($visible): ?><a class="wc-budget-name" href="/system/controlling/budget/department?id=<?= (int)$d['id'] ?>&amp;year=<?= (int)$year ?>" title="<?= e($d['number'].' – '.$d['name']) ?>"><strong><?= e($d['number']) ?></strong> <?= e($d['name']) ?></a><?php else: ?><span class="wc-budget-name"><strong><?= e($d['number']) ?></strong> <?= e($d['name']) ?></span><?php endif; ?><div class="w-small w-muted"><?= e(implode(' · ',$meta)) ?></div></td>
                    <td data-label="Status"><?= B::status($d['plan']) ?></td>
                    <td class="wc-budget-num" data-label="Umsatzerlöse"><?= e($t?B::money($t['revenue']['year']):'–') ?></td>
                    <td class="wc-budget-num" data-label="Aufwendungen"><?= e($t?B::money($t['cost_total']['year']):'–') ?></td>
                    <td class="wc-budget-num" data-label="DB 1"><strong><?= e($t?B::money($t['db1']['year']):'–') ?></strong></td>
                    <td class="wc-budget-num" data-label="Marge"><?= e($t?B::percent($t['margin']['year']):'–') ?></td>
                    <td data-label="Aktion"><?php if ($visible): ?><?= Ui::button($editable?'Bearbeiten':'Ansehen','/system/controlling/budget/department?id='.(int)$d['id'].'&year='.(int)$year,$editable?'primary':'secondary',$editable?'pencil':'eye',['aria-label'=>($editable?'Bearbeiten: ':'Ansehen: ').$d['number'].' '.$d['name']]) ?><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    </div>
</section>
<?php Layout::pageEnd(); ?>
