<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;

/** The model locates cells. PHP alone reads values, computes prices and selects storage semantics. */
final class FreightMatrixAiValidation
{
    private array $used=[];
    private array $warnings=[];
    private array $range=[];
    public function __construct(private readonly FreightMatrixAiGrid $grid) {}
    public function validate(array $data,string $basis): array
    {
        $this->used=[];$this->warnings=[];$this->range=[];
        FreightMatrixAiSchema::check($data);
        if($data['status']!=='ok')$this->fail(implode(' ',array_slice($data['abort_reasons'],0,12))?:'Die Tabellenstruktur ist nicht eindeutig.');
        if($data['abort_reasons'])$this->fail('Die Antwort enthält widersprüchliche Abbruchgründe.');
        $type=$data['matrix_type'];
        $isCountryUnit=$type==='single_unit_price' && count($data['tiers'])===1
            && preg_match('/^pro (?:Bund|Paket)$/iuD', trim((string)($data['tiers'][0]['label_cell']['t']??'')))===1;
        $isParcelUnit=$isCountryUnit && preg_match('/^pro Paket$/iuD', trim((string)($data['tiers'][0]['label_cell']['t']??'')))===1;
        $allowed=match($type){'pallet_quantity','loading_meter'=>['FP','VP'],'pallet_tier_up_to','destination_quantity'=>['VP'],'weight_up_to_shipment'=>['GW'],'parcel_weight','parcel_countries'=>['PP'],'pallet_weight_unit'=>['FP'],'single_unit_price'=>$isParcelUnit?['PP']:['FP'],default=>[]};
        if(!in_array($basis,$allowed,true))$this->fail('Preisbasis und erkannter Matrixtyp passen nicht zusammen ('.$type.').');
        if(!in_array($data['currency'],[null,'EUR','€'],true)||$data['price_unit']!=='absolute'||$data['source_price_meaning']==='per_100kg')$this->fail('Diese Währung oder Preisangabe je 100 kg wird derzeit nicht unterstützt.');
        $meaning=match($basis){'FP'=>'per_unit','VP','GW'=>'per_shipment','PP'=>'per_package'};
        if(!in_array($data['source_price_meaning'],['unclear',$meaning],true))$this->fail('Die Preisbedeutung der Quelle widerspricht der gewählten Preisbasis.');
        if($data['source_price_meaning']==='unclear')$this->warnings[]='Die Quelle nennt keine eindeutige Preisbasis. Die ausdrücklich gewählte Preisbasis ist maßgeblich.';
        $this->range=$data['table_range'];$r=$this->range;
        if($r['first_row']<1||$r['last_row']<$r['first_row']||$r['last_row']>$this->grid->rowCount||$r['first_col']<1||$r['last_col']<$r['first_col']||$r['last_col']>$this->grid->columnCount)$this->fail('Der Tabellenbereich ist ungültig.');
        if(!$data['zones']||count($data['zones'])>100||!$data['tiers']||count($data['tiers'])>100||count($data['notes'])>200||count($data['unassigned_numeric_cells'])>200)$this->fail('Erwartet werden höchstens 100 Zonen und 100 Staffeln.');
        $orientation=$data['orientation'];
        if(!in_array($orientation,['zones_as_columns','zones_as_rows','zone_blocks','countries_as_rows','destinations_as_rows'],true))$this->fail('Die Ausrichtung ist ungültig.');
        if(($type==='parcel_countries')!==($orientation==='countries_as_rows')||($type==='destination_quantity')!==($orientation==='destinations_as_rows'))$this->fail('Matrixtyp und Ausrichtung widersprechen sich.');
        $zones=[];$geoKinds=[];$ranges=[];$labels=[];$lastAxis=0;
        foreach($data['zones'] as $i=>$zone){
            $number=$zone['zone_number'];$h=$zone['header_cell'];$header=trim($this->read($h));
            if($number<1||$number>100||isset($zones[$number]))$this->fail('Zonennummern müssen eindeutig zwischen 1 und 100 liegen.');
            if($zone['zone_number_source']==='source'){
                if(!preg_match('/^(?:Zone\s*|Z\s*)?([1-9]\d*)\s*:?$/iuD',$header,$m)||(int)$m[1]!==$number)$this->fail('Die Zonennummer ist in R'.$h['r'].'C'.$h['c'].' nicht belegt.');
            }else{
                if(preg_match('/^(?:Zone\s*|Z\s*)[1-9]\d*\s*:?$/iuD',$header))$this->fail('Vorhandene Zonennummern dürfen nicht durch eine neue Nummerierung ersetzt werden.');
                if($number!==$i+1)$this->fail('Zonen ohne Quellnummer müssen in Quellreihenfolge nummeriert werden.');
                $this->warnings[]='Zonennummern wurden in Quellreihenfolge vergeben.';
            }
            $axis=$orientation==='zones_as_columns'?$h['c']:$h['r'];
            if($axis<=$lastAxis)$this->fail('Zonenachsen sind doppelt oder nicht in Quellreihenfolge.');$lastAxis=$axis;
            if($zone['special']!==null && !($type==='parcel_countries' && $zone['special']==='island_surcharge'))$this->fail('Diese Sonderzone wird vom Zielformat nicht unterstützt.');
            $parts=[];
            foreach($zone['geo_cells'] as $cell){
                if(($orientation==='zones_as_columns'&&$cell['c']!==$h['c'])||($orientation!=='zones_as_columns'&&$orientation!=='zone_blocks'&&$cell['r']!==$h['r']))$this->fail('Geografie und Zone stehen nicht auf derselben Achse.');
                if($orientation==='zone_blocks'&&($cell['r']<$h['r']||$cell['r']>=($data['zones'][$i+1]['header_cell']['r']??($r['last_row']+1))))$this->fail('Geografie liegt außerhalb ihres Zonenblocks.');
                $parts[]=trim($this->read($cell));
            }
            $kind=$zone['geography'];$geoKinds[$kind]=true;
            if($kind==='none'){
                if($parts)$this->fail('Unerwartete Geografiezellen.');
                if(!($type==='parcel_weight'&&count($data['zones'])===1))$this->fail('Jede Zone benötigt eine PLZ- oder Regionszuordnung.');
            }elseif(!$parts||in_array('',$parts,true))$this->fail('Geografie fehlt bei Zone '.$number.'.');
            if($kind==='postal'){
                foreach($parts as $part){
                    $postal=preg_replace('/^(?:PLZ\.?\s*|[A-Z]{1,2}-)/iu','',$part)??$part;
                    if(!preg_match('/^[\d\sxX,;\-–—]+$/uD',$postal))$this->fail('PLZ und freier Text dürfen nicht vermischt werden.');
                    $parsed=ZoneModelService::parsePostalCodeCell($postal);if(!$parsed)$this->fail('Ungültige PLZ-Zuordnung.');
                    foreach($parsed as $range){foreach($ranges as $prev){if($prev['zone']!==$number && $this->overlap($prev,$range))$this->fail('PLZ-Bereiche verschiedener Zonen überschneiden sich.');}$ranges[]=$range+['zone'=>$number];}
                }
            }elseif($kind==='region'){
                $label=implode(' / ',$parts);
                if(mb_strlen($label)>120||!preg_match('/\p{L}/u',$label)||preg_match('/[<>\x00-\x1f]/u',$label))$this->fail('Regionsbezeichnung ist ungültig oder länger als 120 Zeichen.');
            }elseif($kind==='country'){
                if(!($isCountryUnit && count($data['zones'])===1 && count($parts)===1 && preg_match('/^komplett Österreich$/iuD',$parts[0])) && ($type!=='parcel_countries'||count($parts)!==1||FreightMatrixCountryParcelParser::countryCode($parts[0])===null))$this->fail('Unbekanntes Land in der Paketmatrix.');
            }elseif($kind==='destination'){
                if($type!=='destination_quantity'||count($parts)!==1||mb_strlen($parts[0])>120)$this->fail('Zielbezeichnung ist ungültig.');
            }
            $labels[$number]=$parts;$zones[$number]=$zone;
        }
        if(count($geoKinds)>1)$this->fail('Verschiedene Geografiearten dürfen nicht vermischt werden.');
        $tiers=[];$lastValue=0;$terminal=false;$lastAxis=0;
        foreach($data['tiers'] as $i=>$tier){
            if($tier['tier_index']!==$i+1)$this->fail('Staffeln müssen eindeutig in Quellreihenfolge stehen.');
            $label=$tier['label_cell']===null?'':trim($this->read($tier['label_cell']));
            // The explicit 100kg increment is not an upper weight bound. Accept its literal step representation.
            if($tier['kind']==='additional_per_100kg'&&in_array($tier['weight_to_kg'],[100,100.0],true)){
                $tier['weight_to_kg']=null;$data['tiers'][$i]['weight_to_kg']=null;
            }
            [$canonical,$value,$isTerminal]=$this->tier($tier,$type,$label);
            if($terminal||(!$isTerminal&&$value<=$lastValue))$this->fail('Staffeln müssen aufsteigend sein; Komplettladung/Zusatzgewicht nur einmal am Ende.');
            if($tier['kind']==='additional_per_100kg'&&$i===0)$this->fail('Vor Zusatzgewicht fehlt eine Gewichtsstaffel.');
            if($tier['label_cell']!==null&&$orientation!=='zone_blocks'){
                $axis=$orientation==='zones_as_columns'?$tier['label_cell']['r']:$tier['label_cell']['c'];
                if($axis<=$lastAxis)$this->fail('Staffelachsen sind doppelt oder nicht aufsteigend.');$lastAxis=$axis;
            }
            $lastValue=$value;$terminal=$isTerminal;$tiers[$i+1]=$tier+['canonical'=>$canonical];
        }
        if($type==='single_unit_price'&&count($tiers)!==1)$this->fail('Einzelpreis benötigt genau eine Staffel.');
        if(count($data['prices'])!==count($zones)*count($tiers))$this->fail('Nicht jede Staffel/Zone enthält genau ein Preisfeld.');
        $prices=[];$priceCells=[];$singleRow=null;$blockPriceRows=[];
        foreach($data['prices'] as $price){
            $ti=$price['tier_index'];$zn=$price['zone_number'];$cell=$price['cell'];
            if(!isset($tiers[$ti],$zones[$zn])||isset($prices[$ti][$zn])||$cell===null)$this->fail('Preiszuordnung fehlt oder ist doppelt.');
            $key=$cell['r'].':'.$cell['c'];
            if(isset($priceCells[$key])||isset($this->used[$key]))$this->fail('Eine Preiszelle wird mehrfach oder als Beschriftung verwendet.');
            $text=trim($this->read($cell));$priceCells[$key]=true;
            $h=$zones[$zn]['header_cell'];$t=$tiers[$ti]['label_cell'];
            if($orientation==='zones_as_columns'){
                $singleRow??=$cell['r'];
                if($cell['c']!==$h['c']||$cell['r']<= $h['r']||$cell['r']!==($t['r']??$singleRow))$this->fail('Preis liegt nicht am Schnittpunkt von Zone und Staffel (R'.$cell['r'].'C'.$cell['c'].').');
            }elseif($orientation==='zone_blocks'){
                // Each block repeats the same quantity row, immediately followed by its price row.
                if($t===null||$cell['c']!==$t['c']||$cell['r']<=$h['r'])$this->fail('Preis liegt außerhalb seines Zonenblocks.');
                $next=null;$seen=false;foreach($zones as $n=>$z){if($seen){$next=$z['header_cell']['r'];break;}if($n===$zn)$seen=true;}
                if($next!==null&&$cell['r']>=$next)$this->fail('Preis gehört zu einem anderen Zonenblock.');
                $blockPriceRows[$zn]??=$cell['r'];if($blockPriceRows[$zn]!==$cell['r'])$this->fail('Zonenblock enthält mehrere Preiszeilen.');
                $repeat=['r'=>$cell['r']-1,'c'=>$cell['c'],'t'=>$this->grid->cells[$cell['r']-1][$cell['c']]??''];
                if(trim($repeat['t'])!==trim($t['t']))$this->fail('Mengen der Zonenblöcke stimmen nicht überein.');$this->read($repeat);
            }else{
                if($t===null||$cell['r']!==$h['r']||$cell['c']!==$t['c']||$cell['r']<=$t['r'])$this->fail('Preis liegt nicht am Schnittpunkt von Zone und Staffel.');
            }
            if($price['ambiguous_number'])$this->fail('Mehrdeutiger Betrag in R'.$cell['r'].'C'.$cell['c'].'.');
            if($price['state']==='price'){
                $value=$this->price($isCountryUnit ? (preg_replace('/\s+Preis$/iuD','',$text)??$text) : $text);
                if($price['value']===null||round($value*100)!==round($price['value']*100))$this->fail('Preis in R'.$cell['r'].'C'.$cell['c'].' stimmt nicht mit der Quelle überein.');
                $prices[$ti][$zn]=number_format($value,2,',','');
            }else{
                if($price['value']!==null)$this->fail('Fehlender Preis darf keinen Wert enthalten.');
                $valid=match($price['state']){'empty'=>$text==='','dash'=>in_array($text,['-','–','—'],true),'on_request'=>(bool)preg_match('/^(?:auf Anfrage|a\.\s*A\.|n\.\s*V\.)$/iuD',$text),default=>false};
                if(!$valid)$this->fail('Unbekannter Preistext in R'.$cell['r'].'C'.$cell['c'].'.');
                if(!(($price['state']==='empty'&&in_array($type,['pallet_quantity','loading_meter'],true))||($price['state']==='dash'&&$type==='parcel_countries')))$this->fail('Ein fehlender Preis dieser Art ist im Zielformat nicht zulässig (R'.$cell['r'].'C'.$cell['c'].').');
                $prices[$ti][$zn]=$text;
            }
        }
        foreach($data['unassigned_numeric_cells'] as $unused){
            $this->grid->cell($unused['cell']);
            if($this->colliNote(['kind'=>'ignored','cell'=>$unused['cell']],$type,$orientation,$zones,$tiers))continue;
            $this->fail('Nicht zugeordnete Zahl in R'.$unused['cell']['r'].'C'.$unused['cell']['c'].': '.$unused['reason']);
        }
        foreach($data['notes'] as $note){
            if($note['cell']!==null){$text=$this->grid->cell($note['cell']);$key=$note['cell']['r'].':'.$note['cell']['c'];
                if(!isset($this->used[$key]) && $this->colliNote($note,$type,$orientation,$zones,$tiers))$this->used[$key]=true;
                if(!isset($this->used[$key])&&$this->inside($note['cell'])&&preg_match('/\d/u',$text))$this->fail('Nicht abbildbare Zusatzangabe im Tabellenbereich R'.$note['cell']['r'].'C'.$note['cell']['c'].'.');
            }
            if(trim($note['text'])!=='')$this->warnings[]='Quellhinweis (nicht importiert): '.mb_substr($note['text'],0,1000);
        }
        foreach($this->grid->grid as $cell){
            if($this->colliNote(['kind'=>'ignored','cell'=>$cell],$type,$orientation,$zones,$tiers))continue;
            if($this->inside($cell)&&preg_match('/\d/u',$cell['t'])&&!isset($this->used[$cell['r'].':'.$cell['c']]))$this->fail('Nicht zugeordnete Zahl in R'.$cell['r'].'C'.$cell['c'].'.');
        }
        $canonical=$this->canonical($type,$zones,$tiers,$labels,$prices,array_key_first($geoKinds));
        $preview=FreightMatrixImportSelection::validate($canonical,$basis);
        if(empty($preview['ok']))$this->fail(implode(' ',array_slice($preview['errors']??[],0,12))?:'Das erkannte Format kann nicht sicher importiert werden.');
        if($type!=='parcel_countries' && (count($preview['zone_numbers'])!==count($zones)||count($preview['rows'])!==count($tiers)))$this->fail('Die abschließende Prüfung hat Zonen oder Staffeln verändert.');
        if($type==='parcel_countries'){
            if(count($preview['rows'])!==count($zones)||count($preview['zone_numbers'])!==count($tiers))$this->fail('Die abschließende Prüfung hat Länder oder Gewichtsspalten verändert.');
            foreach(array_values($zones) as $i=>$zone){
                $zn=$zone['zone_number'];$row=$preview['rows'][$i];
                if(($row['country_code']??null)!==FreightMatrixCountryParcelParser::countryCode($labels[$zn][0]))$this->fail('Die Länderzuordnung wurde bei der abschließenden Prüfung verändert.');
                foreach($tiers as $ti=>$tier){
                    $expected=in_array($prices[$ti][$zn],['-','–','—'],true)?null:$this->price($prices[$ti][$zn]);
                    if(($row['prices'][$ti]??null)!==$expected)$this->fail('Ein Paketpreis wurde bei der abschließenden Prüfung verändert.');
                }
            }
        }else{
            foreach(array_values($tiers) as $i=>$tier)foreach($zones as $zn=>$zone){
                $sourcePrice=$prices[$i+1][$zn];$expected=$sourcePrice===''?null:$this->price($sourcePrice);
                if(($preview['rows'][$i]['prices'][$zn]??null)!==$expected)$this->fail('Die abschließende Preisberechnung stimmt nicht mit der geprüften Quelle überein.');
            }
        }
        if(in_array($type,['pallet_quantity','loading_meter','destination_quantity'],true)){
            foreach($preview['rows'] as $i=>&$row){
                $label=(string)($tiers[$i+1]['label_cell']['t']??'');
                $prefix=OfferFreightRowLabelService::isFrom($label)?'ab':(OfferFreightRowLabelService::isUntil($label)?'bis':'');
                if($prefix!=='')$row['label']=OfferFreightRowLabelService::withPrefix($row['label'],$prefix);
                // Nutzerentscheidung 26.11.2026: „je <Lademittel>“ der Quellbeschriftung als Kennzeichnung übernehmen.
                if(OfferFreightRowLabelService::isPerUnit($label))$row['label']=OfferFreightRowLabelService::withPerUnit($row['label'],true);
            }
            unset($row);
        }
        $preview['warnings']=array_values(array_unique([...$preview['warnings'],...$this->warnings,'KI-Vorschlag: Preise, Staffeln und Geografie vor dem Import mit der Quelle vergleichen.']));
        return ['canonical'=>$canonical,'preview'=>$preview,'mapping'=>$data,'price_contract_version'=>2];
    }
    private function read(array $cell): string
    {
        $text=$this->grid->cell($cell);if(!$this->inside($cell))$this->fail('Zellbezug liegt außerhalb des Tabellenbereichs.');
        $this->used[$cell['r'].':'.$cell['c']]=true;return $text;
    }
    /** Explicitly authorized: dimensions/weight beside the postal header are not tariff data. */
    private function colliNote(array $note,string $type,string $orientation,array $zones,array $tiers): bool
    {
        if($type!=='pallet_quantity'||$orientation!=='zones_as_columns'||!in_array($note['kind'],['dimension','ignored'],true))return false;
        $cell=$note['cell'];
        if($cell['c']>=min(array_column(array_column($zones,'header_cell'),'c'))||$cell['r']>=min(array_column(array_column($tiers,'label_cell'),'r')))return false;
        return (bool)preg_match('/^(?:(?:(?:Colli|Packstück|Paletten?)\s*)?(?:Maße|Abmessungen|Gewicht)?\s*:?\s*)(?:\d+(?:[,.]\d+)?\s*(?:cm|mm|m)?\s*[x×]\s*\d+(?:[,.]\d+)?(?:\s*(?:cm|mm|m)?\s*[x×]\s*\d+(?:[,.]\d+)?)?\s*(?:cm|mm|m)|(?:(?:max\.?|bis)\s*)?\d+(?:[,.]\d+)?\s*(?:kg|t))$/iuD',trim($cell['t']));
    }
    private function inside(array $c): bool{return $c['r']>=$this->range['first_row']&&$c['r']<=$this->range['last_row']&&$c['c']>=$this->range['first_col']&&$c['c']<=$this->range['last_col'];}
    private function overlap(array $a,array $b): bool
    {
        // Prefix ranges and exact postcodes are compared at a common precision.
        $width=max(strlen($a['from']),strlen($a['to']),strlen($b['from']),strlen($b['to']));
        return strcmp(str_pad($a['from'],$width,'0'),str_pad($b['to'],$width,'9'))<=0&&strcmp(str_pad($b['from'],$width,'0'),str_pad($a['to'],$width,'9'))<=0;
    }
    private function price(string $text): float
    {
        $n=trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu','',$text)??'');
        $n=str_replace(["\xc2\xa0","\xe2\x80\xaf"],' ',$n);
        // A naked 1.250 is ambiguous; never trust the model's guess about it.
        if(preg_match('/^-?\d{1,3}\.\d{3}$/D',$n))$this->fail('Mehrdeutiger Betrag „'.$text.'“. Bitte Dezimalstellen ausdrücklich angeben.');
        if(!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+,\d{1,2}|\d{1,3}(?: \d{3})+)$/D',$n))$this->fail('Ungültiger Betrag „'.$text.'“.');
        $v=FreightMatrixParser::parsePrice(str_replace(' ','',$n));
        if($v===null||abs($v)>99999999.99)$this->fail('Betrag liegt außerhalb des zulässigen Bereichs.');return $v;
    }
    private function tier(array $t,string $type,string $label): array
    {
        $kind=$t['kind'];$quantity=$weight=$ldm=null;$v=0;$terminal=false;$canonical='';
        if($kind==='single'&&$type==='single_unit_price'&&($t['label_cell']===null || preg_match('/^pro (?:Bund|Paket)$/iuD',$label))){$v=1;$canonical='1';}
        elseif($kind==='full_load'&&$type==='pallet_tier_up_to'&&preg_match('/^(?:Komplett(?:ladung)?|FTL)$/iuD',$label)){$terminal=true;$canonical='Komplett';}
        elseif($kind==='additional_per_100kg'&&$type==='weight_up_to_shipment'&&preg_match('/^(?:je|pro)\s+weitere(?:\s+angefangene)?\s+100\s*kg\.?$/iuD',$label)){$terminal=true;$canonical='je weitere 100 kg';}
        elseif($kind==='loading_meter'&&$type==='loading_meter'&&!preg_match('/(?<![\p{L}\p{M}])kg(?![\p{L}\p{M}])/iu',$label)&&preg_match('/^(?:(?:ab|bis)\s+)?(\d+(?:[,.]\d{1,3})?)(?:\s*[\p{L}][\p{L}\p{M} .\/-]*)?$/iuD',$label,$m)){$ldm=$v=(float)str_replace(',','.',$m[1]);$canonical=str_replace('.',',',(string)$ldm).' LDM';}
        elseif(in_array($kind,['quantity','quantity_from','quantity_up_to'],true)&&in_array($type,['pallet_quantity','pallet_tier_up_to','destination_quantity'],true)&&!preg_match('/(?<![\p{L}\p{M}])kg(?![\p{L}\p{M}])/iu',$label)&&preg_match('/^(?:(ab|bis)\s+)?([1-9]\d{0,4})(?:\s*[\p{L}][\p{L}\p{M} .\/-]*)?$/iuD',$label,$m)){
            $prefix=mb_strtolower($m[1]??'');if(($prefix==='ab')!==($kind==='quantity_from')||($prefix==='bis')!==($kind==='quantity_up_to'))$this->fail('Staffelart stimmt nicht mit ihrer Quellbeschriftung überein.');
            if($type==='pallet_tier_up_to' && !($kind==='quantity_up_to'||($kind==='quantity'&&(int)$m[2]===1)))$this->fail('Ungültige Palettenobergrenze.');
            $quantity=$v=(int)$m[2];$canonical=$type==='pallet_tier_up_to'?($kind==='quantity_up_to'?'bis ':'').$quantity.' Pal.':(string)$quantity;
        }
        elseif(in_array($kind,['weight_up_to','collection_weight_up_to'],true)&&in_array($type,['weight_up_to_shipment','pallet_weight_unit','parcel_weight','parcel_countries'],true)&&preg_match('/^(?:(?:EWP|Einwegpalette)\s*[-–—]\s*)?(?:kg\s*)?(?:bis\s+|-\s*)?(\d+(?:[,.]\d{1,3})?)\s*(?:kg)?$/iuD',$label,$m)){$weight=$v=(float)str_replace(',','.',$m[1]);$canonical=($type==='pallet_weight_unit'?'EWP - ':'bis ').str_replace('.',',',(string)$weight).' kg';if($kind==='collection_weight_up_to'){if($type!=='parcel_countries')$this->fail('Rückholer nur bei Paket-Ländermatrizen.');$terminal=true;}}
        else $this->fail('Diese Staffel kann nicht sicher abgebildet werden: „'.$label.'“.');
        foreach(['quantity'=>$quantity,'weight_to_kg'=>$weight,'loading_meter'=>$ldm,'weight_from_kg'=>null] as $field=>$actual){
            if(($actual===null)!==($t[$field]===null)||($actual!==null&&abs((float)$t[$field]-$actual)>0.0000001))$this->fail('Staffelwert '.$field.' stimmt nicht mit der Quelle überein.');
        }
        if(!$terminal&&$v<=0)$this->fail('Staffelwert muss positiv sein.');return [$canonical,$v,$terminal];
    }
    private function canonical(string $type,array $zones,array $tiers,array $labels,array $prices,string $geography): string
    {
        $rows=[];
        if($type==='single_unit_price' && preg_match('/^pro (?:Bund|Paket)$/iuD',trim((string)($tiers[1]['label_cell']['t']??'')))){
            if(count($zones)!==1 || !in_array($geography,['region','country'],true) || count($labels[1]??[])!==1 || !preg_match('/^komplett Österreich$/iuD',$labels[1][0]))$this->fail('Der Stücktarif benötigt genau die Gebietsspalte „komplett Österreich“.');
            $rows[]=['Anzahl','komplett Österreich'];
            $rows[]=[trim($tiers[1]['label_cell']['t']),$prices[1][1]];
        }elseif($type==='single_unit_price'){
            $rows[]=array_map(static fn($n)=>'Zone '.$n,array_keys($zones));
            for($i=0;$i<max(array_map('count',$labels));$i++){$row=[];foreach($zones as $zn=>$z)$row[]=isset($labels[$zn][$i])?'PLZ '.(preg_replace('/^(?:PLZ\.?\s*|[A-Z]{1,2}-)/iu','',$labels[$zn][$i])??''):'';$rows[]=$row;}
            $rows[]=array_values($prices[1]);
        }elseif($type==='destination_quantity'){
            $rows[]=['PLZ',...array_map(static fn($t)=>$t['quantity'].' IBC',$tiers)];
            foreach($zones as $zn=>$zone){$row=[implode(' / ',$labels[$zn])];foreach($tiers as $ti=>$tier)$row[]=$prices[$ti][$zn];$rows[]=$row;}
        }elseif($type==='parcel_countries'){
            $last=end($tiers);
            if($last['kind']!=='collection_weight_up_to')$this->fail('Die ausdrücklich bezeichnete Rückholer-Spalte fehlt.');
            $column=$last['label_cell']['c'];$found=false;
            foreach($this->grid->grid as $cell){if($cell['c']===$column&&$cell['r']<$last['label_cell']['r']&&preg_match('/^Rückholer$/iuD',trim($cell['t'])))$found=true;}
            if(!$found)$this->fail('Rückholer ist in der Quelle nicht ausdrücklich bezeichnet.');
            $rows[]=[...array_fill(0,count($tiers),''),'Rückholer'];
            $rows[]=['Land',...array_column($tiers,'canonical')];
            foreach($zones as $zn=>$zone){$row=[implode(' / ',$labels[$zn])];foreach($tiers as $ti=>$tier)$row[]=$prices[$ti][$zn];$rows[]=$row;}

        }else{
            if($geography==='region'&&!in_array($type,['pallet_weight_unit','pallet_tier_up_to','weight_up_to_shipment'],true))$this->fail('Für diesen Matrixtyp unterstützt das bestehende Speicherformat keine Textzonen.');
            if(in_array($type,['pallet_weight_unit','pallet_tier_up_to'],true)&&$geography!=='region')$this->fail('Für diese Staffelart sind im bisherigen Import nur Textzonen vorgesehen.');
            $rows[]=[$type==='loading_meter'?'LDM':($type==='single_unit_price'?'':'AT'),...array_map(static fn($n)=>'Zone '.$n,array_keys($zones))];
            $max=max(array_map('count',$labels));
            for($i=0;$i<$max;$i++){$row=[''];foreach($zones as $zn=>$z)$row[]=preg_replace('/^(?:PLZ\.?\s*|[A-Z]{1,2}-)/iu','',$labels[$zn][$i]??'')??'';$rows[]=$row;}
            foreach($tiers as $ti=>$tier){$row=$type==='single_unit_price'?['']:[$tier['canonical']];foreach($zones as $zn=>$zone)$row[]=$prices[$ti][$zn];$rows[]=$row;}
        }
        $stream=fopen('php://temp','w+');foreach($rows as $row)fputcsv($stream,$row,"\t",'"','',"\n");rewind($stream);$text=stream_get_contents($stream);fclose($stream);return $text;
    }
    private function fail(string $message): never {throw new RuntimeException('Die Frachtmatrix konnte nicht sicher erkannt werden. Es wurden keine Daten importiert. '.$message,422);}
}
