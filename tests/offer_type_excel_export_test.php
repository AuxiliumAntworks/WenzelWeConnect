<?php
declare(strict_types=1);
require __DIR__.'/support/offer_type_statistics_bootstrap.php';
use App\Services\OfferTypeStatisticsService as Statistics;
use App\Services\OfferTypeExcelExportService as Export;
use App\Services\SpreadsheetWorkbookService;
use App\Http\Controller\OfferTypeStatisticsController;
use App\Auth\Auth;
$assert = static function(bool $value,string $message): void { if (!$value) { throw new RuntimeException($message); } };
$open = static function(string $path) use ($assert): array {
    $zip=new ZipArchive(); $assert($zip->open($path)===true,'Real XLSX ZIP');
    for ($i=0;$i<$zip->numFiles;++$i) {
        $xml=$zip->getFromIndex($i); $dom=new DOMDocument();
        $assert($dom->loadXML($xml,LIBXML_NONET),'Valid XML part '.$zip->getNameIndex($i));
    }
    $doc=new DOMDocument();$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'),LIBXML_NONET);
    $xp=new DOMXPath($doc);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $zip->close();return [$doc,$xp];
};
$input=['from'=>'2026-01-01','to'=>'2026-03-31'];
$options=Statistics::options($pdo);
$path=Export::customers($pdo,$input,$options);
try {
    [$doc,$xp]=$open($path);
    $assert($xp->evaluate('string(//x:c[@r="D9"]/x:v)')==='10','Customer unique total cached');
    $assert($xp->evaluate('string(//x:c[@r="D9"]/x:f)')==='SUM(D6:D8)','Total uses Excel SUM');
    $assert($xp->evaluate('string(//x:c[@r="E9"]/x:v)')==='3','Spot total reconciles');
    $assert($xp->evaluate('string(//x:c[@r="D6"]/@t)')==='' && $xp->evaluate('string(//x:c[@r="D6"]/x:v)')==='3','Counts are numeric cells');
    $assert($xp->evaluate('string(//x:autoFilter/@ref)')==='A5:I8','Filter excludes footer');
    $assert($xp->evaluate('string(//x:c[@r="B5"]/x:is/x:t)')==='PLZ' && $xp->evaluate('string(//x:c[@r="C5"]/x:is/x:t)')==='Ort','Customer address headers');
    $assert($xp->evaluate('string(//x:c[@r="B8"]/x:is/x:t)')==='01234' && $xp->evaluate('string(//x:c[@r="C8"]/x:is/x:t)')==='Graz & Umgebung','Customer address and leading zero preserved');
    $assert($xp->evaluate('string(//x:c[@r="B7"]/x:is/x:t)')==='' && $xp->evaluate('string(//x:c[@r="C7"]/x:is/x:t)')==='','Missing customer address stays empty');
    $assert($xp->evaluate('string(//x:pane/@ySplit)')==='5','Headers frozen');
    $assert(str_contains($doc->textContent,'2026-01-01 – 2026-03-31') && str_contains($doc->textContent,'Müller & Söhne <Test>'),'Dates and customer text preserved');
    $assert(count((new SpreadsheetWorkbookService())->inspect($path)['rows'])===9,'Workbook read back by existing reader');
} finally { unlink($path); }
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("UPDATE offers SET offer_number='0001',title='=HYPERLINK(\"https://invalid.test\",\"test\")' WHERE id=1;
    UPDATE customers SET name='=1+1 & <Firma>' WHERE id=1;");
$insert=$pdo->prepare("INSERT INTO offers(id,customer_id,created_by,status,offer_date,offer_number,title) VALUES(?,1,1,'accepted',? ,?,'Zusatzangebot')");
$block=$pdo->prepare("INSERT INTO offer_block_instances(id,offer_id,block_code,is_enabled) VALUES(?,?,'sea.freight',1)");
for ($i=400;$i<455;++$i) { $insert->execute([$i,'2026-07-01','SEE-'.$i]);$block->execute([$i,$i]); }
$insert->execute([500,'2026-04-01','GAP-500']);$block->execute([500,500]);
$pdo->exec('PRAGMA query_only=ON');
$selection=Statistics::selection(['period'=>'quarters','from'=>'2026-01-01','quarters'=>[1,3],'created_by'=>['1','2'],'customer_id'=>'1']);
$path=Export::offers($pdo,$selection,['category'=>'sea_freight','metric'=>'total','page'=>2],Statistics::options($pdo));
try {
    [$doc,$xp]=$open($path);
    $assert($xp->query('//x:sheetData/x:row')->length===62,'All 57 offers exported despite page 2');
    $assert($xp->evaluate('string(//x:c[@r="D6"]/x:is/x:t)')==='01234' && $xp->evaluate('string(//x:c[@r="E6"]/x:is/x:t)')==='Graz & Umgebung','Offer customer address preserves text');
    $assert($xp->query('//x:f')->length===0,'User formula-like text never becomes an Excel formula');
    $assert(str_contains($doc->textContent,'=HYPERLINK') && str_contains($doc->textContent,'=1+1 & <Firma>'),'Formula-like names and titles preserved as literal text');
    $assert(str_contains($doc->textContent,'0001') && !str_contains($doc->textContent,'GAP-500'),'Leading-zero offer number preserved, Q2 excluded');
    $assert(str_contains($doc->textContent,'Q1 + Q3 / 2026') && str_contains($doc->textContent,'Max <Test>') && str_contains($doc->textContent,'Eva'),'Quarter and creator selections documented');
    $assert($xp->evaluate('string(//x:c[@r="F6"]/@s)')==='3' && $xp->evaluate('string(//x:c[@r="F6"]/@t)')==='','Dates have numeric Excel date format');
    $date=(new DateTimeImmutable('1899-12-30'))->modify('+'.(int)$xp->evaluate('string(//x:c[@r="F6"]/x:v)').' days');
    $assert($date->format('Y-m-d')==='2026-07-01','Date serial value correct');
    $assert($xp->evaluate('string(//x:c[@r="G5"]/x:is/x:t)')==='Gültig bis' && $xp->evaluate('string(//x:c[@r="G62"]/@s)')==='3','Validity heading and Excel date type');
    $validDate=(new DateTimeImmutable('1899-12-30'))->modify('+'.(int)$xp->evaluate('string(//x:c[@r="G62"]/x:v)').' days');
    $assert($validDate->format('Y-m-d')==='2026-12-31' && $xp->evaluate('string(//x:c[@r="G6"]/x:is/x:t)')==='','Validity date and blank missing dates');
    $assert($xp->evaluate('string(//x:autoFilter/@ref)')==='A5:K62','Full list filter range');
} finally { unlink($path); }
$path=Export::offers($pdo,Statistics::selection($input+['created_by'=>['2']]),['category'=>'sea_freight'],Statistics::options($pdo));
try { [$doc,$xp]=$open($path);$assert($xp->query('//x:sheetData/x:row')->length===5,'No unrelated records exported when empty'); } finally { unlink($path); }
$path=Export::customers($pdo,Statistics::selection(['from'=>'2020-01-01','to'=>'2020-01-31']),$options);
try { [$doc,$xp]=$open($path);$assert($xp->evaluate('string(//x:c[@r="D6"]/x:v)')==='0' && $xp->query('//x:f')->length===0,'Empty table includes safe zero totals'); } finally { unlink($path); }
// Controllers return binary workbooks and remove every temporary export file.
foreach (['exportCustomers','exportOffers'] as $method) {
    foreach (['offers.view','offers.analytics'] as $denied) {
        Auth::$allowed=array_values(array_diff(['offers.view','offers.analytics'],[$denied]));
        try { (new OfferTypeStatisticsController())->$method();throw new RuntimeException('Unauthorized export'); } catch (RuntimeException $e) { $assert($e->getCode()===403,'Both permissions on export'); }
    }
    Auth::$allowed=['offers.view','offers.analytics'];
    $_GET=$selection+['category'=>'sea_freight','metric'=>'total','page'=>'2'];
    $before=glob(sys_get_temp_dir().'/wenzel_xlsx_*');
    ob_start();(new OfferTypeStatisticsController())->$method();$binary=ob_get_clean();
    $assert(str_starts_with($binary,"PK\x03\x04"),'Controller sends XLSX without HTML');
    $assert(glob(sys_get_temp_dir().'/wenzel_xlsx_*')===$before,'Temporary workbook removed after response');
    $_GET=['created_by'=>['999']];
    ob_start();(new OfferTypeStatisticsController())->$method();$error=ob_get_clean();
    $assert(http_response_code()===422 && !str_starts_with($error,'PK'),'Invalid filter not exported as unfiltered workbook');
}
$_GET=$input;
$html=(new OfferTypeStatisticsController())->index();
$assert(str_contains($html,'/system/offers/statistik/kunden.xlsx?'),'Customer download link');
$_GET=$input+['category'=>'sea_freight'];
$html=(new OfferTypeStatisticsController())->offers();
$assert(str_contains($html,'/system/offers/statistik/angebote.xlsx?') && str_contains($html,'Excel exportieren (alle Treffer)'),'Detail download link');
$routes=file_get_contents(__DIR__.'/../app/Http/routes.php');
foreach (['kunden.xlsx'=>'exportCustomers','angebote.xlsx'=>'exportOffers'] as $path=>$method) {
    $assert(str_contains($routes,"'/system/offers/statistik/$path', [\\App\\Http\\Controller\\OfferTypeStatisticsController::class, '$method'], ['offers.view','offers.analytics']"),'Explicit export route permissions');
}
echo "offer type excel export tests passed\n";
