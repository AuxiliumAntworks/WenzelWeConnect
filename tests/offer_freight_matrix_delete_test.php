<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root.'/app/Services/OfferFreightSaveService.php');
$view = file_get_contents($root.'/app/Views/offers/freight.php');

if (!is_string($service) || !is_string($view)) {
    throw new RuntimeException('offer freight matrix delete sources unavailable');
}

foreach (['delete_offer_matrix', 'private function deleteOfferMatrix', 'offer_freight_matrix_cells', 'offer_freight_matrix_rows', 'offer_freight_matrices', 'offer_freight_price_adjustments', 'offer_freight_tariff_lines', 'beginTransaction()', 'rollBack()'] as $required) {
    if (!str_contains($service, $required)) {
        throw new RuntimeException('offer matrix deletion is incomplete: '.$required);
    }
}
if (!str_contains($service, "block_instance_id=:block_instance_id")
    || !str_contains($service, "block_instance_id IS NULL")) {
    throw new RuntimeException('offer matrix deletion must remain scoped to the current offer block');
}
if (!str_contains($view, 'name="matrix_submit_action" value="delete_offer_matrix"')
    || !str_contains($view, '> Matrix löschen</button>')
    || !str_contains($view, 'Die zentrale Tarifmatrix bleibt erhalten.')
    || !str_contains($view, 'form="customerMatrixForm"')) {
    throw new RuntimeException('offer matrix delete action or safety confirmation missing');
}

echo "offer freight matrix delete test passed\n";
