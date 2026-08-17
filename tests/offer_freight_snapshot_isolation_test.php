<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$source=file_get_contents($root.'/public/index.php');
$migration=file_get_contents($root.'/_database/migrations/239_offer_freight_snapshot_backfill.sql');
if($source===false||$migration===false){throw new RuntimeException('required source missing');}

$start=strpos($source,'function offer_pdf_freight_rows_for_block');
$end=strpos($source,'function offer_pdf_any_freight_rows_for_offer',$start);
$pdfBlock=substr($source,$start,$end-$start);
foreach(['offer_freight_rows_from_tariff_set','wenzel_freight_offer_matrix_snapshot_sync'] as $forbidden){
    if(str_contains($pdfBlock,$forbidden)){throw new RuntimeException('PDF must not use live global freight data: '.$forbidden);}
}

$readerStart=strpos($source,'function wenzel_freight_pdf_customer_matrix_rows');
$readerEnd=strpos($source,'function wenzel_freight_pdf_apply_offer_matrix_row_labels',$readerStart);
$reader=substr($source,$readerStart,$readerEnd-$readerStart);
foreach(['JOIN freight_tariff_sets','JOIN freight_tariff_zones'] as $forbidden){
    if(str_contains($reader,$forbidden)){throw new RuntimeException('snapshot reader still depends on legacy freight tables: '.$forbidden);}
}

$labelStart=strpos($source,'function wenzel_freight_pdf_apply_system_matrix_labels');
$labelEnd=strpos($source,'function offer_freight_matrix_groups',$labelStart);
$labelReader=substr($source,$labelStart,$labelEnd-$labelStart);
foreach(['freight_tariff_price_rows','freight_tariff_zones',"\$line['customer_matrix_row_label'] = \$label"] as $required){
    if(!str_contains($labelReader,$required)){throw new RuntimeException('system matrix label reader incomplete: '.$required);}
}
$renderStart=strpos($source,'function offer_pdf_freight_html');
$renderEnd=strpos($source,'function offer_pdf_matrix_html',$renderStart);
$renderBlock=substr($source,$renderStart,$renderEnd-$renderStart);
if(!str_contains($renderBlock,'wenzel_freight_pdf_apply_system_matrix_labels')){
    throw new RuntimeException('freight PDF must apply current system zone and row labels before rendering');
}

$basisStart=strpos($source,'function wenzel_freight_pdf_offer_basis_data');
$basisEnd=strpos($source,'function wenzel_freight_pdf_customer_matrix_id',$basisStart);
$basis=substr($source,$basisStart,$basisEnd-$basisStart);
if(str_contains($basis,'wenzel_freight_pdf_fill_missing_tariff_set_weight')){
    throw new RuntimeException('PDF metadata must not be completed from a global legacy tariff');
}

foreach(['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_freight_snapshot_migration_issues','missing_legacy_tariff_set','snapshot_without_cells'] as $required){
    if(!str_contains($migration,$required)){throw new RuntimeException('backfill migration incomplete: '.$required);}
}

echo "offer freight snapshot isolation test passed\n";
