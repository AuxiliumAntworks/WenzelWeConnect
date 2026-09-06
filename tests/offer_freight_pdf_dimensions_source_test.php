<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
$pdfSource = file_get_contents($root.'/public/index.php');
$rendererSource = file_get_contents($root.'/app/Views/OfferFreightPdfRenderer.php');
$dataSource = file_get_contents($root.'/app/Services/OfferFreightPdfDataService.php');
$saveSource = file_get_contents($root.'/app/Services/OfferFreightSaveService.php');
$viewSource = file_get_contents($root.'/app/Views/offers/freight.php');

if (!is_string($pdfSource) || !is_string($saveSource) || !is_string($viewSource)) {
    throw new RuntimeException('freight dimension sources unavailable');
}

$pdfBlock = $rendererSource;
$materializeStart = strpos($pdfSource, 'function wenzel_offer_freight_matrix_materialize');
$materializeEnd = strpos($pdfSource, 'function wenzel_freight_pallet_height_label', $materializeStart);
$materializeBlock = substr($pdfSource, $materializeStart, $materializeEnd - $materializeStart);
$mergeBlock = $dataSource;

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

// Rendering resolves dimensions from the offer instance and assistant fallback,
// while preserving values that are missing instead of consulting pallet masters.
freightPdfSeed();
$basis = App\Services\OfferFreightPdfDataService::offerBasisData($contactPdo,10,120,['freight_matrix_basis_pallet_length_cm'=>'200']);
orderingAssertSame('200',$basis['freight_matrix_basis_pallet_length_cm'],'Explicit dimension lost precedence over assistant fallback.');
orderingAssertSame('80',$basis['freight_matrix_basis_pallet_width_cm'],'Saved assistant width fallback disappeared.');
logisticsTestData(120,['freight_matrix_basis_pallet_length_cm'=>'125','freight_matrix_assistant_length_cm'=>'300','freight_matrix_assistant_width_cm'=>'85']);
$basis = App\Services\OfferFreightPdfDataService::offerBasisData($contactPdo,10,120,['freight_matrix_basis_pallet_length_cm'=>'200']);
orderingAssertSame('125',$basis['freight_matrix_basis_pallet_length_cm'],'Stored offer dimension lost precedence over passed data.');
orderingAssertSame('85',$basis['freight_matrix_basis_pallet_width_cm'],'Stored assistant width was ignored.');
$rows = App\Services\OfferFreightPdfDataService::customerMatrixRows($contactPdo,10,120,50);
$html = App\Views\OfferFreightPdfRenderer::html(App\Services\OfferFreightPdfDataService::prepare($rows,120,[],10));
contactRoleAssert(str_contains($html,'Abmessungen: 125 × 85 cm') && !str_contains($html,'999'),'PDF used dimensions from global matrix/pallet data.');
logisticsTestData(120,[]);
$contactPdo->exec("UPDATE offer_freight_matrices SET weight_from_kg=NULL,weight_to_kg=NULL,height_cm=NULL WHERE id=1");
$html = App\Views\OfferFreightPdfRenderer::html(App\Services\OfferFreightPdfDataService::prepare($rows,120,[],10));
contactRoleAssert(!str_contains($html,'Abmessungen:') && !str_contains($html,'Gewicht:') && !str_contains($html,'Palettenhöhe:'),'Missing offer data was completed from catalog or freight-row metadata.');
echo "offer freight PDF dimensions source test passed\n";
