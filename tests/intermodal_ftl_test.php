<?php
declare(strict_types=1);
require __DIR__.'/intermodal_fixed_connections_test.php';

use App\Services\IntermodalFtlService as Ftl;
use App\Services\IntermodalBlockService as FtlBlock;
use App\Services\IntermodalMapService as FtlMap;
use App\Services\IntermodalRenderer as FtlRenderer;
use App\Services\OfferFreightSpotService as Freight;

$ftlPost=[
    'intermodal_connection_id'=>$c,'intermodal_ftl_present'=>1,
    'intermodal_map_setting_present'=>1,
    'intermodal_ftl'=>['quantity'=>'2','trailer'=>'Megatrailer ÖBB','loading_type'=>'other','loading_type_other'=>'Kran mit Traverse',
        'description'=>'Maschinen & Zubehör','price'=>'1.250,50','adr'=>1,'aviso'=>1,'pallet_exchange'=>1,
        'service_date_from'=>'2026-09-20','service_date_to'=>'2026-09-22','transit_time'=>'2 Werktage',
        'show_unit_price_pdf'=>1,'show_total_price_pdf'=>1],
    'intermodal_additional_pickup'=>[['name'=>'Abholung Süd','street'=>'Übergabe 5','zip'=>'01234','city'=>'Wels','country'=>'AT','latitude'=>89],['name'=>'Abholung Mitte','street'=>'Straße 6','city'=>'Linz','country'=>'AT']],
    'intermodal_additional_delivery'=>[['name'=>'Zustellung Nord','street'=>'Zielstraße 8','city'=>'Wien','country'=>'AT']],
];
$ftlCalls=[];
$geoFtl=function($query,$country)use(&$ftlCalls){$ftlCalls[]=$query;return ['ok'=>true,'lat'=>48.01,'lng'=>14.02];};
$saved=(new FtlBlock())->saveData($pdo,$data,$ftlPost,$geoFtl);
must(count($ftlCalls)===3,'Geocode all additional FTL stops');
must($saved['rail_connection']===$snapshot,'FTL changes preserve the saved rail version');
must($saved['additional_stops']['pickup'][0]['zip']==='01234','Postal zero retained');
must((float)$saved['additional_stops']['pickup'][0]['latitude']===48.01,'Posted coordinates ignored');
$freight=Ftl::freightData($saved);$row=$freight['spot_rows'][0];
must($row['spot_type']==='ftl' && $row['loading_unit_label']==='Megatrailer ÖBB','Uses regular FTL normalization');
must(Freight::totalPrice($row)===2501.0,'Shared FTL quantity times price calculation');
must(count($row['sender_stops'])===3 && count($row['recipient_stops'])===2,'Multiple FTL addresses reach PDF data');
must($row['adr']==='1' && $row['aviso']==='1' && $row['b2c']==='0','FTL option flags retained');
$ordered=FtlMap::orderedStations($saved);
must(array_column($ordered,'key')===['pickup','pickup_1','pickup_2','terminal_0','terminal_1','terminal_2','delivery','delivery_1'],'All road stops surround the rail leg in order');
must(array_column($ordered,'mode_after')===['road','road','road','rail','rail','road','road',''],'Only the actual railway section uses rail routing');
$html=FtlRenderer::pdfHtml($saved);$plain=FtlRenderer::plain($saved);
foreach (['Megatrailer ÖBB','Abholung Süd','Zustellung Nord','Terminal Mitte','Kran mit Traverse','ADR','Aviso','2.501,00'] as $expected) {
    must(str_contains($html,$expected),'PDF includes '.$expected);
}
must(str_contains($plain,'Megatrailer ÖBB') && str_contains($plain,'Terminal Mitte'),'Plain output contains FTL load and rail itinerary');
must(!str_contains($html,'<svg') && !str_contains($html,'Kartendaten'),'PDF map toggle remains effective');
$pdfEngine=new \Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intermodal-test','default_font'=>'dejavusans']);
$pdfEngine->WriteHTML($html);$pdfBytes=$pdfEngine->Output('', 'S');must(str_starts_with($pdfBytes,'%PDF-'),'FTL plus rail renders through mPDF');
file_put_contents(sys_get_temp_dir().'/weconnect-intermodal-ftl.pdf',$pdfBytes);
$repeat=(new FtlBlock())->saveData($pdo,$saved,$ftlPost,$geoFtl);must(count($ftlCalls)===3,'Unchanged extra addresses reuse geocoding');
$changed=$ftlPost;$changed['intermodal_additional_pickup'][0]['street']='Unbekannt';
$failed=(new FtlBlock())->saveData($pdo,$saved,$changed,fn()=>['ok'=>false]);
must($failed['additional_stops']['pickup'][0]['latitude']==='','Changed unknown extra address clears old position');
$clear=$ftlPost;$clear['intermodal_additional_pickup']=[];$clear['intermodal_additional_delivery']=[];
unset($clear['intermodal_ftl']['adr'],$clear['intermodal_ftl']['show_unit_price_pdf'],$clear['intermodal_ftl']['show_total_price_pdf']);
$cleared=(new FtlBlock())->saveData($pdo,$saved,$clear,$geoFtl);
must(!$cleared['additional_stops']['pickup'] && $cleared['ftl']['adr']==='0','Removal and unchecked options persist');
$hidden=FtlRenderer::pdfHtml($cleared);
must(!str_contains($hidden,'2.501,00') && !str_contains($hidden,'1.250,50'),'Both FTL price visibility switches respected');
foreach (['quantity'=>'0','price'=>'falsch','loading_type_other'=>''] as $field=>$value) {
    $invalid=$ftlPost;$invalid['intermodal_ftl'][$field]=$value;
    rejects(fn()=>(new FtlBlock())->saveData($pdo,$saved,$invalid,$geoFtl),$field==='quantity'?'positive':($field==='price'?'Zahlen':'Beladungsart'));
}
must(!isset($data['ftl']),'Existing blocks are not silently rewritten');
echo "intermodal FTL tests passed\n";
