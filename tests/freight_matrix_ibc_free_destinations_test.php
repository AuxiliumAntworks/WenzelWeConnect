<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_ibc_destinations_test.php';
use App\Services\FreightMatrixImportSelection as Import;
$source=file_get_contents(__DIR__.'/fixtures/freight_matrix_ibc_destinations_de_at.tsv');
$case=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ibc_destinations_de_at_expected.json'),true,512,JSON_THROW_ON_ERROR);
$flat=[];foreach(explode("\n",trim($source)) as $line)foreach(explode("\t",$line) as $cell)$flat[]=$cell;
$chat=implode("\n\n| &#x20;&#x20;&#x20; |\n| ------------------ |\n\n",$flat);
foreach([$source,$chat,str_replace("\t",';',$source)] as $input) {
    $result=Import::validate($input,'VP');
    destinationCheck($result['ok'],implode('; ',$result['errors']));
    destinationCheck($result['row_count']===10&&$result['price_count']===50,'New source dimensions.');
    destinationCheck(array_column($result['metadata']['destinations'],'label')===$case['labels'],'New source headings.');
    foreach($result['rows'] as $i=>$row)foreach($case['prices'] as $j=>$prices)destinationCheck((float)$row['prices'][$j+1]===(float)$prices[$i],'New shipment total changed.');
}
$labels=['Lager Süd / Tor 2','GB-SW1A 1AA','NL-0123 AB','München & Umgebung <West>','Werk "Nord"; Rampe | 3','01234','XY-12345','SL-4273','jp-100-0001','北京配送中心',str_repeat('Ä',120)];
foreach($labels as $label) {
    foreach(["\t",';','flat','markdown'] as $format) {
        $escaped=htmlspecialchars($label,ENT_QUOTES,'UTF-8');
        $input=match($format) {
            'flat'=>"PLZ\n1 IBC\n".$escaped."\n€ 123,45",
            'markdown'=>"| PLZ | 1 IBC |\n| --- | --- |\n| ".str_replace('|','&#124;',$escaped)." | € 123,45 |",
            default=>'PLZ'.$format.'1 IBC'."\n".'"'.str_replace('"','""',$label).'"'.$format.'€ 123,45',
        };
        $result=Import::validate($input,'VP');
        destinationCheck($result['ok'],"Label $label / $format: ".implode('; ',$result['errors']));
        destinationCheck($result['metadata']['destinations'][1]['label']===$label,'Label changed: '.$label);
        destinationCheck($result['rows'][0]['prices'][1]===123.45,'Free label total changed.');
    }
}
foreach(['',str_repeat('Ä',121),"Ort\x01West"] as $label)destinationCheck(!Import::validate("PLZ\t1 IBC\n$label\t1,00",'VP')['ok'],'Invalid label accepted.');
destinationCheck(!Import::validate("PLZ\t1 IBC\nLager Süd\t1,00\nlager süd\t2,00",'VP')['ok'],'Case duplicate accepted.');
$free=Import::validate("PLZ\t1 IBC\nLager Süd\t1,00\nXY-12345\t2,00",'VP');
destinationCheck(array_column($free['metadata']['destinations'],'country_code')===['',''],'Country guessed for free label.');
$known=Import::validate("PLZ\t1 IBC\nGB-SW1A 1AA\t1,00\nNL-0123 AB\t2,00",'VP');
destinationCheck(array_column($known['metadata']['destinations'],'country_code')===['GB','NL'],'Explicit country metadata lost.');
echo "Free destinations: all 50 new totals, arbitrary labels/countries/postcode lengths, Unicode, separators, quotes, escaped markup, leading zeros and validation passed\n";
