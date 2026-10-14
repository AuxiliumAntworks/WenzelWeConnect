<?php
declare(strict_types=1);
require __DIR__.'/excel_comparison_test.php';
$files=[];
function numericCell(string $ref, string $value, string $formula=''): string {
    return '<c r="'.$ref.'">'.($formula !== '' ? '<f>'.htmlspecialchars($formula, ENT_XML1).'</f>' : '').'<v>'.$value.'</v></c>';
}
try {
    $service=new App\Services\ExcelComparisonService();
    $old=workbook(['Versicherungsprämien'=>numericCell('C12','155.7').numericCell('B14','142.11').numericCell('C14','284.21')]);
    $new=workbook(['Versicherungsprämien'=>numericCell('C12','155.80000000000001').numericCell('B14','142.11000000000001').numericCell('C14','284.20999999999998').txt('C24','ss')]);
    if ($dir=getenv('EXCEL_PRECISION_QA')) { if(!is_dir($dir))mkdir($dir,0770,true);copy($old,$dir.'/alt.xlsx');copy($new,$dir.'/neu.xlsx'); }
    $report=$service->compare($old,$new);
    check(array_column($report['changes'],'cell')===['C12','C24'],'Screenshot regression: B14/C14 must not be false differences');
    check($report['changes'][0]['old']==='Zahl: 155,7' && $report['changes'][0]['new']==='Zahl: 155,8','Actual C12 difference with readable decimal comma');
    foreach ([['142.11','142.11000000000001'],['284.21','284.20999999999998'],['-284.21','-284.20999999999998'],['1','0.99999999999999989'],['0.00000014211','1.4211000000000001E-7'],['1000000000000000000000000000000','9.999999999999999E29'],['0','-0.000000E30']] as [$a,$b]) {
        check($service->compare(workbook(['A'=>numericCell('A1',$a)]),workbook(['A'=>numericCell('A1',$b)]))['changes']===[],'Excel precision equivalence: '.$a.' / '.$b);
    }
    foreach ([['1.23456','1.23457'],['1.00000000000001','1.00000000000002'],['1E-30','2E-30'],['123456789012345','123456789012346']] as [$a,$b]) {
        check(count($service->compare(workbook(['A'=>numericCell('A1',$a)]),workbook(['A'=>numericCell('A1',$b)]))['changes'])===1,'Meaningful precision retained: '.$a.' / '.$b);
    }
    check(count($service->compare(workbook(['A'=>txt('A1','142.11')]),workbook(['A'=>txt('A1','142.11000000000001')]))['changes'])===1,'High precision text stays exact');
    check($service->compare(workbook(['A'=>numericCell('A1','142.11','1+1')]),workbook(['A'=>numericCell('A1','142.11000000000001','1+1')]))['changes']===[],'Cached formula number uses same precision');
    check(count($service->compare(workbook(['A'=>numericCell('A1','142.11','1+1')]),workbook(['A'=>numericCell('A1','142.11000000000001','2+0')]))['changes'])===1,'Formula change remains visible');
    $export=App\Services\TabularXlsxExportService::create('Vergleich','Vergleich',[],['Blatt','Zelle','Unterschied','Alt','Neu'],[25,20,23,65,65],array_map('array_values',$report['changes']));$files[]=$export;
    $zip=new ZipArchive();$zip->open($export);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
    check(str_contains($xml,'Zahl: 155,8')&&!str_contains($xml,'000000000001')&&!str_contains($xml,'B14')&&!str_contains($xml,'C14'),'Export agrees with preview');
    echo "Excel numeric precision: screenshot case, small/large/negative values, 15 significant digits, exact text, formulas and export passed.\n";
} finally { foreach($files as $file)unlink($file); }
