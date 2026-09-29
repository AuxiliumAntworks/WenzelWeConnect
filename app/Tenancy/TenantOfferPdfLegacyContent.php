<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\ViewRenderer;
use DomainException;

/** Validates and renders saved offer rows that predate the document-block model. */
final class TenantOfferPdfLegacyContent
{
    public function prepare(array $stand,array $selectedMatrixStand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        TenantOfferPdfLayout::assertStand($selectedMatrixStand);
        if((int)$stand['tenant_id']!==(int)$selectedMatrixStand['tenant_id']||(int)$stand['offer_id']!==(int)$selectedMatrixStand['offer_id']){
            throw new DomainException('Inkonsistenter Altpositionsstand.');
        }
        $content=$stand['content'];$selected=$selectedMatrixStand['content'];$offerId=(int)$stand['offer_id'];
        foreach(['offer_sections','offer_items','offer_freight_tariff_lines','offer_freight_price_adjustments','offer_locations'] as $table){
            if(isset($content[$table])&&!is_array($content[$table]))throw new DomainException('Ungültiger Angebotsbestand: '.$table);
        }
        $sections=$this->sections($content['offer_sections']??[],$offerId);
        $items=$this->items($content['offer_items']??[],$sections,$offerId);
        $locations=$this->locations($content['offer_locations']??[],$stand['destination_countries']??[],$offerId);
        $this->freightLines(
            $content['offer_freight_tariff_lines']??[],
            $selected['offer_freight_matrix_cells']??[],
            $content['offer_block_instances']??[],
            $offerId
        );
        $this->adjustments($content['offer_freight_price_adjustments']??[],$content,$offerId);
        $currency=strtoupper(trim((string)($content['offer']['currency']??'')));
        if($items&&!preg_match('/^[A-Z]{3}$/D',$currency))throw new DomainException('Währung der Angebotspositionen fehlt oder ist ungültig.');
        $grouped=[];
        foreach($sections as $id=>$section)$grouped[$id]=['section'=>$section,'items'=>[]];
        $unassigned=[];
        foreach($items as $item){$section=(int)$item['section_id'];if($section>0)$grouped[$section]['items'][]=$item;else $unassigned[]=$item;}
        foreach($grouped as $id=>$group)if(!$group['items'])unset($grouped[$id]);
        return ['currency'=>$currency,'groups'=>array_values($grouped),'unassigned_items'=>$unassigned,'locations'=>$locations];
    }

    public function render(array $stand,array $prepared): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        if(!$prepared['groups']&&!$prepared['unassigned_items']&&!$prepared['locations'])return '';
        return (new ViewRenderer())->render('offers/pdf/legacy-content',['legacy'=>$prepared]);
    }

    private function sections(array $rows,int $offerId): array
    {
        if(count($rows)>500)throw new DomainException('Zu viele gespeicherte Angebotsabschnitte.');
        $result=[];
        foreach($rows as $row){
            if(!is_array($row))throw new DomainException('Ungültiger Angebotsabschnitt.');
            $id=$this->id($row['id']??null);$this->offer($row,$offerId);
            if(isset($result[$id]))throw new DomainException('Doppelter Angebotsabschnitt.');
            $title=$this->text($row['title']??'',220,'Angebotsabschnitt');
            if(trim($title)==='')throw new DomainException('Bezeichnung des Angebotsabschnitts fehlt.');
            $result[$id]=['id'=>$id,'title'=>$title,'description'=>$this->text($row['description']??'',20000,'Abschnittsbeschreibung'),'sort_order'=>$this->sort($row['sort_order']??100)];
        }
        uasort($result,static fn($a,$b)=>$a['sort_order']<=>$b['sort_order']?:$a['id']<=>$b['id']);
        return $result;
    }

    private function items(array $rows,array $sections,int $offerId): array
    {
        if(count($rows)>2000)throw new DomainException('Zu viele gespeicherte Angebotspositionen.');
        $result=[];$seen=[];
        foreach($rows as $row){
            if(!is_array($row))throw new DomainException('Ungültige Angebotsposition.');
            $id=$this->id($row['id']??null);$this->offer($row,$offerId);
            if(isset($seen[$id]))throw new DomainException('Doppelte Angebotsposition.');$seen[$id]=true;
            $section=$this->optionalId($row['section_id']??null);
            if($section>0&&!isset($sections[$section]))throw new DomainException('Angebotsposition verweist auf einen fehlenden Abschnitt.');
            $type=trim((string)($row['item_type']??'position'));
            if(!in_array($type,['position','text','subtotal','optional'],true))throw new DomainException('Ungültiger Angebotspositionstyp.');
            $title=$this->text($row['title']??'',240,'Positionsbezeichnung');
            if(trim($title)==='')throw new DomainException('Bezeichnung der Angebotsposition fehlt.');
            $optional=$row['is_optional']??($type==='optional'?1:0);
            if(!in_array($optional,[0,1,'0','1',false,true],true))throw new DomainException('Ungültiger Optionalstatus der Angebotsposition.');
            $calculation=$this->text($row['calculation_json']??'',1048576,'Positionskalkulation');
            if(trim($calculation)!==''){
                try{json_decode($calculation,true,128,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige gespeicherte Positionskalkulation.',0,$error);}
            }
            $result[]=['id'=>$id,'section_id'=>$section,'item_type'=>$type,'title'=>$title,
                'description'=>$this->text($row['description']??'',100000,'Positionsbeschreibung'),
                'quantity'=>$this->number($row['quantity']??0,'Positionsmenge'),'unit'=>$this->text($row['unit']??'',40,'Positionseinheit'),
                'unit_price'=>$this->number($row['unit_price']??0,'Positionspreis'),'discount_percent'=>$this->number($row['discount_percent']??0,'Positionsrabatt'),
                'net_total'=>$this->number($row['net_total']??0,'Positionssumme'),'is_optional'=>(bool)$optional,'sort_order'=>$this->sort($row['sort_order']??100)];
        }
        usort($result,static fn($a,$b)=>$a['sort_order']<=>$b['sort_order']?:$a['id']<=>$b['id']);
        return $result;
    }

    private function locations(array $rows,array $countries,int $offerId): array
    {
        if(count($rows)>500)throw new DomainException('Zu viele gespeicherte Angebotsstandorte.');
        $result=[];$seen=[];
        foreach($rows as $row){
            if(!is_array($row))throw new DomainException('Ungültiger Angebotsstandort.');
            $id=$this->id($row['id']??null);$this->offer($row,$offerId);
            if(isset($seen[$id]))throw new DomainException('Doppelter Angebotsstandort.');$seen[$id]=true;
            $role=trim((string)($row['location_role']??'delivery'));
            if(!in_array($role,['pickup','delivery','both'],true))throw new DomainException('Ungültige Standortrolle.');
            $country=strtoupper(trim($this->text($row['country_code']??'',2,'Standortland')));
            if(!preg_match('/^[A-Z]{2}$/D',$country)||!isset($countries[$country])||!is_string($countries[$country])||trim($countries[$country])==='')throw new DomainException('Erfasster Ländername für Angebotsstandort fehlt.');
            $result[]=['id'=>$id,'role'=>$role,'name'=>$this->text($row['name']??'',180,'Standortname'),
                'street'=>$this->text($row['street']??'',180,'Standortstraße'),'zip'=>$this->text($row['zip']??'',20,'Standort-PLZ'),
                'city'=>$this->text($row['city']??'',120,'Standortort'),'country_name'=>trim($countries[$country]),
                'contact_name'=>$this->text($row['contact_name']??'',160,'Standortkontakt'),'time_window'=>$this->text($row['time_window']??'',120,'Standortzeitfenster'),
                'sort_order'=>$this->sort($row['sort_order']??100)];
        }
        usort($result,static fn($a,$b)=>$a['sort_order']<=>$b['sort_order']?:$a['id']<=>$b['id']);
        return $result;
    }

    private function freightLines(array $rows,array $cells,array $blocks,int $offerId): void
    {
        if(count($rows)>10000)throw new DomainException('Zu viele gespeicherte Frachtpositionen.');
        if(!is_array($cells))throw new DomainException('Ungültiger ausgewählter Matrixstand.');
        $enabled=[];
        foreach($blocks as $block){
            if(!is_array($block))throw new DomainException('Ungültiger Angebotsbaustein.');
            $id=$this->id($block['id']??null);$this->offer($block,$offerId);
            if(isset($enabled[$id]))throw new DomainException('Doppelter Angebotsbaustein.');
            $enabled[$id]=(int)($block['is_enabled']??1)===1;
        }
        $lines=[];$required=[];
        foreach($rows as $row){
            if(!is_array($row))throw new DomainException('Ungültige gespeicherte Frachtposition.');
            $id=$this->id($row['id']??null);$this->offer($row,$offerId);
            if(isset($lines[$id]))throw new DomainException('Doppelte gespeicherte Frachtposition.');
            $block=$this->optionalId($row['block_instance_id']??null);
            if($block>0&&!array_key_exists($block,$enabled))throw new DomainException('Frachtposition verweist auf einen fehlenden Baustein.');
            foreach(['route_label'=>220,'from_text'=>220,'to_text'=>220,'note'=>100000] as $field=>$limit)$this->text($row[$field]??'',$limit,'Frachtposition');
            foreach(['pallet_count','quantity','net_price','net_total'] as $field)$this->number($row[$field]??0,'Frachtpositionswert');
            $lines[$id]=true;
            if($block===0||$enabled[$block])$required[$id]=true;
        }
        $represented=[];
        foreach($cells as $cell){
            if(!is_array($cell))throw new DomainException('Ungültige ausgewählte Matrixzelle.');
            $id=$this->optionalId($cell['source_offer_line_id']??null);
            if(!$id)continue;
            if(!isset($lines[$id])||isset($represented[$id]))throw new DomainException('Ausgewählte Matrix verweist nicht eindeutig auf ihre Frachtposition.');
            $represented[$id]=true;
        }
        foreach($represented as $id=>$_)if(!isset($required[$id]))throw new DomainException('Ausgewählte Matrix verweist auf eine deaktivierte Frachtposition.');
        if(count($represented)!==count($required))throw new DomainException('Gespeicherter Matrixstand ist für die aktiven Angebots-Frachtpositionen unvollständig.');
    }

    private function adjustments(array $rows,array $content,int $offerId): void
    {
        if(count($rows)>5000)throw new DomainException('Zu viele gespeicherte Preisänderungen.');
        $matrices=[];foreach($content['offer_freight_matrices']??[] as $matrix)if(is_array($matrix)&&isset($matrix['id']))$matrices[(int)$matrix['id']]=true;
        $blocks=[];foreach($content['offer_block_instances']??[] as $block)if(is_array($block)&&isset($block['id']))$blocks[(int)$block['id']]=true;
        $seen=[];
        foreach($rows as $row){
            if(!is_array($row))throw new DomainException('Ungültige gespeicherte Preisänderung.');
            $id=$this->id($row['id']??null);$this->offer($row,$offerId);
            if(isset($seen[$id]))throw new DomainException('Doppelte gespeicherte Preisänderung.');$seen[$id]=true;
            $matrix=$this->optionalId($row['offer_matrix_id']??null);$block=$this->optionalId($row['block_instance_id']??null);
            if($matrix&&!isset($matrices[$matrix]))throw new DomainException('Preisänderung verweist auf einen fehlenden Matrixstand.');
            if($block&&!isset($blocks[$block]))throw new DomainException('Preisänderung verweist auf einen fehlenden Baustein.');
            $type=$this->text($row['adjustment_type']??'',40,'Preisänderungstyp');if(trim($type)==='')throw new DomainException('Preisänderungstyp fehlt.');
            foreach(['percent_value','amount_value'] as $field)if(isset($row[$field])&&$row[$field]!==null&&$row[$field]!=='')$this->number($row[$field],'Preisänderungswert');
            foreach(['zone_ids','zone_numbers','note'] as $field)$this->text($row[$field]??'',$field==='note'?100000:1000000,'Preisänderung');
        }
    }

    private function offer(array $row,int $offerId): void
    {
        if((int)($row['offer_id']??0)!==$offerId)throw new DomainException('Angebotsbestand gehört zu einem anderen Angebot.');
    }

    private function id(mixed $value): int
    {
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new DomainException('Ungültige ID im Angebotsstand.');return $id;
    }

    private function optionalId(mixed $value): int
    {
        if($value===null||$value===''||$value===0||$value==='0')return 0;return $this->id($value);
    }

    private function sort(mixed $value): int
    {
        $sort=filter_var($value,FILTER_VALIDATE_INT);if($sort===false||$sort<0||$sort>1000000)throw new DomainException('Ungültige Sortierung im Angebotsstand.');return $sort;
    }

    private function number(mixed $value,string $label): float
    {
        if(!is_scalar($value)||!is_numeric((string)$value))throw new DomainException('Ungültiger '.$label.'.');
        $number=(float)$value;if(!is_finite($number)||abs($number)>1000000000000)throw new DomainException('Ungültiger '.$label.'.');return $number;
    }

    private function text(mixed $value,int $limit,string $label): string
    {
        if($value===null)return '';
        if(!is_scalar($value))throw new DomainException('Ungültiger '.$label.'.');$text=(string)$value;
        if(strlen($text)>$limit||!mb_check_encoding($text,'UTF-8'))throw new DomainException('Ungültiger '.$label.'.');return $text;
    }
}
