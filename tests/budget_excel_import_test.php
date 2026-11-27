<?php
declare(strict_types=1);
// Nutzerauftrag 23.11.2026: Excel-Import der Budgetvorlage – Leser, Vorzeichen, Hinweise, Fehler und Abweichungen.
// Aufruf: php tests/budget_excel_import_test.php [Pfad zur Original-Vorlage, optional]
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\{BudgetExcelImport,BudgetPlanCalculator};

$failures=0;
$check=static function(bool $ok,string $label) use (&$failures): void { echo ($ok?'OK   ':'FAIL ').$label."\n"; if(!$ok) $failures++; };
$tmp=sys_get_temp_dir().'/budget-import-test-'.bin2hex(random_bytes(4));
mkdir($tmp,0700,true);

/** Baut eine Arbeitsmappe mit den Blättern der Vorlage. $cells: Blatt → Zellbezug → Wert. */
$workbook=static function(string $file,array $sheets,bool $macro=false): string {
    $zip=new ZipArchive();$zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $wb='<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels='<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $i=0;
    foreach ($sheets as $name=>$cells) {
        $i++;
        $wb.='<sheet name="'.htmlspecialchars($name,ENT_XML1).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
        $rels.='<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        $rows=[];
        foreach ($cells as $ref=>$value) { preg_match('/^([A-Z]+)(\d+)$/',$ref,$m); $rows[(int)$m[2]][$ref]=$value; }
        ksort($rows);
        $xml='<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $r=>$rowCells) {
            $xml.='<row r="'.$r.'">';
            foreach ($rowCells as $ref=>$value) {
                $xml.=is_string($value)?'<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($value,ENT_XML1).'</t></is></c>':'<c r="'.$ref.'"><f>X</f><v>'.$value.'</v></c>';
            }
            $xml.='</row>';
        }
        $zip->addFromString('xl/worksheets/sheet'.$i.'.xml',$xml.'</sheetData></worksheet>');
    }
    $zip->addFromString('xl/workbook.xml',$wb.'</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels',$rels.'</Relationships>');
    if ($macro) $zip->addFromString('xl/vbaProject.bin','x');
    $zip->close();
    return $file;
};
$months=['Jän','Feb','Mrz','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];
$revenueSheet=static function(array $extra=[]) use ($months): array {
    $c=['A1'=>'Budget Wirtschaftsjahr','C1'=>2027,'A8'=>'Spalte1','B8'=>'Spalte2','O8'=>'Gesamt'];
    foreach ($months as $i=>$m) $c[chr(ord('C')+$i).'8']=$m;
    $row=9;
    foreach (['Inland','Drittland','EU'] as $region) {
        $c['A'.$row]='Umsatzerlöse '.$region;$row++;
        for ($k=0;$k<10;$k++) { $c['A'.$row]='Kunde:'; $c['O'.$row]=0; $row++; }
        $c['A'.$row]='restliche Kunden '.$region;$row++;
    }
    $c['A'.$row]='Umsatzerlöse Total';
    return $extra+$c;
};
$detailSheet=static function(array $extra=[]) use ($months): array {
    $c=['B1'=>'Budget Wirtschaftsjahr','D1'=>2027,'P8'=>'Gesamt','R8'=>'KST'];
    foreach ($months as $i=>$m) $c[chr(ord('D')+$i).'8']=$m;
    $labels=[9=>'Umsatzerlöse Inland',10=>'Umsatzerlöse Drittland',11=>'Umsatzerlöse EU',12=>'Summe Umsatzerlöse',13=>'Aufwendungen für Subfrächter Inland',14=>'Aufwendungen für Subfrächter Drittland',15=>'Aufwendungen für Subfrächter EU',16=>'CMR Versicherung / Timocom',17=>'Summe Kosten',18=>'DB 1',19=>'Personalaufwand bestehende MitarbeiterIn'];
    foreach ($labels as $r=>$l) { $c['B'.$r]=$l; $c['P'.$r]=0; }
    $c['C37']='DB in %';$c['C38']='Zielvorgabe:';$c['D38']=0.09;
    return $extra+$c;
};

// 1) Befüllte Vorlage: Kunden, restliche Kunden, Aufwendungen mit Minus, deutsche Textzahl, CMR-Wert.
$file=$workbook($tmp.'/filled.xlsx',[
    'Leitfaden'=>['A1'=>'x'],
    '801 02_DetailBudget'=>$detailSheet(['D13'=>-1000.5,'E13'=>-2000,'F13'=>0,'D14'=>-300,'D15'=>'-1.234,50','D16'=>-77,'D19'=>-500]),
    '801 03_Umsatzerlöse'=>$revenueSheet(['A10'=>'Kunde: Alpha GmbH','C10'=>1500.256,'N10'=>12,'B11'=>'Beta AG','D11'=>99,'C20'=>4000,'A22'=>'Kunde: Gamma','C22'=>5,'C44'=>7]),
]);
$r=BudgetExcelImport::parse($file,'801',2027);
$l=$r['lines'];
$check($l['revenue_domestic:1']['label']==='Alpha GmbH' && $l['revenue_domestic:1']['months'][1]===1500.26 && $l['revenue_domestic:1']['months'][12]===12.0,'Kunde aus Spalte A ohne „Kunde:“, Wert gerundet');
$check($l['revenue_domestic:2']['label']==='Beta AG' && $l['revenue_domestic:2']['months'][2]===99.0,'Kunde aus Spalte B');
$check($l['revenue_domestic:3']['label']==='' && $l['revenue_domestic:3']['months']===array_fill(1,12,null),'Leere Platzhalterzeilen bleiben leer');
$check($l['revenue_domestic:0']['months'][1]===4000.0,'restliche Kunden Inland');
$check($l['revenue_third:1']['label']==='Gamma' && $l['revenue_third:1']['months'][1]===5.0,'Drittland Kunde 1');
$check($l['revenue_eu:0']['months'][1]===7.0,'restliche Kunden EU');
$check($l['cost_sub_domestic:0']['months'][1]===1000.5 && $l['cost_sub_domestic:0']['months'][2]===2000.0 && $l['cost_sub_domestic:0']['months'][3]===0.0 && $l['cost_sub_domestic:0']['months'][4]===null,'Aufwendungen Inland umgekehrt, 0 bleibt 0, leer bleibt leer');
$check($l['cost_sub_third:0']['months'][1]===300.0 && $l['cost_sub_eu:0']['months'][1]===1234.5,'Drittland/EU (EU als Textzahl) zugeordnet');
$check($r['errors']===[],'Keine Feldfehler');
$check($r['hints']===['Werte in Zeilen, die in WeConnect nicht erfasst werden, wurden nicht übernommen: CMR Versicherung / Timocom, Personalaufwand bestehende MitarbeiterIn.'],'Hinweis auf nicht übernommene Zeilen, keine Nummer-/Jahreshinweise bei Übereinstimmung: '.json_encode($r['hints'],JSON_UNESCAPED_UNICODE));
$check(BudgetPlanCalculator::totals($l)['db1']['year']===round(1500.26+12+99+4000+5+7-1000.5-2000-300-1234.5,2),'DB 1 aus Importwerten');

// 2) Abweichende Nummer/Jahr = nur Hinweis; positive Aufwendung, ungültiger Wert, mehr als zehn Kunden.
$extra=['D13'=>50,'E13'=>'abc'];
$rev=$revenueSheet(['C20'=>1]);
// zusätzliche Kundenzeile vor „restliche Kunden Inland“ einschieben: Zeile 20 → Kunde, rest nach unten nicht möglich, daher eigenes Blatt
$rev2=['A1'=>'Budget Wirtschaftsjahr','C1'=>2027];foreach ($months as $i=>$m) $rev2[chr(ord('C')+$i).'8']=$m;
$rev2['A9']='Umsatzerlöse Inland';for ($k=0;$k<12;$k++) { $rev2['A'.(10+$k)]='Kunde: K'.($k+1); $rev2['C'.(10+$k)]=$k+1; }
$rev2['A22']='restliche Kunden Inland';$rev2['A23']='Umsatzerlöse Drittland';$rev2['A24']='restliche Kunden Drittland';$rev2['A25']='Umsatzerlöse EU';$rev2['A26']='restliche Kunden EU';
$file=$workbook($tmp.'/hints.xlsx',['801 02_DetailBudget'=>$detailSheet($extra),'801 03_Umsatzerlöse'=>$rev2]);
$r=BudgetExcelImport::parse($file,'1000',2026);
$check(in_array('Laut Blattname gehört die Datei zur Bereichsnummer 801, diese Abteilung hat die Nummer 1000.',$r['hints'],true),'Hinweis Bereichsnummer');
$check(in_array('Die Datei ist für das Wirtschaftsjahr 2027 angelegt, geplant wird hier 2026.',$r['hints'],true),'Hinweis Wirtschaftsjahr');
$check((bool)array_filter($r['hints'],static fn($h)=>str_contains($h,'ohne Minuszeichen') && str_contains($h,'D13')),'Hinweis positive Aufwendung');
$check($r['lines']['cost_sub_domestic:0']['months'][1]===-50.0,'Positive Aufwendung wird negativ übernommen');
$check(isset($r['errors']['cost_sub_domestic:0:2']) && str_contains($r['errors']['cost_sub_domestic:0:2'],'E13') && $r['lines']['cost_sub_domestic:0']['raw'][2]==='abc','Ungültiger Betrag als Feldfehler mit Zelle');
$check($r['lines']['revenue_domestic:10']['label']==='K10' && (bool)array_filter($r['hints'],static fn($h)=>str_contains($h,'Nicht übernommen: K11, K12')),'Mehr als zehn Kunden: Hinweis, Rest nicht übernommen');

// 3) Ablehnung bei fehlenden Blättern/Zeilen, Makros, kaputter Datei.
$expectError=static function(callable $fn,string $needle,string $label) use ($check): void {
    try { $fn(); $check(false,$label.' (keine Ausnahme)'); }
    catch (DomainException $e) { $check(str_contains($e->getMessage(),$needle),$label.': '.$e->getMessage()); }
};
$expectError(fn()=>BudgetExcelImport::parse($workbook($tmp.'/nosheet.xlsx',['801 03_Umsatzerlöse'=>$revenueSheet()]),'801',2027),'02_DetailBudget','Fehlendes Blatt');
$expectError(fn()=>BudgetExcelImport::parse($workbook($tmp.'/norow.xlsx',['801 02_DetailBudget'=>array_diff_key($detailSheet(),['B14'=>1]),'801 03_Umsatzerlöse'=>$revenueSheet()]),'801',2027),'Subfrächter Drittland','Fehlende Aufwandszeile');
$expectError(fn()=>BudgetExcelImport::parse($workbook($tmp.'/macro.xlsx',['801 02_DetailBudget'=>$detailSheet(),'801 03_Umsatzerlöse'=>$revenueSheet()],true),'801',2027),'Makros','Makros abgelehnt');
file_put_contents($tmp.'/broken.xlsx','kein zip');
$expectError(fn()=>BudgetExcelImport::parse($tmp.'/broken.xlsx','801',2027),'keine gültige','Keine Arbeitsmappe');
$expectError(fn()=>BudgetExcelImport::fromUpload(['error'=>UPLOAD_ERR_NO_FILE],'801',2027),'auswählen','Keine Datei gewählt');
$expectError(fn()=>BudgetExcelImport::fromUpload(['error'=>UPLOAD_ERR_OK,'name'=>'budget.xlsm','size'=>10,'tmp_name'=>$file],'801',2027),'.xlsx','Falsche Endung');
$expectError(fn()=>BudgetExcelImport::fromUpload(['error'=>UPLOAD_ERR_OK,'name'=>'budget.xlsx','size'=>10,'tmp_name'=>$file],'801',2027),'hochgeladen','Kein echter Upload');

// 4) Abweichungen für die Vorschau.
$before=BudgetPlanCalculator::emptyLines();
$before['revenue_domestic:1']=['label'=>'Alpha GmbH','months'=>[1=>1500.26]+array_fill(1,12,null)];
$before['cost_sub_eu:0']['months'][1]=10.0;
$after=$before;$after['revenue_domestic:1']['months'][2]=5.0;$after['revenue_domestic:2']['label']='Neu AG';$after['cost_sub_eu:0']['months'][1]=10.004;
$diff=BudgetExcelImport::differences($before,$after);
$check(count($diff)===2,'Zwei abweichende Zeilen (Rundung < 0,005 zählt nicht)');
$check($diff[0]['key']==='revenue_domestic:1' && $diff[0]['months']===[2] && $diff[0]['old_year']===1500.26 && $diff[0]['new_year']===1505.26,'Monatsabweichung mit Jahressummen');
$check($diff[1]['key']==='revenue_domestic:2' && $diff[1]['label_changed'] && $diff[1]['months']===[],'Nur Kundenname geändert');

// 5) Original-Vorlage (optional): leer, nur Hinweise.
$original=$argv[1]??'';
if ($original!=='' && is_file($original)) {
    $r=BudgetExcelImport::parse($original,'801',2027);
    $check($r['errors']===[] && $r['hints']===[] && BudgetExcelImport::differences(BudgetPlanCalculator::emptyLines(),$r['lines'])===[],'Original-Vorlage: leer, keine Hinweise bei 801/2027');
} else {
    echo "SKIP Original-Vorlage nicht angegeben\n";
}

array_map('unlink',glob($tmp.'/*')?:[]);rmdir($tmp);
echo $failures?"\n$failures Prüfung(en) fehlgeschlagen\n":"\nAlle Prüfungen bestanden\n";
exit($failures?1:0);
