<?php
declare(strict_types=1);
namespace App\Services;

/** Destination columns and quantity rows; source shipment totals are never divided. */
final class FreightMatrixDestinationParser
{
    public const BASIS = 'IBC_DESTINATIONS';

    private static function table(array $lines): array
    {
        $table=[];$delimiter=null;
        foreach ($lines as $i=>$line) {
            $line=trim(str_replace(["\xc2\xa0","\xe2\x80\xaf"], ' ', $line), " \r\n");
            $decoded=html_entity_decode($line, ENT_QUOTES|ENT_HTML5, 'UTF-8');
            if (preg_match('/^\|\s*\|$/uD',$decoded) || preg_match('/^\|(?:\s*:?-+:?\s*\|)+$/D',$line)) continue;
            if(trim($line)==='') continue;
            // The header determines the format; separators inside a destination are text.
            if($delimiter===null) $delimiter=str_contains($line,"\t") ? "\t" : (str_starts_with($line,'|') && str_ends_with($line,'|') ? '|' : (str_contains($line,';') ? ';' : ''));
            if($delimiter==='|') $cells=explode('|',substr($line,1,-1));
            elseif($delimiter!=='') $cells=str_getcsv($line,$delimiter,'"','');
            else $cells=[$line];
            $cells=array_map(static function($cell) {
                $cell=trim(str_replace(["\xc2\xa0","\xe2\x80\xaf"], ' ', html_entity_decode((string)$cell,ENT_QUOTES|ENT_HTML5,'UTF-8')));
                return preg_replace('/^\*\*(.*)\*\*$/u','$1',$cell)??$cell;
            },$cells);
            if (count(array_filter($cells,static fn($c)=>$c!==''))===0) continue;
            $table[]=['line'=>$i+1,'cells'=>$cells];
        }
        if (count($table)>1 && $table[0]['cells']===['PLZ'] && count($table[1]['cells'])===1) {
            $flat=$table; $table=[];$head=['PLZ'];$i=1;
            while(isset($flat[$i]) && count($flat[$i]['cells'])===1 && preg_match('/^[1-9]\d*\s+IBC$/iu',$flat[$i]['cells'][0])) $head[]=$flat[$i++]['cells'][0];
            if (count($head)<2) return $flat;
            $table[]=['line'=>$flat[0]['line'],'cells'=>$head];
            while($i<count($flat)) {
                $line=$flat[$i]['line'];$cells=[];
                for($j=0;$j<count($head)&&$i<count($flat);$j++,$i++) {
                    if(count($flat[$i]['cells'])!==1) return $flat;
                    $cells[]=$flat[$i]['cells'][0];
                }
                $table[]=['line'=>$line,'cells'=>$cells];
            }
        }
        return $table;
    }

    public static function matches(array $lines): bool
    {
        $head=self::table(array_slice($lines,0,2500))[0]['cells']??[];
        return mb_strtoupper($head[0]??'')==='PLZ' && (bool)preg_match('/^\d+\s+IBC$/iu',$head[1]??'');
    }

    public static function validate(string $input,array $lines,string $basis=''): array
    {
        $errors=[];$rows=[];$destinations=[];$targets=[];$count=0;
        if(strlen($input)>1048576 || count($lines)>2500) $errors[]='Die IBC-Ortsmatrix ist zu groß.';
        if($basis!=='' && $basis!=='VP') $errors[]='Für diese IBC-Ortsmatrix bitte „Sendungspreise“ auswählen. Die Gesamtpreise bleiben unverändert.';
        $table=self::table(array_slice($lines,0,2500));$head=array_shift($table)['cells']??[];$quantities=[];$last=0;
        foreach(array_slice($head,1) as $cell) {
            if(!preg_match('/^([1-9]\d{0,3})\s+IBC$/iu',$cell,$m) || (int)$m[1]<=$last) {$errors[]='IBC-Mengen müssen positiv, eindeutig und aufsteigend sein.';continue;}
            $last=(int)$m[1];$quantities[]=$last;
        }
        if(!$quantities || count($quantities)>100 || count($table)>100) $errors[]='Erwartet werden höchstens 100 IBC-Mengen und 100 Orte.';
        foreach($table as $entry) {
            $cells=$entry['cells'];$target=trim($cells[0]??'');
            // Destination headings are source text, not a whitelist of postal areas.
            if($target==='' || mb_strlen($target,'UTF-8')>120 || preg_match('/[\x00-\x1F\x7F]/u',$target)) {
                $errors[]='Zeile '.$entry['line'].': Zielbezeichnung mit 1 bis 120 Zeichen ohne Steuerzeichen angeben.';
                continue;
            }
            $key=mb_strtoupper($target,'UTF-8');
            if(isset($targets[$key])) {$errors[]='Ziel '.$target.' kommt mehrfach vor.';continue;}
            $targets[$key]=true;
            if(count($cells)!==count($quantities)+1) $errors[]='Zeile '.$entry['line'].': Jede IBC-Menge benötigt genau einen Sendungspreis.';
            // Optional country metadata for an explicit CC-postcode; never geocode a name.
            // Unrecognised prefixes and free labels remain valid without a country filter.
            $country='';$postal='';
            if(preg_match('/^([A-Z]{2})-([A-Z0-9 -]*[0-9][A-Z0-9 -]*)$/iuD',$target,$m)) {
                $code=strtoupper($m[1]);
                if(CountryDisplayService::name($code)!==$code) {$country=$code;$postal=$m[2];}
            }
            $number=count($destinations)+1;
            $destinations[$number]=['country_code'=>$country,'postal_code'=>$postal,'label'=>$target];
            foreach($quantities as $i=>$quantity) {
                $raw=trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu','',$cells[$i+1]??'')??'');
                $price=null;
                if(!preg_match('/^(?:\d+(?:[,.]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/D',$raw)) $errors[]='Zeile '.$entry['line'].', '.$quantity.' IBC: Ungültiger oder fehlender Sendungspreis.';
                else {
                    if(!str_contains($raw,',') && preg_match('/^\d{1,3}(?:[. ]\d{3})+$/D',$raw)) $raw=str_replace(['.',' '],'',$raw);
                    $price=FreightMatrixParser::parsePrice($raw);
                    if($price===null || $price>9999999999.99) $errors[]='Sendungspreis außerhalb des zulässigen Bereichs.';
                    $count++;
                }
                if(!isset($rows[$i])) $rows[$i]=['line'=>$entry['line'],'row_key'=>(string)$quantity,'pallet_count'=>$quantity,'label'=>$quantity.' IBC','measure_value'=>null,'measure_unit'=>'','is_wp'=>false,'mode'=>'FP','weight_from_kg'=>null,'weight_to_kg'=>null,'info'=>'','prices'=>[]];
                $rows[$i]['prices'][$number]=$price;
            }
        }
        if(!$destinations || !$rows) $errors[]='Keine vollständige IBC-Ortsmatrix erkannt.';
        return ['ok'=>!$errors,'errors'=>array_values(array_unique($errors)),'warnings'=>['IBC-Ortsmatrix: Gesamtpreise je Sendung, ohne Division durch die IBC-Anzahl.'],'schema'=>'ibc_destinations','country_code'=>'','zone_numbers'=>array_keys($destinations),'rows'=>array_values($rows),'row_count'=>count($rows),'price_count'=>$count,'raw'=>$input,'delimiter'=>FreightMatrixParser::detectDelimiter($lines),'price_basis'=>'VP','metadata'=>['preis'=>'Gesamtpreise je Sendung','destinations'=>$destinations]];
    }
}
