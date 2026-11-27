<?php
declare(strict_types=1);
// Paket B-II-b Kundenansichten, Teilpaket 6 (26.11.2026): gemeinsame Umsatzansicht app/Views/customers/revenue.php.
// Mandantenweg mit zwei Währungen (U1: Block je Währung), Bestandsweg mit einem Block wie bisher.
require dirname(__DIR__).'/app/bootstrap.php';
if(!function_exists('csrf_field')){function csrf_field():string{return '<input type="hidden" name="csrf" value="x">';}}
$render=static function(?array $offerContext,array $blocks):string{
    $id=7;$customerRevenueBlocks=$blocks;
    $customerRevenueTotals=$blocks[0]['totals'];$customerRevenueBySource=$blocks[0]['by_source'];$customerRevenueByAddress=$blocks[0]['by_address'];$customerRevenueByMonth=$blocks[0]['by_month'];$customerRevenueByTeam=$blocks[0]['by_team'];$customerGroupRevenueTotals=$blocks[0]['group_totals'];
    $customerExternalIds=[['source'=>'translogica','source_customer_number'=>'<b>TL1</b>','address_label'=>'','address_name'=>'','address_street'=>'','address_zip'=>'','address_city'=>'']];
    $customerRevenueYears=[2026,2025];$customerRevenueYear=2026;$customerRevenueIsTotal=false;$customerRevenuePeriodLabel='2026';$customerRevenuePeriodSentence='Jahr 2026';
    $customerRevenueRange=['from'=>'2026-01-01','to'=>'2026-12-31'];$customerTranslogicaRead=null;
    ob_start();require dirname(__DIR__).'/app/Views/customers/revenue.php';return (string)ob_get_clean();
};
$block=static fn(?string $currency,float $revenue,string $source):array=>['currency'=>$currency,
    'totals'=>['booking_count'=>2,'revenue'=>$revenue,'costs'=>40,'contribution_margin'=>60],
    'by_source'=>[['group_key'=>$source,'revenue'=>$revenue,'costs'=>40,'contribution_margin'=>60,'contribution_margin_percent'=>60.0]],
    'by_address'=>[['group_label'=>'Lager <i>Nord</i>','source'=>'translogica','source_customer_number'=>'4711','booking_count'=>2,'revenue'=>$revenue,'costs'=>40,'contribution_margin'=>60]],
    'by_month'=>[['group_key'=>'2026-01-01','revenue'=>$revenue,'costs'=>40,'contribution_margin'=>60]],
    'by_team'=>[['group_key'=>'Team A','revenue'=>$revenue]],
    'group_totals'=>['booking_count'=>3,'revenue'=>$revenue*2,'contribution_margin'=>120]];
$check=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};

$tenant=$render(['tenant'=>2],[$block('CHF',10.0,'translogica'),$block('EUR',100.0,'<script>alert(1)</script>')]);
foreach(['Währung CHF','Währung EUR','10,00 CHF','100,00 €','200,00 €','tenant=2','revenue_year=2025','revenue_year=all','id="customerRevenueLineChart"','id="customerRevenueLineChart1"','id="customerRevenueTeamChart1"','&lt;script&gt;alert(1)&lt;/script&gt;','Lager &lt;i&gt;Nord&lt;/i&gt;','&lt;b&gt;TL1&lt;/b&gt;','Unternehmensauswertung','Konzernauswertung','Währungen getrennt ausgewiesen.'] as $expected)$check(str_contains($tenant,$expected),'Tenant view missing '.$expected);
$check(!str_contains($tenant,'<script>alert(1)</script>')&&!str_contains($tenant,'110,00'),'Unsafe output or currencies summed');
$check(substr_count($tenant,'Externe Kundennummern')===1&&substr_count($tenant,'revenue-charts.js')===1,'External numbers or chart script repeated per block');
$check(substr_count($tenant,'"currency":"CHF"')===2&&substr_count($tenant,'"currency":"EUR"')===2,'Chart currency per block');
$check(substr_count($tenant,'<div')===substr_count($tenant,'</div>'),'Unbalanced div elements (tenant)');

$legacy=$render(null,[$block(null,100.0,'translogica')]);
$check(!str_contains($legacy,'tenant=')&&!str_contains($legacy,'Währung ')&&!str_contains($legacy,'Währungen getrennt')&&str_contains($legacy,'100,00 €')&&str_contains($legacy,'id="customerRevenueLineChart"'),'Legacy view must stay a single block without tenant parameter');
$check(substr_count($legacy,'<div')===substr_count($legacy,'</div>'),'Unbalanced div elements (legacy)');
echo "Customer revenue view: one view for both paths, one block per currency (no cross-currency sums, unique chart ids, external numbers once), tenant year links, escaping and unchanged legacy single block passed.\n";
