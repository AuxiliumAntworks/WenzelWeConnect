<?php
declare(strict_types=1);
require __DIR__.'/support/customer_list_bootstrap.php';
use App\Services\{CustomerListService as Listing,CustomerListExportService as Export,SpreadsheetWorkbookService};
$pdo=customerListFixture();
$ids=static fn(array $input,bool $all=false)=>array_column(Listing::data($pdo,$input,$all)['customers'],'id');
mailSame([1,6],$ids(['sales_contact_id'=>'11','created_since'=>'2026-09-09','sort'=>'created_at']),'Stichtag includes midnight and combines with assigned sales contact');
mailSame([4],$ids(['sales_contact_id'=>'0']),'Unassigned customers selectable');
mailSame([5],$ids(['sales_contact_id'=>'13']),'Historical inactive salesperson remains filterable');
mailSame([1],$ids(['sales_contact_id'=>'11','created_since'=>'2026-09-09','tag_ids'=>[1,2]]),'Tag conjunction preserved with new filters');
mailSame([1],$ids(['initial'=>'ä','created_since'=>'2026-09-09']),'Unicode alphabet filter preserved');
mailSame([1],$ids(['q'=>'AB-01','created_since'=>'2026-09-09']),'External customer number search preserved');
mailSame([5],$ids(['status'=>'inactive','created_since'=>'2026-09-09']),'Status combined with date');
mailSame($ids([]),$ids(['revenue_only'=>'1']),'Legacy revenue filter does not exclude customers');
mailSame(6,Listing::data($pdo,[])['pagination']['total'],'Tag and external-number joins do not duplicate companies');
mailCheck(in_array(13,array_column(Listing::data($pdo,[])['salesOptions'],'id'),true),'Assigned inactive contacts included in filter');
foreach(['2026-02-30','09.09.2026','2026-9-9','bad'] as $date){mailThrows(fn()=>Listing::data($pdo,['created_since'=>$date]),'Stichtag');}
mailThrows(fn()=>Listing::data($pdo,['sales_contact_id'=>'11 OR 1=1']),'Kundenbetreuer');
for($i=100;$i<225;$i++){$pdo->exec("INSERT INTO customers(id,name,status,created_at,default_sales_contact_id) VALUES($i,'Firma $i','active','2026-09-09 12:00:00',11)");}
$filter=['q'=>'Firma','sales_contact_id'=>'11','created_since'=>'2026-09-09','per_page'=>100,'page'=>1];
$first=Listing::data($pdo,$filter);$second=Listing::data($pdo,array_replace($filter,['page'=>2]));$all=Listing::data($pdo,$filter,true);
mailSame(100,count($first['customers']),'List is paged');mailSame(25,count($second['customers']),'Second page contains remaining results');
mailSame(array_merge(array_column($first['customers'],'id'),array_column($second['customers'],'id')),array_column($all['customers'],'id'),'Export covers every filtered page in same order');
$path=Export::create($all);
try{
 $zip=new ZipArchive();mailSame(true,$zip->open($path),'Export is real XLSX');
 foreach(['[Content_Types].xml','xl/workbook.xml','xl/styles.xml','xl/worksheets/sheet1.xml'] as $part){$doc=new DOMDocument();mailCheck($doc->loadXML($zip->getFromName($part),LIBXML_NONET),'Valid XML: '.$part);}
 $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');mailCheck(str_contains($sheet,'autoFilter ref="A1:O126"'),'Complete export has header filters');mailCheck(str_contains($sheet,'state="frozen"'),'Header frozen');$zip->close();
 $workbook=(new SpreadsheetWorkbookService())->inspect($path);mailSame(126,count($workbook['rows']),'Workbook can be read back');
}finally{unlink($path);}
$path=Export::create(Listing::data($pdo,['sales_contact_id'=>'11','created_since'=>'2026-09-09'],true));
try{
 $zip=new ZipArchive();$zip->open($path);$doc=new DOMDocument();$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new DOMXPath($doc);$xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
 mailSame(0,$xp->query('//x:f')->length,'Formula-like company names never become formulas');
 $text=$doc->textContent;foreach(['Äpfel & Söhne','Jörg Müller','0001','0100','+43 12345','=HYPERLINK'] as $needle){mailCheck(str_contains($text,$needle),'UTF-8/text data preserved: '.$needle);}
 mailCheck(!str_contains($text,'Umsatz'),'No revenue in export');$zip->close();
}finally{unlink($path);}
$path=Export::create(['customers'=>[]]);
try { $workbook=(new SpreadsheetWorkbookService())->inspect($path);mailSame(1,count($workbook['rows']),'Empty result still exports a valid header-only workbook'); } finally { unlink($path); }
$filterKeys=App\Services\AdminFilterRouteService::routes()['/system/customers'];
foreach(['sales_contact_id','created_since','tag_ids'] as $key){mailCheck(in_array($key,$filterKeys,true),'Filter memory persists '.$key);}
$html=App\Views\CustomerListPaginationRenderer::render($first['pagination'],['tag_ids'=>[1,2],'sales_contact_id'=>'11','created_since'=>'2026-09-09']);
$dom=new DOMDocument();@$dom->loadHTML($html);$xp=new DOMXPath($dom);
mailSame(2,$xp->query('//input[@name="tag_ids[]"]')->length,'Page size changes retain multiple tags');
foreach(['index','export'] as $method){
 foreach(['anonymous'=>401,'denied'=>403] as $mode=>$status){
  $process=proc_open([PHP_BINARY,__DIR__.'/support/user_access_worker.php','App\\Http\\Controller\\CustomerController',$method,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);mailSame(0,proc_close($process),'Access worker '.$error);
  $response=json_decode($out,true,512,JSON_THROW_ON_ERROR);mailSame($status,$response['status'],'List/export permission required');mailSame(0,$response['queries'],'Denied export cannot read companies');
 }
}
echo "customer list export tests passed\n";
