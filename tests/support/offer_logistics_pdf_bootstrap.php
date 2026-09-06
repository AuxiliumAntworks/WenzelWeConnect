<?php
declare(strict_types=1);
require_once __DIR__.'/offer_pdf_generation_bootstrap.php';

function logisticsPdfBlock(int $id, string $code, string $number, int $parent = 0, array $data = [], array $extra = []): array {
    return pdfDocumentTestBlock($code, 'Baustein '.$id, 'free_text', $data, $extra + [
        'id'=>$id, 'offer_id'=>10, 'display_number'=>$number, 'structure_parent_id'=>$parent,
        'document_sort_order'=>$id, 'sort_order'=>$id, 'content'=>'',
    ]);
}

function logisticsPdfGroups(): array {
    return [
        logisticsPdfBlock(100,'logistics.services','1',0,[],['title'=>'Logistik Nord']),
        logisticsPdfBlock(110,'route.destinations','1.1',100,[],['title'=>'Ziel Nord','content'=>pdfGenerationTestText('Empfänger Nord: Grüße aus Österreich.')]),
        logisticsPdfBlock(200,'logistics.services','2',0,[],['title'=>'Logistik Süd']),
        logisticsPdfBlock(210,'route.destinations','2.1',200,[],['title'=>'Ziel Süd','content'=>pdfGenerationTestText('Empfänger Süd: Dąbek &amp; Åström.')]),
        logisticsPdfBlock(300,'custom.text','3',0,[],['title'=>'Eigenständiger Hinweis','content'=>pdfGenerationTestText('Schlussbemerkung außerhalb der Gruppen.')]),
    ];
}

function logisticsPdfSpot(int $count = 100, string $description = 'Tagespreise für Österreich'): array {
    $rows = [];
    for ($i=1; $i<=$count; $i++) {
        $rows[] = ['spot_type'=>'ltl','relation_id'=>'north','sender_city'=>'Graz','recipient_city'=>'Wien',
            'description'=>sprintf('Position %03d Grüße',$i),'quantity'=>'1','price'=>'100',
            'loading_unit_code'=>'euro_pallet','loading_unit_label'=>'Europalette','weight_kg'=>'100'];
    }
    return logisticsPdfBlock(120,'freight.spot','1.2',100,[
        'spot_rows'=>$rows,'spot_service_description'=>$description,
    ],['title'=>'Tagespreise','config_json'=>['editor'=>'freight_spot']]);
}
