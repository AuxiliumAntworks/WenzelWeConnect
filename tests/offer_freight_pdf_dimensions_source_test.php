<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$pdfSource = file_get_contents($root.'/public/index.php');
$saveSource = file_get_contents($root.'/app/Services/OfferFreightSaveService.php');
$viewSource = file_get_contents($root.'/app/Views/offers/freight.php');

if (!is_string($pdfSource) || !is_string($saveSource) || !is_string($viewSource)) {
    throw new RuntimeException('freight dimension sources unavailable');
}

$pdfStart = strpos($pdfSource, 'function offer_pdf_freight_html');
$pdfEnd = strpos($pdfSource, 'function render_offer_pdf_mpdf', $pdfStart);
$pdfBlock = substr($pdfSource, $pdfStart, $pdfEnd - $pdfStart);
$materializeStart = strpos($pdfSource, 'function wenzel_offer_freight_matrix_materialize');
$materializeEnd = strpos($pdfSource, 'function wenzel_freight_pallet_height_label', $materializeStart);
$materializeBlock = substr($pdfSource, $materializeStart, $materializeEnd - $materializeStart);
$mergeStart = strpos($pdfSource, 'function wenzel_freight_pdf_merge_offer_block_basis_data');
$mergeEnd = strpos($pdfSource, 'function wenzel_freight_pdf_offer_basis_data', $mergeStart);
$mergeBlock = substr($pdfSource, $mergeStart, $mergeEnd - $mergeStart);

foreach (['freight_matrix_basis_pallet_length_cm', 'freight_matrix_basis_pallet_width_cm', 'Abmessungen:'] as $required) {
    if (!str_contains($pdfBlock, $required)) {
        throw new RuntimeException('PDF dimension output missing: '.$required);
    }
}
if (str_contains($pdfBlock, 'freight_pallet_types')) {
    throw new RuntimeException('PDF dimensions must not be read from loading-equipment master data');
}
foreach (['freight_matrix_assistant_length_cm', 'freight_matrix_assistant_width_cm'] as $field) {
    if (!str_contains($mergeBlock, $field)) {
        throw new RuntimeException('existing offer block dimension fallback missing: '.$field);
    }
}
if (str_contains($materializeBlock, "matrixSet['pallet_length_cm']") || str_contains($materializeBlock, "matrixSet['pallet_width_cm']")) {
    throw new RuntimeException('materialization must not source dimensions from matrix/loading-equipment data');
}

foreach (['matrix_basis_pallet_length_cm', 'matrix_basis_pallet_width_cm'] as $field) {
    if (!str_contains($viewSource, 'name="'.$field.'"') || !str_contains($saveSource, "'freight_matrix_basis_pallet_".str_replace('matrix_basis_pallet_', '', $field)."'")) {
        throw new RuntimeException('offer block dimension field is not persisted: '.$field);
    }
}
foreach (['freight_matrix_basis_pallet_length_cm', 'freight_matrix_basis_pallet_width_cm'] as $field) {
    if (substr_count($saveSource, "'".$field."'") < 2) {
        throw new RuntimeException('assistant dimensions are not normalized into offer block basis data: '.$field);
    }
}

echo "offer freight PDF dimensions source test passed\n";
