<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Http\Controller\OfferTypeStatisticsController;
use App\Auth\Auth;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$input=['from'=>'2026-01-01','to'=>'2026-03-31'];
$r=Statistics::report($pdo,$input);
foreach ($r['categories'] as $category=>$counts) {
    foreach (['total'=>'Erstellt','sent'=>'Versendet'] + Statistics::STATUSES as $metric=>$label) {
        $list=Statistics::offers($pdo,$input+['category'=>$category,'metric'=>$metric]);
        $assert($list['total']===$counts[$metric] && count($list['offers'])===$counts[$metric],'List reconciles: '.$category.'/'.$metric);
        $ids=array_column($list['offers'],'id');
        $assert(count($ids)===count(array_unique($ids)),'No duplicate offer rows');
    }
}
$list=Statistics::offers($pdo,$input+['category'=>'sea_freight']);
$assert(array_map('intval',array_column($list['offers'],'id'))===[7,1],'Two sea freight offers, newest first, duplicate blocks collapsed');
$assert($list['offers'][0]['valid_until']===null && $list['offers'][1]['valid_until']==='2026-12-31','Valid-until retained and legacy zero date treated as missing');
$assert(Statistics::offers($pdo,$input+['category'=>'sea_freight','created_by'=>['2']])['total']===0,'Creator filter retained');
$assert(Statistics::offers($pdo,$input+['category'=>'general','customer_id'=>'2'])['total']===1,'Customer filter retained');
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("UPDATE offers SET offer_number='SEE-<2026>',title='Transport <Test>' WHERE id=1;
    INSERT INTO offers(id,customer_id,created_by,status,offer_date,offer_number,title) VALUES
    (301,1,1,'cancelled','2026-01-10','SPOT-301','Tagespreis 1'),
    (302,1,1,'storniert','2026-03-10','SPOT-302','Tagespreis 2'),
    (303,1,2,'cancelled','2026-07-10','SPOT-303','Tagespreis 3'),
    (304,1,1,'cancelled','2026-04-10','SPOT-304','Ausgeschlossenes Quartal');
    INSERT INTO offer_block_instances VALUES
    (301,301,NULL,'freight.spot',NULL,NULL,1),(302,302,NULL,'freight.spot',NULL,NULL,1),
    (303,303,NULL,'freight.spot',NULL,NULL,1),(304,304,NULL,'freight.spot',NULL,NULL,1),
    (305,301,NULL,'freight.spot',NULL,NULL,1);");
$pdo->exec('PRAGMA query_only=ON');
$quarters=['period'=>'quarters','from'=>'2026-01-01','quarters'=>[1,3],'created_by'=>['1','2'],'customer_id'=>'1','category'=>'freight_spot','metric'=>'cancelled'];
$list=Statistics::offers($pdo,$quarters);
$assert($list['total']===3 && array_map('intval',array_column($list['offers'],'id'))===[303,302,301],'Three cancelled spot offers including legacy status, no gap-quarter offer');
foreach ([['category'=>[]],['category'=>'unknown'],['metric'=>'unknown'],['metric'=>[]],['page'=>'0'],['page'=>[]],['page'=>'1 OR 1=1']] as $bad) {
    try { Statistics::offers($pdo,array_replace($quarters,$bad)); throw new RuntimeException('Bad detail selection accepted'); } catch (InvalidArgumentException) {}
}
foreach (['offers.view','offers.analytics'] as $denied) {
    Auth::$allowed=array_values(array_diff(['offers.view','offers.analytics'],[$denied]));
    try { (new OfferTypeStatisticsController())->offers(); throw new RuntimeException('Unauthorized detail'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'Both permissions required on direct links'); }
}
Auth::$allowed=['offers.view','offers.analytics'];
$_GET=$quarters;
$html=(new OfferTypeStatisticsController())->offers();
$assert(str_contains($html,'data-offer-detail-total>3') && str_contains($html,'/system/offers/show?id=301') && !str_contains($html,'/system/offers/show?id=304'),'Details render filtered links');
$_GET=$input+['category'=>'sea_freight'];
$html=(new OfferTypeStatisticsController())->offers();
$doc=new DOMDocument();@$doc->loadHTML($html);$xp=new DOMXPath($doc);
$assert($xp->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1 && substr_count($html,'Zurück zur Auswertung')===1,'One shared header return with filters');
$assert(str_contains($html,'Angebot ohne Angebotsnummer') && !str_contains($html,'Angebot #7'),'No internal ID fallback');
$assert(str_contains($html,'Gültig bis') && str_contains($html,'31.12.2026'),'Validity column rendered');
$assert(str_contains($html,'SEE-&lt;2026&gt;') && str_contains($html,'Transport &lt;Test&gt;'),'Offer titles and numbers escaped');
$_GET=['category'=>'bad'];
$html=(new OfferTypeStatisticsController())->offers();
$assert(http_response_code()===422 && str_contains($html,'role="alert"') && !str_contains($html,'data-offer-detail-total'),'Bad direct link shows no fallback records');
// Exercise bounded pagination with duplicates in the classifier source.
$pdo->exec('PRAGMA query_only=OFF');
$insert=$pdo->prepare("INSERT INTO offers(id,customer_id,created_by,status,offer_date) VALUES(?,1,1,'draft','2026-02-01')");
for ($i=400;$i<455;++$i) { $insert->execute([$i]); }
$pdo->exec('PRAGMA query_only=ON');
$first=Statistics::offers($pdo,$input+['category'=>'general','metric'=>'open']);
$second=Statistics::offers($pdo,$input+['category'=>'general','metric'=>'open','page'=>'2']);
$assert($first['total']===56 && count($first['offers'])===50 && count($second['offers'])===6 && $first['pages']===2,'Pagination counts full cohort');
$assert(!array_intersect(array_column($first['offers'],'id'),array_column($second['offers'],'id')),'Pagination does not repeat offers');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
$assert(str_contains($routes,"'/system/offers/statistik/angebote', [\\App\\Http\\Controller\\OfferTypeStatisticsController::class, 'offers'], ['offers.view','offers.analytics']"),'Explicit detail route permissions');
echo "offer type details tests passed\n";
