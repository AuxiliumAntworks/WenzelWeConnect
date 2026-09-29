<?php
declare(strict_types=1);
$e=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$text=static fn(string $value):string=>nl2br($e($value));
$number=static function(float $value,int $digits=2):string{
    if($digits===3){
        if(abs($value-round($value))<0.0005)$digits=0;
        elseif(abs($value-round($value,2))<0.0005)$digits=2;
    }
    return number_format($value,$digits,',','.');
};
$itemTable=static function(array $items,string $currency)use($e,$text,$number):string{
    if(!$items)return '';
    $html='<table class="data offer-legacy-items" style="width:100%;table-layout:fixed;border-collapse:collapse"><colgroup><col style="width:45%"><col style="width:12%"><col style="width:13%"><col style="width:15%"><col style="width:15%"></colgroup><thead><tr><th>Position</th><th style="text-align:right">Menge</th><th>Einheit</th><th style="text-align:right">Einzelpreis</th><th style="text-align:right">Summe</th></tr></thead><tbody>';
    foreach($items as $item){
        $description=trim((string)$item['description']);$label=$e((string)$item['title']);
        if($item['is_optional']||$item['item_type']==='optional')$label.=' <span class="muted">(optional)</span>';
        if($item['item_type']==='text'){$html.='<tr><td colspan="5"><strong>'.$label.'</strong>'.($description!==''?'<br><span class="muted">'.$text($description).'</span>':'').'</td></tr>';continue;}
        $html.='<tr><td><strong>'.$label.'</strong>'.($description!==''?'<br><span class="muted">'.$text($description).'</span>':'').'</td>';
        if($item['item_type']==='subtotal')$html.='<td></td><td></td><td></td>';
        else $html.='<td style="text-align:right">'.$number((float)$item['quantity'],3).'</td><td>'.$e((string)$item['unit']).'</td><td style="text-align:right">'.$number((float)$item['unit_price']).' '.$e($currency).'</td>';
        $html.='<td style="text-align:right"><strong>'.$number((float)$item['net_total']).' '.$e($currency).'</strong></td></tr>';
    }
    return $html.'</tbody></table>';
};
$html='';
if($legacy['groups']||$legacy['unassigned_items']){
    $html.='<h3>Angebotspositionen</h3>';
    foreach($legacy['groups'] as $group){$section=$group['section'];$html.='<div style="page-break-inside:avoid"><h4 style="margin:4mm 0 1.5mm 0">'.$e($section['title']).'</h4>'.(trim($section['description'])!==''?'<div class="muted">'.$text($section['description']).'</div>':'').$itemTable($group['items'],$legacy['currency']).'</div>';}
    if($legacy['unassigned_items'])$html.=($legacy['groups']?'<h4 style="margin:4mm 0 1.5mm 0">Weitere Positionen</h4>':'').$itemTable($legacy['unassigned_items'],$legacy['currency']);
}
if($legacy['locations']){
    $roles=['pickup'=>'Abholung','delivery'=>'Zustellung','both'=>'Abholung und Zustellung'];
    $html.='<table class="data offer-legacy-locations" style="width:100%;table-layout:fixed;border-collapse:collapse"><colgroup><col style="width:24%"><col style="width:48%"><col style="width:28%"></colgroup><thead><tr><th colspan="3" style="border:0;padding:8mm 0 3mm 0"><h3 style="margin:0">Abhol- und Lieferorte</h3></th></tr><tr><th>Rolle</th><th>Adresse</th><th>Kontakt / Zeitfenster</th></tr></thead><tbody>';
    foreach($legacy['locations'] as $location){
        $address=array_values(array_filter([trim($location['name']),trim($location['street']),trim($location['zip'].' '.$location['city']),trim($location['country_name'])],static fn($value)=>$value!==''));
        $details=array_values(array_filter([trim($location['contact_name']),trim($location['time_window'])],static fn($value)=>$value!==''));
        $html.='<tr><td>'.$e($roles[$location['role']]).'</td><td>'.implode('<br>',array_map($e,$address)).'</td><td>'.($details?implode('<br>',array_map($e,$details)):'—').'</td></tr>';
    }
    $html.='</tbody></table>';
}
echo $html;
