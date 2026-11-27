<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: Einstellungsliste Budget-Abteilungen – Sub-Abteilungen eingerückt direkt unter ihrer Summe
// (wie Budgetübersicht). Prüft BudgetSettingsService::listOrder() und die Ausgabe der View ohne Datenbank.
namespace App\Admin { if (!class_exists(Layout::class, false)) { final class Layout { public static function pageStart(...$a): void {} public static function pageEnd(...$a): void {} } } }
namespace {
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\BudgetSettingsService;

$fail=0;
$check=static function(bool $ok,string $label) use (&$fail): void { echo ($ok?'OK   ':'FAIL ').$label.PHP_EOL; if (!$ok) $fail++; };
$row=static fn(int $id,string $nr,string $kind='entry',?int $parent=null,int $active=1): array=>['id'=>$id,'number'=>$nr,'name'=>'Abteilung '.$nr,'manager_name'=>'','cost_center'=>$kind==='sum'?'':$nr,'kind'=>$kind,'parent_id'=>$parent,'sort_order'=>100,'is_active'=>$active,'revision'=>1,'users'=>[]];
// Eingangsreihenfolge wie departments(): is_active DESC, sort_order, number
$rows=[];
foreach ([$row(10,'1020'),$row(24,'1023','sum'),$row(3,'2000','sum'),$row(5,'2001','entry',3),$row(6,'2003','entry',3),$row(2,'2004'),$row(41,'2204','entry',24),$row(40,'2205','entry',24),$row(7,'3101','entry',2),$row(8,'3551','entry',99),$row(9,'9000','sum',null,0),$row(11,'9001','entry',9,0),$row(12,'9002','entry',24,0)] as $r) $rows[$r['id']]=$r;

$list=BudgetSettingsService::listOrder($rows);
$order=array_map(static fn(array $d): string=>$d['number'].'/'.$d['depth'],array_values($list));
$check($order===['1020/0','1023/0','2204/1','2205/1','9002/1','2000/0','2001/1','2003/1','2004/0','3101/0','3551/0','9000/0','9001/1'],'Reihenfolge: Subs direkt unter ihrer Summe, sonst unverändert ('.implode(' ',$order).')');
$check(count($list)===count($rows) && array_keys($list)!==[] && !array_diff_key($rows,$list),'Alle Abteilungen genau einmal, ID-Schlüssel erhalten');
$check($list[7]['depth']===0,'Zuordnung zu einer Nicht-Summe bleibt oben');
$check($list[8]['depth']===0,'Zuordnung zu fehlender Abteilung bleibt oben');
$check(BudgetSettingsService::listOrder([])===[],'Leere Liste');

// View-Ausgabe
$user=[];$flash=[];$state=['form'=>'','errors'=>[],'input'=>[],'message'=>''];$settings=['notify_email'=>'','reminder_days'=>'','remind_after_deadline'=>0,'revision'=>0,'reminder_day_list'=>[]];
$years=[];$departments=$rows;$departmentList=$list;$edit=null;$editRequested=false;$candidates=[];$help=null;$sumsReady=true;
ob_start(); include dirname(__DIR__).'/app/Views/budget/settings.php'; $html=(string)ob_get_clean();
$check(str_contains($html,'class="wc-table wc-table--responsive wc-table--auto wc-budget-tree"'),'Tabelle mit Klasse wc-budget-tree');
$check(str_contains($html,'<tr id="budget-department-3" class="is-sum-department">'),'Summenzeile markiert');
$check(str_contains($html,'<tr id="budget-department-6" class="is-sub-department">'),'Sub-Abteilung eingerückt markiert');
$check(strpos($html,'id="budget-department-3"')<strpos($html,'id="budget-department-6"') && strpos($html,'id="budget-department-6"')<strpos($html,'id="budget-department-2"'),'Sub-Abteilung 2003 zwischen Summe 2000 und 2004');
preg_match('~<tr id="budget-department-6".*?</tr>~s',$html,$sub);preg_match('~<tr id="budget-department-7".*?</tr>~s',$html,$top);
$check(!str_contains($sub[0]??'','Gehört zu'),'Kein „Gehört zu“ bei eingerückter Sub-Abteilung');
$check(str_contains($top[0]??'','Gehört zu 2004'),'„Gehört zu“ bleibt bei nicht eingerückter Zuordnung');
$check(str_contains($html,'<tr id="budget-department-2">'),'Normale Zeile ohne Zusatzklasse');

echo $fail===0?'Alle Prüfungen bestanden.'.PHP_EOL:$fail.' Prüfung(en) fehlgeschlagen.'.PHP_EOL;
exit($fail===0?0:1);
}
