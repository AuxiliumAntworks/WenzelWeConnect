<?php
declare(strict_types=1);
namespace App\Services;

use DOMDocument;
use DOMElement;
use DomainException;
use ZipArchive;

/**
 * Excel-Import der Budgetvorlage (Nutzerauftrag 23.11.2026, Entscheidungen 2a–8):
 * liest aus der Vorlage „VORLAGE Budget_…“ (.xlsx) die Kundenzeilen und Monatswerte aus dem Blatt „… 03_Umsatzerlöse“
 * und die Aufwendungen für Subfrächter aus „… 02_DetailBudget“. Aufwendungen stehen in der Vorlage mit Minuszeichen
 * und werden umgekehrt, weil WeConnect sie positiv erfasst. Abweichende Bereichsnummer oder abweichendes Jahr führen
 * nicht zur Ablehnung, sondern nur zu einem Hinweis. Ohne Datenbankzugriff; gespeichert wird erst über die normale
 * Erfassung („Speichern“). Werte werden aus den in der Datei gespeicherten Zellwerten gelesen (keine Formelauswertung).
 */
final class BudgetExcelImport
{
    public const MAX_FILE_SIZE = 10 * 1024 * 1024;
    private const MAX_UNCOMPRESSED_SIZE = 60 * 1024 * 1024;
    private const MAX_ENTRIES = 2000;
    private const REVENUE_SHEET = '03_umsatzerlöse';
    private const DETAIL_SHEET = '02_detailbudget';
    /** @var array<string,int> erkannte Monatsköpfe (erste Buchstaben, klein) */
    private const MONTH_HEADS = ['jän'=>1,'jan'=>1,'feb'=>2,'mrz'=>3,'mär'=>3,'mar'=>3,'apr'=>4,'mai'=>5,'jun'=>6,'jul'=>7,'aug'=>8,'sep'=>9,'okt'=>10,'nov'=>11,'dez'=>12];

    /**
     * Prüft den Upload und liest ihn ein. Die hochgeladene Datei wird nicht gespeichert.
     * @param array<string,mixed> $file Eintrag aus $_FILES
     * @return array{lines:array,errors:array<string,string>,hints:list<string>,filename:string,sha256:string}
     */
    public static function fromUpload(array $file,string $departmentNumber,int $year): array
    {
        $error=(int)($file['error']??UPLOAD_ERR_NO_FILE);
        if ($error===UPLOAD_ERR_NO_FILE) throw new DomainException('Bitte eine Excel-Datei (.xlsx) auswählen.');
        if ($error===UPLOAD_ERR_INI_SIZE || $error===UPLOAD_ERR_FORM_SIZE) throw new DomainException('Die Datei ist zu groß (höchstens 10 MB).');
        if ($error!==UPLOAD_ERR_OK) throw new DomainException('Die Datei konnte nicht hochgeladen werden. Bitte erneut versuchen.');
        $name=self::safeFilename((string)($file['name']??''));
        if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='xlsx') throw new DomainException('Bitte eine Excel-Datei im Format .xlsx hochladen.');
        $size=(int)($file['size']??0);
        if ($size<1 || $size>self::MAX_FILE_SIZE) throw new DomainException('Die Datei muss zwischen 1 Byte und 10 MB groß sein.');
        $tmp=(string)($file['tmp_name']??'');
        if ($tmp==='' || !is_uploaded_file($tmp)) throw new DomainException('Die Datei konnte nicht hochgeladen werden. Bitte erneut versuchen.');
        return self::parse($tmp,$departmentNumber,$year)+['filename'=>$name,'sha256'=>(string)hash_file('sha256',$tmp)];
    }

    /**
     * @return array{lines:array,errors:array<string,string>,hints:list<string>}
     *   lines wie BudgetPlanCalculator::emptyLines(); errors je Feld ("code:slot:m" / "code:slot:label"); hints = Hinweise
     */
    public static function parse(string $path,string $departmentNumber,int $year): array
    {
        $zip=self::open($path);
        try {
            $sheets=self::sheets($zip);
            $shared=self::sharedStrings($zip);
            $hints=[];
            $revenueSheet=self::pickSheet($sheets,self::REVENUE_SHEET,'03_Umsatzerlöse',$departmentNumber,$hints);
            $detailSheet=self::pickSheet($sheets,self::DETAIL_SHEET,'02_DetailBudget',$departmentNumber,$hints);
            $revenue=self::grid($zip,$revenueSheet['path'],$shared);
            $detail=self::grid($zip,$detailSheet['path'],$shared);
        } finally {
            $zip->close();
        }
        $lines=BudgetPlanCalculator::emptyLines();$errors=[];
        self::readRevenues($revenue,$revenueSheet['name'],$lines,$errors,$hints);
        self::readCosts($detail,$detailSheet['name'],$lines,$errors,$hints);
        self::checkOrigin($revenueSheet['name'],[$revenue,$detail],$departmentNumber,$year,$hints);
        return ['lines'=>$lines,'errors'=>$errors,'hints'=>array_values(array_unique($hints))];
    }

    /**
     * Abweichungen zwischen bisheriger Erfassung und Import für die Vorschau, in Erfassungsreihenfolge.
     * @return list<array{key:string,area:string,position:string,old_label:string,new_label:string,label_changed:bool,months:list<int>,old_year:float,new_year:float}>
     */
    public static function differences(array $before,array $after): array
    {
        $rows=[];
        foreach (BudgetPositionCatalog::lineKeys() as $key) {
            [$code,$slot]=explode(':',$key);$slot=(int)$slot;
            $old=$before[$key]??['label'=>'','months'=>array_fill(1,12,null)];
            $new=$after[$key]??['label'=>'','months'=>array_fill(1,12,null)];
            $months=[];
            for ($m=1;$m<=12;$m++) {
                $a=$old['months'][$m]??null;$b=$new['months'][$m]??null;
                if (($a===null)!==($b===null) || ($a!==null && abs((float)$a-(float)$b)>=0.005)) $months[]=$m;
            }
            $labelChanged=(string)($old['label']??'')!==(string)($new['label']??'');
            if (!$months && !$labelChanged) continue;
            if (BudgetPositionCatalog::isRevenue($code)) {
                $area=BudgetPositionCatalog::REVENUES[$code]['label'];
                $position=$slot===0?BudgetPositionCatalog::REVENUES[$code]['rest']:'Kunde '.$slot;
            } else {
                $area='Aufwendungen';
                $position=BudgetPositionCatalog::COSTS[$code]['label'];
            }
            $sum=static fn(array $line): float=>round(array_sum(array_map('floatval',array_filter($line['months'],static fn($v)=>$v!==null))),2);
            $rows[]=['key'=>$key,'area'=>$area,'position'=>$position,'old_label'=>(string)($old['label']??''),'new_label'=>(string)($new['label']??''),
                'label_changed'=>$labelChanged,'months'=>$months,'old_year'=>$sum($old),'new_year'=>$sum($new)];
        }
        return $rows;
    }

    private static function readRevenues(array $grid,string $sheet,array &$lines,array &$errors,array &$hints): void
    {
        [$headerRow,$monthCols]=self::monthColumns($grid,$sheet);
        $labelCols=static fn(int $col): bool=>$col<min($monthCols);
        $rows=self::labelledRows($grid,$headerRow,$labelCols);
        foreach (BudgetPositionCatalog::REVENUES as $code=>$position) {
            $start=self::findRow($rows,$position['label']);
            $rest=self::findRow($rows,$position['rest'],$start??0);
            if ($start===null || $rest===null || $rest<=$start) {
                throw new DomainException('Im Blatt „'.$sheet.'“ fehlen die Zeilen „'.$position['label'].'“ bzw. „'.$position['rest'].'“. Bitte die Budgetvorlage verwenden.');
            }
            $slot=0;$skipped=[];
            foreach ($rows as $rowNumber=>$row) {
                if ($rowNumber<=$start || $rowNumber>=$rest) continue;
                $label=self::customerLabel($row['texts']);
                $hasValue=false;foreach ($monthCols as $col) if (($grid[$rowNumber][$col]??null)!==null) { $hasValue=true; break; }
                if ($label==='' && !$hasValue) continue;
                if ($slot>=BudgetPositionCatalog::CUSTOMER_SLOTS) { $skipped[]=$label!==''?$label:'Zeile '.$rowNumber; continue; }
                $slot++;
                $key=$code.':'.$slot;
                $lines[$key]['label']=$label;
                if (mb_strlen($label)>190) $errors[$key.':label']='Bitte höchstens 190 Zeichen eingeben.';
                self::readMonths($grid,$rowNumber,$monthCols,$key,$sheet,false,$lines,$errors,$hints);
            }
            if ($skipped) $hints[]='Im Bereich „'.$position['label'].'“ stehen mehr als '.BudgetPositionCatalog::CUSTOMER_SLOTS.' Kundenzeilen. Nicht übernommen: '.implode(', ',$skipped).'. Bitte diese Werte bei Bedarf in „'.$position['rest'].'“ ergänzen.';
            self::readMonths($grid,$rest,$monthCols,$code.':0',$sheet,false,$lines,$errors,$hints);
        }
    }

    private static function readCosts(array $grid,string $sheet,array &$lines,array &$errors,array &$hints): void
    {
        [$headerRow,$monthCols]=self::monthColumns($grid,$sheet);
        $labelCols=static fn(int $col): bool=>$col<min($monthCols);
        $rows=self::labelledRows($grid,$headerRow,$labelCols);
        $used=[];
        foreach (BudgetPositionCatalog::COSTS as $code=>$position) {
            $row=self::findRow($rows,$position['label']);
            if ($row===null) throw new DomainException('Im Blatt „'.$sheet.'“ fehlt die Zeile „'.$position['label'].'“. Bitte die Budgetvorlage verwenden.');
            $used[$row]=true;
            self::readMonths($grid,$row,$monthCols,$code.':0',$sheet,true,$lines,$errors,$hints);
        }
        // Werte in Zeilen, die WeConnect nicht führt (z. B. CMR, Personal, Gemeinkosten), werden nur gemeldet.
        $revenueLabels=array_map([self::class,'normal'],array_column(BudgetPositionCatalog::REVENUES,'label'));
        $ignored=[];
        foreach ($rows as $rowNumber=>$row) {
            if (isset($used[$rowNumber]) || $row['norm']==='') continue;
            if (in_array($row['norm'],$revenueLabels,true) || preg_match('/^(summe|db\b|db\d|zielvorgabe)/u',$row['norm'])) continue;
            foreach ($monthCols as $col) {
                $v=$grid[$rowNumber][$col]??null;
                if (is_float($v) && abs($v)>=0.005) { $ignored[]=$row['text']; break; }
            }
        }
        if ($ignored) $hints[]='Werte in Zeilen, die in WeConnect nicht erfasst werden, wurden nicht übernommen: '.implode(', ',$ignored).'.';
    }

    /** Monatswerte einer Zeile; Aufwendungen werden mit −1 multipliziert (Vorlage: Aufwendungen mit Minuszeichen). */
    private static function readMonths(array $grid,int $row,array $monthCols,string $key,string $sheet,bool $invert,array &$lines,array &$errors,array &$hints): void
    {
        foreach ($monthCols as $m=>$col) {
            $raw=$grid[$row][$col]??null;
            if ($raw===null) { $lines[$key]['months'][$m]=null; continue; }
            $cell=self::columnName($col).$row;
            try {
                $value=is_float($raw)?round($raw,2):BudgetPlanCalculator::parseAmount($raw);
                if ($value!==null && abs($value)>BudgetPlanCalculator::MAX_ABS) throw new DomainException('Der Betrag ist zu groß.');
            } catch (DomainException) {
                $errors[$key.':'.$m]='Kein gültiger Betrag in der Excel-Datei (Blatt „'.$sheet.'“, Zelle '.$cell.').';
                $lines[$key]['raw'][$m]=mb_substr((string)$raw,0,40);
                $lines[$key]['months'][$m]=null;
                continue;
            }
            if ($value!==null && $invert) {
                if ($value>0) $hints['cost_positive']??='Im Blatt „'.$sheet.'“ stehen Aufwendungen ohne Minuszeichen (z. B. Zelle '.$cell.'). Sie werden als negative Aufwendungen übernommen – bitte prüfen.';
                $value=-$value;
            }
            $lines[$key]['months'][$m]=$value===null?null:($value==0.0?0.0:$value);
        }
    }

    /** Hinweis bei abweichender Bereichsnummer (Blattname) oder abweichendem Wirtschaftsjahr – keine Ablehnung (Entscheidung 5). */
    private static function checkOrigin(string $sheetName,array $grids,string $departmentNumber,int $year,array &$hints): void
    {
        if (preg_match('/^\s*(\S+)\s+0\d_/u',$sheetName,$match) && $match[1]!==trim($departmentNumber)) {
            $hints[]='Laut Blattname gehört die Datei zur Bereichsnummer '.$match[1].', diese Abteilung hat die Nummer '.trim($departmentNumber).'.';
        }
        foreach ($grids as $grid) {
            foreach ($grid as $cells) {
                $found=false;
                foreach ($cells as $value) {
                    if (is_string($value) && str_contains(self::normal($value),'wirtschaftsjahr')) { $found=true; continue; }
                    if ($found && is_float($value) && $value>=2000 && $value<=2100 && floor($value)===$value) {
                        if ((int)$value!==$year) $hints[]='Die Datei ist für das Wirtschaftsjahr '.(int)$value.' angelegt, geplant wird hier '.$year.'.';
                        return;
                    }
                }
            }
        }
    }

    /** @return array{0:int,1:array<int,int>} Kopfzeile und Monat → Spalte */
    private static function monthColumns(array $grid,string $sheet): array
    {
        foreach ($grid as $rowNumber=>$cells) {
            $map=[];
            foreach ($cells as $col=>$value) {
                if (!is_string($value)) continue;
                $head=mb_substr(self::normal($value),0,3);
                if (isset(self::MONTH_HEADS[$head]) && !isset($map[self::MONTH_HEADS[$head]])) $map[self::MONTH_HEADS[$head]]=$col;
            }
            if (count($map)===12) { ksort($map); return [$rowNumber,$map]; }
        }
        throw new DomainException('Im Blatt „'.$sheet.'“ wurde keine Kopfzeile mit den Monaten Jän bis Dez gefunden. Bitte die Budgetvorlage verwenden.');
    }

    /** @return array<int,array{texts:list<string>,text:string,norm:string}> Zeilen unterhalb der Kopfzeile mit Beschriftung */
    private static function labelledRows(array $grid,int $headerRow,callable $isLabelCol): array
    {
        $rows=[];
        foreach ($grid as $rowNumber=>$cells) {
            if ($rowNumber<=$headerRow) continue;
            $texts=[];
            foreach ($cells as $col=>$value) if ($isLabelCol($col) && is_string($value) && trim($value)!=='') $texts[]=trim(preg_replace('/\s+/u',' ',$value)??'');
            $text=implode(' ',$texts);
            $rows[$rowNumber]=['texts'=>$texts,'text'=>$text,'norm'=>self::normal($text)];
        }
        return $rows;
    }

    private static function findRow(array $rows,string $label,int $after=0): ?int
    {
        $needle=self::normal($label);
        foreach ($rows as $rowNumber=>$row) {
            if ($rowNumber<=$after) continue;
            if ($row['norm']===$needle) return $rowNumber;
            foreach ($row['texts'] as $text) if (self::normal($text)===$needle) return $rowNumber;
        }
        return null;
    }

    /** Kundenname: Beschriftungszellen ohne den Platzhalter „Kunde:“. */
    private static function customerLabel(array $texts): string
    {
        $parts=[];
        foreach ($texts as $text) {
            $text=trim((string)preg_replace('/^kunde\s*:?\s*/iu','',$text));
            if ($text!=='') $parts[]=$text;
        }
        return implode(' ',$parts);
    }

    private static function normal(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',$value))??''));
    }

    /**
     * @param list<array{name:string,path:string}> $sheets
     * @return array{name:string,path:string}
     */
    private static function pickSheet(array $sheets,string $suffix,string $display,string $departmentNumber,array &$hints): array
    {
        $candidates=array_values(array_filter($sheets,static fn(array $s): bool=>str_ends_with(self::normal($s['name']),$suffix)));
        if (!$candidates) throw new DomainException('Die Datei enthält kein Blatt „… '.$display.'“. Bitte die Budgetvorlage verwenden.');
        if (count($candidates)===1) return $candidates[0];
        foreach ($candidates as $sheet) if (preg_match('/^\s*(\S+)\s/u',$sheet['name'],$m) && $m[1]===trim($departmentNumber)) return $sheet;
        $hints[]='Die Datei enthält mehrere Blätter „… '.$display.'“; übernommen wurde „'.$candidates[0]['name'].'“.';
        return $candidates[0];
    }

    private static function open(string $path): ZipArchive
    {
        $zip=new ZipArchive();
        if (!is_file($path) || $zip->open($path)!==true) throw new DomainException('Die Datei ist keine gültige Excel-Arbeitsmappe (.xlsx).');
        $total=0;
        if ($zip->numFiles>self::MAX_ENTRIES) { $zip->close(); throw new DomainException('Die Excel-Datei enthält zu viele Bestandteile.'); }
        for ($i=0;$i<$zip->numFiles;$i++) {
            $stat=$zip->statIndex($i);
            $entry=(string)($stat['name']??'');
            $total+=(int)($stat['size']??0);
            if ($total>self::MAX_UNCOMPRESSED_SIZE) { $zip->close(); throw new DomainException('Die entpackten Excel-Daten sind zu groß.'); }
            if (str_contains($entry,'..') || str_starts_with($entry,'/')) { $zip->close(); throw new DomainException('Die Excel-Datei enthält unsichere Dateipfade.'); }
            if (str_ends_with(strtolower($entry),'vbaproject.bin')) { $zip->close(); throw new DomainException('Excel-Dateien mit Makros werden nicht unterstützt.'); }
        }
        return $zip;
    }

    /** @return list<array{name:string,path:string}> */
    private static function sheets(ZipArchive $zip): array
    {
        $workbook=self::xml($zip,'xl/workbook.xml');
        $rels=self::xml($zip,'xl/_rels/workbook.xml.rels');
        if (!$workbook || !$rels) throw new DomainException('Die Datei ist keine gültige Excel-Arbeitsmappe (.xlsx).');
        $targets=[];
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            if ($rel instanceof DOMElement) $targets[$rel->getAttribute('Id')]=$rel->getAttribute('Target');
        }
        $sheets=[];
        foreach ($workbook->getElementsByTagName('sheet') as $sheet) {
            if (!$sheet instanceof DOMElement) continue;
            $rid=$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
            $target=str_replace('\\','/',(string)($targets[$rid]??''));
            if ($target==='' || str_contains($target,'..')) continue;
            $path=str_starts_with($target,'/')?ltrim($target,'/'):'xl/'.$target;
            $sheets[]=['name'=>$sheet->getAttribute('name'),'path'=>$path];
        }
        return $sheets;
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $dom=self::xml($zip,'xl/sharedStrings.xml');
        if (!$dom) return [];
        $strings=[];
        foreach ($dom->getElementsByTagName('si') as $item) {
            $value='';
            // Nur Text, keine phonetischen Hilfstexte (rPh).
            foreach ($item->getElementsByTagName('t') as $text) if (!($text->parentNode instanceof DOMElement && $text->parentNode->localName==='rPh')) $value.=$text->textContent;
            $strings[]=$value;
        }
        return $strings;
    }

    /**
     * Zellwerte eines Blatts: Zahl (float), Text (string); leere Zellen fehlen.
     * @return array<int,array<int,float|string>> Zeile → Spalte → Wert
     */
    private static function grid(ZipArchive $zip,string $path,array $shared): array
    {
        $dom=self::xml($zip,$path);
        if (!$dom) throw new DomainException('Ein Tabellenblatt der Excel-Datei ist beschädigt.');
        $grid=[];
        foreach ($dom->getElementsByTagName('c') as $cell) {
            if (!$cell instanceof DOMElement || !preg_match('/^([A-Z]{1,3})(\d+)$/',$cell->getAttribute('r'),$ref)) continue;
            $type=$cell->getAttribute('t');
            if ($type==='inlineStr') {
                $value='';foreach ($cell->getElementsByTagName('t') as $t) $value.=$t->textContent;
            } else {
                $node=null;foreach ($cell->childNodes as $child) if ($child instanceof DOMElement && $child->localName==='v') { $node=$child; break; }
                if ($node===null) continue;
                $value=$node->textContent;
                if ($type==='s') $value=(string)($shared[(int)$value]??'');
                elseif ($type==='' || $type==='n') { if (!is_numeric($value)) continue; $value=(float)$value; }
                elseif ($type==='e') $value='#'.ltrim($value,'#');
            }
            if (is_string($value) && trim($value)==='') continue;
            $grid[(int)$ref[2]][self::columnIndex($ref[1])]=$value;
        }
        ksort($grid);
        foreach ($grid as &$cells) ksort($cells);
        unset($cells);
        return $grid;
    }

    private static function xml(ZipArchive $zip,string $name): ?DOMDocument
    {
        $xml=$zip->getFromName($name);
        if (!is_string($xml) || $xml==='') return null;
        $dom=new DOMDocument();
        $previous=libxml_use_internal_errors(true);
        try {
            return $dom->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT)?$dom:null;
        } finally {
            libxml_clear_errors();libxml_use_internal_errors($previous);
        }
    }

    private static function columnIndex(string $name): int
    {
        $index=0;foreach (str_split($name) as $c) $index=$index*26+ord($c)-64;
        return $index;
    }

    private static function columnName(int $index): string
    {
        $name='';
        while ($index>0) { $index--; $name=chr(65+$index%26).$name; $index=intdiv($index,26); }
        return $name;
    }

    private static function safeFilename(string $name): string
    {
        $name=preg_replace('/[^\pL\pN._ ()-]+/u','_',basename(str_replace('\\','/',$name)))??'';
        return mb_substr(trim($name)!==''?trim($name):'Budget.xlsx',0,200);
    }
}
