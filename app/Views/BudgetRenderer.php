<?php
declare(strict_types=1);
namespace App\Views;

use App\Admin\Ui;
use App\Services\{BudgetPlanCalculator,BudgetPositionCatalog};

/** Shared output of the budget planning (amounts, status, read-only result tables). */
final class BudgetRenderer
{
    public static function money(?float $value): string
    {
        return $value===null?'':BudgetPlanCalculator::formatAmount(round($value,2));
    }

    public static function percent(?float $value): string
    {
        return $value===null?'–':number_format($value,1,',','.').' %';
    }

    public static function status(?array $plan): string
    {
        if ($plan===null) return Ui::badge('Nicht begonnen','neutral','minus-circle');
        return $plan['status']==='closed'?Ui::badge('Final abgeschlossen','success','lock'):Ui::badge('In Bearbeitung','warning','pencil');
    }

    /** Status einer Summen-Abteilung (Nutzerauftrag 18.11.2026): abgeschlossene von allen aktiven Sub-Abteilungen. */
    public static function sumStatus(int $closed,int $total): string
    {
        if ($total===0) return Ui::badge('Keine Sub-Abteilungen','neutral','minus-circle');
        return Ui::badge($closed.' von '.$total.' final abgeschlossen',$closed===$total?'success':'warning',$closed===$total?'lock':'pencil');
    }

    public static function assetTags(): string
    {
        $root=dirname(__DIR__,2).'/public/assets/admin/';
        $v=static fn(string $file): string=>substr((string)@hash_file('sha256',$root.$file),0,12);
        return '<link rel="stylesheet" href="/assets/admin/budget-planning.css?v='.e($v('budget-planning.css')).'"><script src="/assets/admin/budget-planning.js?v='.e($v('budget-planning.js')).'" defer></script>';
    }

    /**
     * Aufwendungen in Ergebnisdarstellungen immer negativ und rot (Nutzerentscheidung 25.11.2026); erfasst werden sie positiv.
     */
    public static function costMoney(float $value): string
    {
        $negated=-$value;
        return self::money(abs($negated)<0.005?0.0:$negated);
    }

    /** Listenzelle „Aufwendungen“ (Übersicht, Summenseite): negativ und rot, ohne Plan „–“. */
    public static function costCell(?array $totals): string
    {
        if ($totals===null) return '<td class="wc-budget-num" data-label="Aufwendungen">–</td>';
        return '<td class="wc-budget-num wc-budget-negative" data-label="Aufwendungen">'.e(self::costMoney((float)$totals['cost_total']['year'])).'</td>';
    }

    /** Kurze Zeilenbeschriftung mit vollständiger Bezeichnung als Tooltip (Maus, Tastatur, Touch) und für Screenreader. */
    public static function shortLabel(string $short,string $full): string
    {
        return '<span class="wc-budget-short" tabindex="0" aria-label="'.e($full).'" uk-tooltip="'.e('title: '.$full.'; pos: top-left').'">'.e($short).'</span>';
    }

    /**
     * Read-only result table: revenues per region, expenses, DB 1 and margin per month and year (no previous-year comparison, Nutzerentscheidung 18.11.2026).
     * @param array $totals BudgetPlanCalculator::totals()/sum()
     */
    public static function resultTable(string $title,array $totals,string $id=''): string
    {
        $rows=[];
        foreach (BudgetPositionCatalog::REVENUES as $code=>$position) $rows[]=[$position['label'],$totals['regions'][$code],'','region:'.$code];
        $rows[]=['Summe Umsatzerlöse',$totals['revenue'],'is-sum','revenue'];
        foreach (BudgetPositionCatalog::COSTS as $code=>$position) $rows[]=[self::shortLabel($position['short'],$position['label']),$totals['costs'][$code],'is-cost-result','cost:'.$code,true,true];
        $rows[]=['Summe Kosten',$totals['cost_total'],'is-sum','cost_total',false,true];
        $rows[]=['DB 1',$totals['db1'],'is-result','db1'];
        $html='<div class="wc-table-heading"><h3 class="wc-table-heading__title"'.($id!==''?' id="'.e($id).'"':'').'>'.e($title).'</h3></div>';
        $html.='<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto wc-budget-grid wc-budget-grid--result"'.($id!==''?' aria-labelledby="'.e($id).'"':'').'><thead><tr><th scope="col">Position</th>';
        foreach (BudgetPositionCatalog::MONTHS as $month) $html.='<th scope="col" class="wc-budget-num">'.e($month).'</th>';
        $html.='<th scope="col" class="wc-budget-num">Gesamt</th></tr></thead><tbody>';
        foreach ($rows as $rowData) { [$label,$series,$class,$key]=$rowData; $labelHtml=!empty($rowData[4])?$label:e($label); $cost=!empty($rowData[5]);
            $numClass='wc-budget-num'.($cost?' wc-budget-negative':''); $fmt=static fn(float $v): string=>$cost?self::costMoney($v):self::money($v);
            $html.='<tr class="'.e($class).'"'.($key!==''?' data-budget-total="'.e($key).'"':'').($cost?' data-budget-negative':'').'><th scope="row" data-label="Position">'.$labelHtml.'</th>';
            for ($m=1;$m<=12;$m++) $html.='<td class="'.$numClass.'" data-label="'.e(BudgetPositionCatalog::MONTHS[$m-1]).'" data-month="'.$m.'">'.e($fmt((float)$series[$m])).'</td>';
            $html.='<td class="'.$numClass.' wc-budget-year" data-label="Gesamt" data-month="year">'.e($fmt((float)$series['year'])).'</td></tr>';
        }
        $html.='<tr class="is-result" data-budget-total="margin"><th scope="row" data-label="Position">Marge (DB 1 / Umsatz)</th>';
        for ($m=1;$m<=12;$m++) $html.='<td class="wc-budget-num" data-label="'.e(BudgetPositionCatalog::MONTHS[$m-1]).'" data-month="'.$m.'">'.e(self::percent($totals['margin'][$m])).'</td>';
        $html.='<td class="wc-budget-num wc-budget-year" data-label="Gesamt" data-month="year">'.e(self::percent($totals['margin']['year'])).'</td></tr>';
        return $html.'</tbody></table></div>';
    }
}
