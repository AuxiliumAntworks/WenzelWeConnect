<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Services/ExcelComparisonService.php';
require_once dirname(__DIR__).'/app/Services/TabularXlsxExportService.php';
use App\Services\ExcelComparisonService;
use App\Services\TabularXlsxExportService;
function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function workbook(array $sheets, array $extra = [], bool $date1904 = false): string {
    $file = tempnam(sys_get_temp_dir(), 'compare_test_'); $zip = new ZipArchive(); $zip->open($file, ZipArchive::OVERWRITE);
    $book = '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr date1904="'.(int)$date1904.'"/><sheets>';
    $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $i = 0;
    foreach ($sheets as $name => $cells) {
        ++$i; $book .= '<sheet name="'.htmlspecialchars((string)$name, ENT_QUOTES | ENT_XML1).'" sheetId="'.$i.'" r:id="s'.$i.'"/>';
        $rels .= '<Relationship Id="s'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/unusual'.$i.'.xml"/>';
        $zip->addFromString('xl/worksheets/unusual'.$i.'.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">'.$cells.'</row></sheetData></worksheet>');
    }
    if (isset($extra['xl/sharedStrings.xml'])) { $rels .= '<Relationship Id="ss" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'; }
    $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('xl/workbook.xml', $book.'</sheets></workbook>'); $zip->addFromString('xl/_rels/workbook.xml.rels', $rels.'</Relationships>');
    foreach ($extra as $name => $xml) { $zip->addFromString($name, $xml); }
    $zip->close(); $GLOBALS['files'][] = $file; return $file;
}
function txt(string $ref, string $value): string { return '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1).'</t></is></c>'; }
function reject(ExcelComparisonService $s, string $bad, string $good, string $label): void {
    try { $s->compare($bad, $good); } catch (InvalidArgumentException) { return; } throw new RuntimeException('Not rejected: '.$label);
}
$files = [];
try {
    $s = new ExcelComparisonService();
    $a = workbook(['Daten'=>txt('A1','Alt').'<c r="B2"><v>1.00</v></c><c r="C3"><f>SUM(B2,1)</f><v>2</v></c>'.txt('D4','Weg'), 'Entfernt'=>'', 'Bleibt'=>'']);
    $b = workbook(['Bleibt'=>'', 'Daten'=>txt('A1','Neu').'<c r="B2"><v>1E0</v></c><c r="C3"><f>B2+1</f><v>2</v></c>'.txt('E5','Neu'), 'Zusatz'=>txt('Z9','Zusätzlich')]);
    $r = $s->compare($a,$b);
    check($r['counts'] === ['added'=>2,'removed'=>1,'changed'=>2,'sheets_added'=>1,'sheets_removed'=>1], 'Counts and sheets');
    check(count($r['changes'])===7, 'Complete changes');
    check($r['changes'][0]['cell']==='A1' && $r['changes'][1]['cell']==='C3', 'Position sorting and numeric equivalence');
    check(str_contains($r['changes'][1]['old'], '=SUM(B2,1)'), 'Formula visible');
    check($s->compare($a,$a)['changes']===[], 'Identical');
    $c = workbook(['Daten'=>'<c r="A1" t="s"><v>0</v></c>'], ['xl/sharedStrings.xml'=>'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><r><t>Text</t></r><r><t> mit Leerzeichen </t></r><rPh><t>Ignored phonetics</t></rPh></si></sst>']);
    $d = workbook(['Daten'=>txt('A1','Text mit Leerzeichen ').'<c r="XFD1048576" s="1"/>']);
    check($s->compare($c,$d)['changes']===[], 'Shared vs rich inline strings, whitespace and blank sparse cell');
    check(count($s->compare($d,workbook(['Daten'=>txt('A1','Text mit Leerzeichen')]))['changes'])===1, 'Whitespace detected');
    check(count($s->compare(workbook(['Daten'=>'<c r="A1"><v>1</v></c>']),workbook(['Daten'=>txt('A1','1')]))['changes'])===1, 'Number vs text');
    $f = workbook(['Daten'=>'<c r="A1"><f t="shared" si="0" ref="A1:A2">B1+$C$1+"A1"</f><v>2</v></c><c r="A2"><f t="shared" si="0"/><v>3</v></c>']);
    $g = workbook(['Daten'=>'<c r="A1"><f>B1+$C$1+"A1"</f><v>2</v></c><c r="A2"><f>B2+$C$1+"A1"</f><v>3</v></c>']);
    check($s->compare($f,$g)['changes']===[], 'Shared formulas normalized preserving absolutes and string constants');
    check(count($s->compare(workbook(['A'=>'']),workbook(['A'=>''],[],true))['changes'])===1, 'Date system change');
    check($s->compare(workbook(['A'=>txt('A1','_x0041_')]),workbook(['A'=>txt('A1','A')]))['changes']===[], 'Excel text escape');
    check($s->compare(workbook(['A'=>txt('A1','_xD83D__xDE00_')]),workbook(['A'=>txt('A1','😀')]))['changes']===[], 'Surrogate text escape');
    reject($s,workbook(['A'=>txt('A1',str_repeat('x',32767)).txt('A2',str_repeat('x',32767))]),workbook(['A'=>'']),'unexportable long report cell');
    foreach (['../escape'=>'x','xl/vbaProject.bin'=>'x','xl/embeddings/object.bin'=>'x','xl/workbook.xml'=>'<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>', 'xl/worksheets/unusual1.xml'=>'<broken>'] as $name=>$xml) { reject($s,workbook(['A'=>''],[$name=>$xml]),$a,$name); }
    reject($s,workbook(['A'=>'<c r="A1" t="s"><v>8</v></c>']),$a,'missing shared string');
    reject($s,workbook(['A'=>txt('A1','a').txt('A1','b')]),$a,'duplicate cell');
    reject($s,workbook(['A'=>'<c r="XFE1"><v>1</v></c>']),$a,'column boundary');
    reject($s,workbook(['A'=>''],['padding'=>str_repeat('a',8*1024*1024+1)]),$a,'zip expansion');
    reject($s,workbook(['A'=>''],['xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="s1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="https://example.com/a" TargetMode="External"/></Relationships>']),$a,'external sheet');
    $cells=''; for($i=1;$i<=50001;$i++) { $cells.='<c r="A'.$i.'"><v>1</v></c>'; }
    reject($s,workbook(['A'=>$cells]),$a,'cell limit');
    try { $s->uploads(['error'=>UPLOAD_ERR_NO_FILE], []); throw new RuntimeException('Missing upload accepted'); } catch (InvalidArgumentException) {}
    try { $s->uploads(['error'=>0,'name'=>'a.xlsx','tmp_name'=>$a], ['error'=>0,'name'=>'b.xlsx','tmp_name'=>$b]); throw new RuntimeException('Local path accepted as upload'); } catch (InvalidArgumentException) {}
    $export = TabularXlsxExportService::create('Bericht','Vergleich',[],['Blatt','Zelle','Art','Alt','Neu'],[20,15,20,60,60],[['=HYPERLINK("bad")','A1','Geändert','<script>alert(1)</script>','=1+1']]); $files[]=$export;
    $zip=new ZipArchive();$zip->open($export);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
    check(!str_contains($xml,'<f>') && str_contains($xml,'&lt;script&gt;'), 'Export formula and markup injection neutralized');
    echo "Excel comparison: Functional, hostile-input and export checks passed.\n";
} finally { foreach ($files as $file) { unlink($file); } }
