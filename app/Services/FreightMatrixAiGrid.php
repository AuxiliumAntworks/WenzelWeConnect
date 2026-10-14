<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;

/** Preserve empty rows/columns and decoded cell text; do not evaluate formulas. */
final class FreightMatrixAiGrid
{
    public readonly array $cells;
    public readonly array $grid;
    public readonly int $rowCount;
    public readonly int $columnCount;
    public function __construct(string $input)
    {
        if (strlen($input)>1048576 || trim($input)==='') throw new RuntimeException('Bitte eine Tabelle mit höchstens 1 MB einfügen.',422);
        if (!mb_check_encoding($input,'UTF-8')) { $converted=@iconv('Windows-1252','UTF-8',$input); if($converted===false)throw new RuntimeException('Die Zeichenkodierung der Tabelle ist ungültig.',422);$input=$converted; }
        if (!mb_check_encoding($input,'UTF-8')) throw new RuntimeException('Die Zeichenkodierung der Tabelle ist ungültig.',422);
        $input=preg_replace('/^\xEF\xBB\xBF/','',$input) ?? $input;
        $lines=explode("\n",str_replace(["\r\n","\r"],"\n",$input));
        if(count($lines)>2500) throw new RuntimeException('Die Tabelle darf höchstens 2.500 Zeilen enthalten.',422);
        $counts=["\t"=>0,';'=>0,','=>0,'|'=>0];
        foreach($lines as $line) foreach($counts as $delimiter=>$_) $counts[$delimiter]=max($counts[$delimiter],substr_count($line,$delimiter));
        $delimiter=$counts["\t"]>0?"\t":($counts[';']>0?';':($counts['|']>0?'|':','));
        $stream=fopen('php://temp','w+');fwrite($stream,$input);rewind($stream);
        $cells=$grid=[];$r=0;$width=0;
        while(($row=fgetcsv($stream,0,$delimiter,'"',''))!==false){
            $r++;
            if($delimiter==='|' && count($row)>1){if(trim((string)$row[0])==='')array_shift($row);if(trim((string)end($row))==='')array_pop($row);}
            if(count($row)>250 || $r>2500){fclose($stream);throw new RuntimeException('Die Tabelle überschreitet die unterstützte Rastergröße.',422);}
            $width=max($width,count($row));
            foreach($row as $i=>$text){$text=(string)$text;$cells[$r][$i+1]=$text;if(trim($text)!=='')$grid[]=['r'=>$r,'c'=>$i+1,'t'=>$text];}
        }
        fclose($stream);
        if(count($grid)>15000)throw new RuntimeException('Die Tabelle enthält zu viele belegte Zellen für eine sichere KI-Erkennung.',422);
        $this->cells=$cells;$this->grid=$grid;$this->rowCount=$r;$this->columnCount=$width;
    }
    public function cell(array $cell): string
    {
        $r=$cell['r'];$c=$cell['c'];
        if($r<1||$r>$this->rowCount||$c<1||$c>$this->columnCount||($this->cells[$r][$c]??'')!==$cell['t'])throw new RuntimeException('KI hat Zelle R'.$r.'C'.$c.' falsch gelesen.',422);
        return $cell['t'];
    }
}
