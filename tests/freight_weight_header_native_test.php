<?php
declare(strict_types=1);
require __DIR__.'/freight_wp_native_pdf_test.php';
$weightRows=[];
foreach(['bis 3 kg','bis 5 kg','Rückholer · bis 31,5 kg'] as $i=>$label){
    $weightRows[]=freightPdfLine(['zone_id'=>801+$i,'zone_number'=>1+$i,'zone_name'=>$label,'zone_sort_order'=>$i,'row_label'=>'Österreich','net_price'=>10+$i]);
}
$GLOBALS['wpNativeRows']=['blocks'=>[$block],'freight'=>$weightRows];
foreach([true] as $withBlock){
    $GLOBALS['wpNativeRows']['blocks']=$withBlock?[$block]:[];
    $GLOBALS['wpNativeRows']['freight']=array_map(static fn($row)=>array_replace($row,['block_instance_id'=>$withBlock?120:null]),$weightRows);
    $bytes=$renderNativePdf();
    $path=tempnam(sys_get_temp_dir(),'weight-native-');file_put_contents($path,$bytes);
    try{
        exec('pdftotext '.escapeshellarg($path).' -',$lines,$code);$text=implode("\n",$lines);unset($lines);
        contactRoleAssert($code===0&&substr_count($text,'Zone bis')===3&&substr_count($text,'Rückholer')===1,'Native weight headings missing in '.($withBlock?'block':'fallback').' path.');
        contactRoleAssert(!str_contains($text,'· bis'),'Native PDF kept collection separator.');
    }finally{unlink($path);}
}
echo "Native OfferPdfService: actual block path weight headings passed\n";
