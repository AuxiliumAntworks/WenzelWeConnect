<?php
declare(strict_types=1);
require __DIR__.'/support/commercial_status_analysis_bootstrap.php';
use App\Services\CommercialStatusAnalysisService as Analysis;
use App\Http\Controller\CommercialStatusAnalysisController as Controller;
use App\Auth\Auth;
$assert = static function(bool $condition,string $message): void { if (!$condition) { throw new RuntimeException($message); } };
$input=['from'=>'2026-09-01','to'=>'2026-09-30'];
$selection=Analysis::selection('offers',$input);
$assert($selection['end']==='2026-10-01','Inclusive end date');
$offers=Analysis::report($pdo,'offers',$selection);
$assert($offers['total']===5,'Only offer-date cohort; no created/accepted fallback or hidden records');
$assert($offers['counts']['accepted']===2 && $offers['counts']['rejected']===1,'Normalized outcomes counted once per record');
$assert($offers['counts']['review']===1 && $offers['labels']['review']==='In Prüfung','German review label');
$assert($offers['counts']['sonderstatus']===1 && $offers['labels']['sonderstatus']==='Sonderprüfung','Inactive custom status retained');
$assert($offers['missing_date']===1,'Undated offer not silently included');
$assert($offers['customers'][999]['total']===1,'Missing customer join cannot discard offers');
$assert(array_sum(array_column($offers['customers'],'total'))===5 && $offers['months']['2026-09']['total']===5,'Breakdowns reconcile');
$assert(Analysis::report($pdo,'offers',Analysis::selection('offers',['from'=>'2025-01-01','to'=>'2025-01-01']))['total']===0,'Empty period');
$tenders=Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input));
$assert($tenders['total']===3 && $tenders['counts']['won']===1 && $tenders['counts']['lost']===1,'Won tenders and final day timestamp included');
$deadline=Analysis::report($pdo,'tenders',Analysis::selection('tenders',$input+['date_basis'=>'submission_deadline']));
$assert($deadline['total']===2 && $deadline['counts']['submitted']===1 && $deadline['counts']['won']===0 && $deadline['missing_date']===1,'Deadline selection is independent');
foreach ([['from'=>'2026-02-30'],['to'=>'2026-08-01'],['from'=>[]],['date_basis'=>'created_at'],['date_basis'=>'offer_date; DROP TABLE offers']] as $bad) {
    try { Analysis::selection('offers',array_replace($input,$bad));throw new RuntimeException('Invalid filter accepted'); } catch (InvalidArgumentException) {}
}
$assert(Analysis::selection('offers',['from'=>'2024-02-29','to'=>'2024-02-29'])['end']==='2024-03-01','Leap day');
foreach (['offers','tenders'] as $kind) {
    foreach ([$kind.'.view',$kind.'.analytics'] as $denied) {
        Auth::$allowed=array_values(array_diff(['offers.view','offers.analytics','tenders.view','tenders.analytics'],[$denied]));
        try { (new Controller())->$kind();throw new RuntimeException('Missing authorization'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'Both permissions required'); }
    }
}
Auth::$allowed=['offers.view','offers.analytics','tenders.view','tenders.analytics','customers.view'];
$_GET=$input;
$html=(new Controller())->offers();
$assert(str_contains($html,'Müller &amp; Söhne &lt;Test&gt;') && !str_contains($html,'Söhne <Test>'),'Customer text escaped');
$assert(str_contains($html,'Zurück zur Übersicht') && str_contains($html,'Nach Monat') && str_contains($html,'Nach Kunde'),'Report sections');
$_GET=['from'=>'broken'];
$html=(new Controller())->offers();
$assert(http_response_code()===422 && str_contains($html,'role="alert"') && !str_contains($html,'data-analysis-total'),'Invalid input shows no misleading default report');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
foreach (['offers','tenders'] as $kind) { $assert(str_contains($routes,"'/admin/$kind/analysis'") && str_contains($routes,"['$kind.view','$kind.analytics']"),'Explicit route permissions'); }
echo "commercial status analysis tests passed\n";
