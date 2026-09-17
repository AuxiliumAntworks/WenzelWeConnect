<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Http\Controller\OfferTypeStatisticsController;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$input=['from'=>'2026-01-01','to'=>'2026-03-31'];
$report=Statistics::report($pdo,$input);
$assert(count($report['customers'])===3 && $report['customers'][1]['total']===6 && $report['customers'][2]['total']===3,'Unique offers per customer');
$assert($report['customers'][1]['categories']===['freight_spot'=>3,'sea_freight'=>2,'intermodal_route'=>1,'warehouse_logistics'=>0,'general'=>1],'Multiple categories count once each, duplicate and disabled blocks excluded');
$assert($report['customers'][2]['categories']===['freight_spot'=>0,'sea_freight'=>0,'intermodal_route'=>1,'warehouse_logistics'=>1,'general'=>1],'All category columns present including zeroes');
$assert($report['customers'][999]['total']===1 && str_contains($report['customers'][999]['label'],'#999'),'Missing customer record retained with explicit fallback');
$assert(array_keys($report['customers'])===[2,999,1],'Alphabetical order, stable customer identities');
$assert(array_sum(array_column($report['customers'],'total'))===$report['total'],'Unique customer totals reconcile');
foreach (Statistics::CATEGORIES as $key=>$label) {
    $assert(array_sum(array_map(static fn($customer)=>$customer['categories'][$key],$report['customers']))===$report['categories'][$key]['total'],'Category totals reconcile: '.$key);
}
$filtered=Statistics::report($pdo,$input+['created_by'=>['2']]);
$assert(array_keys($filtered['customers'])===[2],'Creator filter applies');
$filtered=Statistics::report($pdo,$input+['created_by'=>['1','2'],'customer_id'=>'1']);
$assert(array_keys($filtered['customers'])===[1] && $filtered['customers'][1]['total']===6,'Combined customer and multiple creator filters');
$filtered=Statistics::report($pdo,['period'=>'quarters','from'=>'2026-01-01','quarters'=>[1,3],'created_by'=>['1','2']]);
$assert($filtered['customers'][1]['total']===6,'Gap quarter excluded from customer breakdown');
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("INSERT INTO customers(id,name) VALUES(3,'Adler Logistik');
    INSERT INTO offers(id,customer_id,created_by,status,offer_date) VALUES(300,3,1,'draft','2026-02-01'),(301,NULL,1,'draft','2026-02-01');");
$pdo->exec('PRAGMA query_only=ON');
$withMissing=Statistics::report($pdo,$input);
$assert($withMissing['customers'][2]['total']===3 && $withMissing['customers'][3]['total']===1,'Identical customer names are not merged');
$assert($withMissing['customers'][0]['label']==='Ohne Kunde','Offers without customer retained');
$_GET=$input;
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'data-offer-type-customers') && str_contains($html,'Müller &amp; Söhne &lt;Test&gt;') && !str_contains($html,'Söhne <Test>'),'Customer table escaped');
$_GET=['from'=>'2020-01-01','to'=>'2020-03-31'];
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'Keine Kunden mit Angeboten in dieser Auswahl.'),'Empty selection message');
echo "offer type customers tests passed\n";
