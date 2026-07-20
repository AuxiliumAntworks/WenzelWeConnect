<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class ZoneModelImportService
{
    public function parse(string $raw,string $country): array
    {
        $result=['country'=>$country,'format'=>'','rows'=>[],'zones'=>[],'errors'=>[],'warnings'=>[]];
        $raw=str_replace(["\r\n","\r","\xC2\xA0"],["\n","\n",' '],trim($raw));
        if($raw===''){$result['errors'][]='Keine Importdaten eingefügt.';return $result;}
        $lines=array_values(array_filter(explode("\n",$raw),static fn(string $line): bool=>trim($line)!==''));
        $delimiter=str_contains($lines[0]??'',"\t")?"\t":(str_contains($lines[0]??'', ';')?';':',');
        $table=array_map(static fn(string $line): array=>array_map('trim',str_getcsv($line,$delimiter,'"','\\')), $lines);
        $headers=array_map(static fn(string $v): string=>mb_strtolower(preg_replace('/\s+/u',' ',trim($v))??trim($v),'UTF-8'),$table[0]??[]);
        $index=static function(array $needles) use($headers): int|false{foreach($headers as $i=>$header){if(in_array($header,$needles,true))return $i;}return false;};
        $from=$index(['plz von','von','start']);$to=$index(['plz bis','bis','ende']);$postal=$index(['plz','postleitzahl']);$zone=$index(['zone','zonennummer','zone nr','zone nr.']);
        if($zone===false||(($from===false||$to===false)&&$postal===false)){$result['errors'][]='Tabellenkopf nicht erkannt. Erwartet: „PLZ von | PLZ bis | Zone“ oder „PLZ | Zone“.';return $result;}
        $result['format']=$postal!==false?'postal_zone':'ranges';$seen=[];$postalLengths=['AT'=>4,'DE'=>5,'PL'=>5,'CH'=>4,'BE'=>4,'DK'=>4,'NL'=>4,'CZ'=>5,'SK'=>5,'HU'=>4,'SI'=>4,'HR'=>5,'IT'=>5,'FR'=>5];
        foreach(array_slice($table,1) as $lineNo=>$cells){$zoneNo=(int)preg_replace('/\D+/','',(string)($cells[$zone]??''));$fromRaw=(string)($cells[$postal!==false?$postal:$from]??'');$toRaw=$postal!==false?$fromRaw:(string)($cells[$to]??'');
            if($postal!==false&&preg_match('/^\s*([0-9]+)\s*[-–—]\s*([0-9]+)\s*$/u',$fromRaw,$m)){$fromRaw=$m[1];$toRaw=$m[2];}
            $fromValue=preg_replace('/\D+/','',$fromRaw)??'';$toValue=preg_replace('/\D+/','',$toRaw)??'';
            if($zoneNo<=0||$fromValue===''||$toValue===''){$result['errors'][]='Ungültige Daten in Zeile '.($lineNo+2).'.';continue;}
            $length=max(strlen($fromValue),strlen($toValue),(int)($postalLengths[$country]??0));$fromValue=str_pad($fromValue,$length,'0',STR_PAD_RIGHT);$toValue=str_pad($toValue,$length,'9',STR_PAD_RIGHT);
            if((int)$fromValue>(int)$toValue){$result['errors'][]='PLZ-Start größer als PLZ-Ende in Zeile '.($lineNo+2).'.';continue;}
            $key=$zoneNo.'|'.$fromValue.'|'.$toValue;if(isset($seen[$key])){$result['warnings'][]='Doppelte Zuordnung in Zeile '.($lineNo+2).' übersprungen.';continue;}$seen[$key]=true;
            $result['rows'][]=['zone'=>$zoneNo,'from'=>$fromValue,'to'=>$toValue,'label'=>trim(implode(' | ',$cells))];
        }
        usort($result['rows'],static fn(array $a,array $b): int=>[$a['from'],$a['to'],$a['zone']]<=>[$b['from'],$b['to'],$b['zone']]);
        for($i=0,$count=count($result['rows']);$i<$count;$i++){for($j=$i+1;$j<$count;$j++){if((int)$result['rows'][$j]['from']>(int)$result['rows'][$i]['to'])break;if($result['rows'][$i]['zone']!==$result['rows'][$j]['zone']){$result['errors'][]='PLZ-Bereiche verschiedener Zonen überschneiden sich.';break 2;}}}
        foreach($result['rows'] as $row){$result['zones'][$row['zone']][]=$row;}ksort($result['zones']);
        if(!$result['rows'])$result['errors'][]='Keine PLZ-Zuordnungen erkannt.';if($country==='')$result['errors'][]='Bitte ein Land auswählen.';
        return $result;
    }

    public function import(PDO $pdo,array $parsed,string $name,string $sender,string $mode,int $existingId,int $userId): int
    {
        if($parsed['errors']||!$parsed['rows'])throw new RuntimeException('Die Importvorschau enthält Fehler.');
        $pdo->beginTransaction();
        try{
            $modelId=$existingId;
            if($mode==='new'){$check=$pdo->prepare('SELECT id FROM freight_zone_models WHERE country_code=:country AND LOWER(name)=LOWER(:name) LIMIT 1');$check->execute([':country'=>$parsed['country'],':name'=>$name]);if($check->fetchColumn())throw new RuntimeException('Ein Zonenmodell mit diesem Namen existiert bereits.');$pdo->prepare('INSERT INTO freight_zone_models (country_code,name,sender_location_label,description,is_active,sort_order,created_by,updated_by,created_at,updated_at) VALUES (:country,:name,:sender,:description,1,100,:user,:user,NOW(),NOW())')->execute([':country'=>$parsed['country'],':name'=>$name,':sender'=>$sender?:$name,':description'=>'Über den Zonenmodell-Import angelegt.',':user'=>$userId]);$modelId=(int)$pdo->lastInsertIdForTable('freight_zone_models');}
            else{$check=$pdo->prepare('SELECT country_code FROM freight_zone_models WHERE id=:id');$check->execute([':id'=>$modelId]);if(strtoupper((string)$check->fetchColumn())!==$parsed['country'])throw new RuntimeException('Das Zonenmodell gehört zu einem anderen Land.');}
            if($modelId<=0)throw new RuntimeException('Zonenmodell konnte nicht bestimmt werden.');
            if($mode==='replace'){$pdo->prepare('DELETE r FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE z.zone_model_id=:id')->execute([':id'=>$modelId]);$pdo->prepare('DELETE FROM freight_zone_model_zones WHERE zone_model_id=:id')->execute([':id'=>$modelId]);}
            $find=$pdo->prepare('SELECT id FROM freight_zone_model_zones WHERE zone_model_id=:model AND zone_number=:number');$insertZone=$pdo->prepare('INSERT INTO freight_zone_model_zones (zone_model_id,zone_number,zone_name,sort_order,created_at,updated_at) VALUES (:model,:number,:name,:sort,NOW(),NOW())');$insertRange=$pdo->prepare('INSERT IGNORE INTO freight_zone_model_plz_ranges (zone_id,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES (:zone,:from,:to,:label,:sort,NOW(),NOW())');
            foreach($parsed['zones'] as $number=>$ranges){$find->execute([':model'=>$modelId,':number'=>$number]);$zoneId=(int)($find->fetchColumn()?:0);if($zoneId<=0){$insertZone->execute([':model'=>$modelId,':number'=>$number,':name'=>'Zone '.$number,':sort'=>$number*10]);$zoneId=(int)$pdo->lastInsertIdForTable('freight_zone_model_zones');}if($zoneId<=0)throw new RuntimeException('Zone '.$number.' konnte nicht angelegt werden.');$sort=10;foreach($ranges as $row){$insertRange->execute([':zone'=>$zoneId,':from'=>$row['from'],':to'=>$row['to'],':label'=>$row['label'],':sort'=>$sort]);$sort+=10;}}
            $pdo->commit();return $modelId;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
