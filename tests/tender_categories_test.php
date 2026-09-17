<?php
declare(strict_types=1);
require __DIR__.'/support/commercial_status_analysis_bootstrap.php';
use App\Services\CommercialStatusAnalysisService as Analysis;
use App\Services\TenderCategoryService as Category;
use App\Services\TenderCategoryExportService as Export;
use App\Http\Controller\CommercialStatusAnalysisController as Controller;
use App\Auth\Auth;
$assert=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("UPDATE tenders SET category_code='annual' WHERE id=1;
    UPDATE tenders SET category_code='project' WHERE id IN (2,3);
    INSERT INTO tenders(id,customer_id,status_code,created_at,submission_deadline,category_code) VALUES(5,2,'won','2026-09-10','2026-10-10','spot');
    UPDATE customers SET zip='01234',city='Graz & Umgebung' WHERE id=1;");
$pdo->exec('PRAGMA query_only=ON');
$input=['from'=>'2026-09-01','to'=>'2026-09-30'];
foreach ([''=>5,'annual'=>1,'project'=>2,'spot'=>1,'_none'=>1] as $value=>$expected) {
    $filter=Category::filter($value);
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM tenders t'.($filter['sql']!=='' ? ' WHERE '.$filter['sql'] : ''));
    $stmt->execute($filter['params']);
    $assert((int)$stmt->fetchColumn()===$expected,'List category SQL matches exact category including legacy null');
}
$report=Analysis::report($pdo,'tenders',$input);
$assert($report['total']===4 && array_column($report['categories'],'total')===[1,1,1,1],'One category per tender, unassigned legacy records retained');
$assert($report['categories']['annual']['counts']['won']===1 && $report['categories']['project']['counts']['lost']===1,'Category outcomes');
$assert($report['customers'][1]['categories']==['annual'=>1,'project'=>1] && $report['customers'][1]['zip']==='01234','Customer/category aggregation and address');
foreach (['annual'=>1,'project'=>1,'spot'=>1,'_none'=>1] as $category=>$total) {
    $filtered=Analysis::report($pdo,'tenders',$input+['category_code'=>$category]);
    $assert($filtered['total']===$total && $filtered['categories'][$category]['total']===$total,'Category filters counts');
}
$filtered=Analysis::report($pdo,'tenders',$input+['date_basis'=>'submission_deadline','category_code'=>'project','sales_contact_id'=>'11']);
$assert($filtered['total']===1 && $filtered['counts']['lost']===1,'Date basis, sales and category filters intersect');
$assert(Analysis::report($pdo,'tenders',$input+['category_code'=>'_none','date_basis'=>'submission_deadline'])['missing_date']===1,'Missing dates scoped to category');
foreach ([[], 'bogus', "annual' OR 1=1"] as $invalid) {
    try { Category::validate($invalid); throw new RuntimeException('Invalid write category accepted'); } catch (InvalidArgumentException) {}
    try { Analysis::report($pdo,'tenders',$input+['category_code'=>$invalid]); throw new RuntimeException('Invalid report category accepted'); } catch (InvalidArgumentException) {}
}
$assert(Category::validate('')===null && Category::label(null)==='Ohne Kategorie','Unassigned category supported');
$_GET=$input;
$html=(new Controller())->tenders();
$assert(str_contains($html,'name="category_code"') && str_contains($html,'Jahresausschreibungen') && str_contains($html,'Projektausschreibungen'),'Filter and category tables rendered');
$assert(str_contains($html,'100,0 %') && str_contains($html,'0,0 %'),'Won/lost rates rendered');
foreach ([true,false] as $customers) {
    $path=Export::create($pdo,$input+['category_code'=>'annual'],$customers);
    try {
        $zip=new ZipArchive();$assert($zip->open($path)===true,'Real XLSX');
        $dom=new DOMDocument();$assert($dom->loadXML($zip->getFromName('xl/worksheets/sheet1.xml')),'Valid worksheet');$zip->close();
        $xp=new DOMXPath($dom);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $assert(str_contains($dom->textContent,'Kategorie: Jahresausschreibungen'),'Export filter documented');
        if ($customers) {
            $assert($xp->evaluate('string(//x:c[@r="B6"]/x:is/x:t)')==='01234' && $xp->evaluate('string(//x:c[@r="C6"]/x:is/x:t)')==='Graz & Umgebung','Address text including leading zero');
            $assert($xp->evaluate('string(//x:c[@r="D7"]/x:f)')==='SUM(D6:D6)' && $xp->evaluate('string(//x:c[@r="D7"]/x:v)')==='1','Filtered customer totals');
            $assert($xp->evaluate('string(//x:autoFilter/@ref)')==='A5:H6','Correct filter range');
        } else { $assert(str_contains($dom->textContent,'100,0 %'),'Category rate exported'); }
    } finally { unlink($path); }
}
$path=Export::create($pdo,$input+['category_code'=>'spot'],true);
try {
    $zip=new ZipArchive();$zip->open($path);$dom=new DOMDocument();$dom->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$zip->close();
    $xp=new DOMXPath($dom);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $assert($xp->evaluate('string(//x:c[@r="G5"]/x:is/x:t)')==='Spot-Ausschreibung' && $xp->evaluate('string(//x:c[@r="G6"]/x:v)')==='1','Spot export has its own category column and counts');
} finally { unlink($path); }
foreach (['exportTenderCustomers','exportTenderCategories'] as $method) {
    foreach (['tenders.view','tenders.analytics'] as $denied) {
        Auth::$allowed=array_values(array_diff(['tenders.view','tenders.analytics'],[$denied]));
        try { (new Controller())->$method(); throw new RuntimeException('Unauthorized export'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'Both permissions enforced'); }
    }
    Auth::$allowed=['tenders.view','tenders.analytics']; $_GET=$input;
    $before=glob(sys_get_temp_dir().'/wenzel_xlsx_*');
    ob_start();(new Controller())->$method();$binary=ob_get_clean();
    $assert(str_starts_with($binary,"PK\x03\x04") && glob(sys_get_temp_dir().'/wenzel_xlsx_*')===$before,'Binary download with cleanup');
    $_GET=$input+['category_code'=>'invalid'];
    ob_start();(new Controller())->$method();$error=ob_get_clean();
    $assert(http_response_code()===422 && !str_starts_with($error,'PK'),'Invalid export filters return 422');
}
echo "tender category report/export tests passed\n";
