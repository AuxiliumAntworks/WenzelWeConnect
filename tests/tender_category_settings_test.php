<?php
declare(strict_types=1);
require __DIR__.'/support/commercial_status_analysis_bootstrap.php';
use App\Services\TenderCategoryService as Categories;
use App\Services\CommercialStatusAnalysisService as Analysis;
use App\Services\TenderCategoryExportService as Export;
use App\Http\Controller\TenderCategorySettingsController as Controller;
use App\Auth\Auth;
$csrfCalls=0;$csrfAllowed=true;
function csrf_check(): void { global $csrfCalls,$csrfAllowed; ++$csrfCalls; if (!$csrfAllowed) throw new RuntimeException('Invalid CSRF',419); }
$assert=static function(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); };
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec('CREATE TABLE tender_categories(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
$insert=$pdo->prepare('INSERT INTO tender_categories VALUES(?,?,?,1)');
foreach (Categories::CATEGORIES as $code=>$name) { $insert->execute([$code,$name,100]); }
$custom=Categories::save($pdo,['name'=>'Sonderprojekt & <Express>','sort_order'=>'5','is_active'=>'1']);
$assert(str_starts_with($custom,'category_') && array_key_first(Categories::labels($pdo))===$custom,'New categories use stable keys and chosen order');
Categories::save($pdo,['code'=>'annual','name'=>'Jahresverträge','sort_order'=>'10','is_active'=>'1']);
$pdo->prepare('UPDATE tenders SET category_code=? WHERE id=1')->execute([$custom]);
$pdo->exec("UPDATE tenders SET category_code='annual' WHERE id=2");
$input=['from'=>'2026-09-01','to'=>'2026-09-30'];
$report=Analysis::report($pdo,'tenders',$input);
$assert($report['categories'][$custom]['total']===1 && $report['categories']['annual']['label']==='Jahresverträge','Custom and renamed categories used by analysis');
Categories::save($pdo,['code'=>$custom,'name'=>'Express','sort_order'=>'5','is_active'=>'0']);
$assert(!isset(Categories::options(null,$pdo)[$custom]) && str_contains(Categories::options($custom,$pdo)[$custom],'inaktiv'),'Inactive category absent for new assignments and visible on existing record');
$assert(Categories::assignment($custom,$custom,$pdo)===$custom,'Existing inactive assignment preserved');
try { Categories::assignment($custom,null,$pdo);throw new RuntimeException('Inactive assignment accepted'); } catch (InvalidArgumentException) {}
$report=Analysis::report($pdo,'tenders',$input+['category_code'=>$custom]);
$assert($report['total']===1 && $report['categories'][$custom]['label']==='Express','Inactive custom category remains filterable');
$filter=Categories::filter('_none');$stmt=$pdo->prepare('SELECT COUNT(*) FROM tenders t WHERE '.$filter['sql']);$stmt->execute($filter['params']);
$assert((int)$stmt->fetchColumn()===2,'Inactive custom categories never counted as unassigned');
$path=Export::create($pdo,$input+['category_code'=>$custom],true);
try {
    $zip=new ZipArchive();$zip->open($path);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
    $assert(str_contains($xml,'Express') && str_contains($xml,'A5:I6'),'Dynamic Excel columns and filter width');
} finally { unlink($path); }
foreach ([['name'=>''],['name'=>[]],['name'=>str_repeat('x',161)],['sort_order'=>'-1'],['is_active'=>'invalid'],['code'=>'unknown'],['name'=>'Jahresverträge']] as $bad) {
    $before=$pdo->query('SELECT * FROM tender_categories ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
    try { Categories::save($pdo,array_replace(['name'=>'New','sort_order'=>'100','is_active'=>'1'],$bad));throw new RuntimeException('Invalid catalog input accepted'); } catch (InvalidArgumentException) {}
    $assert($before===$pdo->query('SELECT * FROM tender_categories ORDER BY code')->fetchAll(PDO::FETCH_ASSOC),'Invalid category edit cannot mutate data');
}
Auth::$allowed=['tenders.view','offers.templates','tenders.edit'];$_SERVER['REQUEST_METHOD']='GET';$_GET=[];
$html=(new Controller())->index();
$assert(str_contains($html,'Ausschreibungskategorien') && str_contains($html,'Neue Kategorie') && str_contains($html,'name="_csrf"'),'Settings form and CSRF tokens');
$renderView = static function(array $rows, bool $installed, bool $canEdit, array $input = []): string {
    $error = '';
    ob_start();
    require __DIR__.'/../app/Views/settings/tender-categories.php';
    return (string)ob_get_clean();
};
$emptyHtml = $renderView([], true, true);
$assert(str_contains($emptyHtml, 'Noch keine Kategorien vorhanden.') && substr_count($emptyHtml, '<form ') === 1, 'Empty catalog has separate creation form');
foreach ([[true, false], [false, true]] as [$installed, $canEdit]) {
    $lockedHtml = $renderView([['code'=>'annual','name'=>'Annual','sort_order'=>10,'is_active'=>1]], $installed, $canEdit);
    $dom = new DOMDocument(); @$dom->loadHTML($lockedHtml);
    $xpath = new DOMXPath($dom);
    $assert($xpath->query('//tbody//input[not(@type="hidden") and not(@disabled)] | //tbody//button[not(@disabled)]')->length === 0, 'Catalog controls disabled without edit rights or migration');
    $assert($xpath->query('//fieldset[@disabled]')->length === 1, 'Creation disabled with catalog');
}
$invalidHtml = $renderView([['code'=>'annual','name'=>'Annual','sort_order'=>10,'is_active'=>1]], true, true, ['code'=>'annual','name'=>'<Invalid>','sort_order'=>'-1']);
$assert(str_contains($invalidHtml, 'value="&lt;Invalid&gt;"') && str_contains($invalidHtml, 'value="-1"'), 'Validation preserves escaped row input');
$newHtml = $renderView([], true, true, ['name'=>'<New>','sort_order'=>'7']);
$assert(str_contains($newHtml, 'value="&lt;New&gt;"') && !str_contains($newHtml, ' checked'), 'New category preserves invalid input and unchecked state');
$_SERVER['REQUEST_METHOD']='POST';$_POST=['code'=>'annual','name'=>'','sort_order'=>'10'];
$html=(new Controller())->index();$assert(http_response_code()===422 && $csrfCalls===1 && str_contains($html,'role="alert"'),'Invalid POST renders validation');
$csrfAllowed=false;
try { (new Controller())->index();throw new RuntimeException('CSRF ignored'); } catch (RuntimeException $error) { $assert($error->getCode()===419,'CSRF enforced'); }
foreach (['tenders.view','offers.templates','tenders.edit'] as $denied) {
    Auth::$allowed=array_values(array_diff(['tenders.view','offers.templates','tenders.edit'],[$denied]));
    try { (new Controller())->index();throw new RuntimeException('Unauthorized settings write'); } catch (RuntimeException $error) { $assert($error->getCode()===403,'Settings permission '.$denied); }
}
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
$assert(str_contains($routes,"'/system/settings/tender-categories', [\\App\\Http\\Controller\\TenderCategorySettingsController::class, 'index'], ['tenders.view','tenders.edit','offers.templates']"),'Explicit settings write route');
echo "tender category settings tests passed\n";
