<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferSettingsController.php');
$legacy = file_get_contents($root.'/public/index.php');
$saveService = file_get_contents($root.'/app/Services/OfferFreightSaveService.php');
$view = file_get_contents($root.'/app/Views/offers/freight.php');
$templateView = file_get_contents($root.'/app/Views/offers/freight-template.php');
$routes = file_get_contents($root.'/app/Http/routes.php');

foreach ([$controller, $legacy, $saveService, $view, $templateView, $routes] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer freight structure source unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_freight_dispatch')) {
    throw new RuntimeException('legacy offer freight dispatcher must be removed');
}
if (!str_contains($controller, 'public function freight(): void')
    || !str_contains($controller, "render('offers/freight'")
    || !str_contains($controller, 'new \\App\\Services\\OfferFreightSaveService()')) {
    throw new RuntimeException('offer freight controller orchestration missing');
}
if (!str_contains($controller, 'csrf_check();')) {
    throw new RuntimeException('offer freight POST orchestration must enforce CSRF');
}
if (!str_contains($saveService, 'final class OfferFreightSaveService')
    || !str_contains($view, "page_start('Frachtkosten erfassen'")) {
    throw new RuntimeException('offer freight service/view split incomplete');
}
if (!str_contains($saveService, "\$validation['country_code'] = \$senderCountry;")) {
    throw new RuntimeException('freight imports without an embedded country must inherit the selected sender country');
}
if (str_contains($view, 'value="\'.e($id).\'"')
    || !str_contains($view, 'value="\'.(int)$id.\'"')) {
    throw new RuntimeException('numeric zone model ids must not be passed to the string-only e() helper');
}
if (!str_contains($view, 'name="freight_type"')
    || !str_contains($view, "['piece_goods', 'ltl', 'ftl']")) {
    throw new RuntimeException('freight import must offer the supported freight types');
}
if (!str_contains($saveService, 'OfferLogisticsContextService::parentForChild')
    || !str_contains($saveService, "OfferBlockInstanceService::setValue(\$pdo, \$logisticsParentId, 'freight_type', \$freightType)")) {
    throw new RuntimeException('freight import must persist the freight type on its logistics group');
}
if (str_contains($view, '<label>Matrixname</label>')
    || !str_contains($view, "name=\"freight_type\" required")) {
    throw new RuntimeException('matrix basis must be editable without a matrix name and expose the freight type');
}
if (!str_contains($view, '$hasExistingCustomerMatrix ? \'\' : \' open\'')
    || !str_contains($view, '<details id="freight-excel-import"')) {
    throw new RuntimeException('freight data import must be collapsed when a customer matrix exists');
}
if (str_contains($view, 'id="freight-template-download"')
    || !str_contains($view, '/system/offers/freight-template?offer_id=')
    || !str_contains($routes, "'/system/offers/freight-template'")
    || !str_contains($controller, 'public function freightTemplate(): void')
    || !str_contains($templateView, 'Leere Matrix herunterladen')) {
    throw new RuntimeException('empty freight matrix download must use its own page');
}
if (!str_contains($view, 'name="matrix_basis_weight_to"')
    || !str_contains($view, 'form="customerMatrixForm"')
    || !str_contains(file_get_contents(__DIR__.'/../app/Views/offers/freight-save-dock.php'), 'value="save_offer_matrix_and_close"')
    || !str_contains($saveService, "isset(\$_POST['matrix_basis_present'])")
    || !str_contains($saveService, 'persistOfferMatrixBasis(')
    || !str_contains($saveService, "'save_offer_matrix_and_close'")) {
    throw new RuntimeException('matrix save must persist basis data and support save-and-close');
}
if (!str_contains($view, 'Wird automatisch durch den Baustein bestimmt.')
    || !str_contains($saveService, 'private function resolveFreightType')
    || !str_contains($saveService, 'OfferLogisticsContextService::freightTypeFromBlock($block)')) {
    throw new RuntimeException('specialized LTL/FTL freight blocks must determine their own freight type');
}
if (!str_contains($controller, 'WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id')
    || !str_contains($controller, "AND l.block_instance_id=:block_instance_id")
    || !str_contains($controller, "if (!\$lines)")
    || str_contains($controller, 'AND (l.block_instance_id=:block_instance_id OR l.block_instance_id IS NULL)')) {
    throw new RuntimeException('offer matrix lines must be isolated by tariff set and block, with legacy rows used only as fallback');
}
if (!str_contains($controller, "'row_label' => (string)(\$masterRowLabel ?: ('Zeile '.\$customerPriceRowId))")
    || str_contains($view, 'name="offer_row_label[')
    || str_contains($saveService, "\$_POST['offer_row_label']")) {
    throw new RuntimeException('offer matrix zone and row labels must come from the central tariff matrix');
}
if (!str_contains($saveService, 'COALESCE(NULLIF(r.row_label,""), NULLIF(l.from_text,"")')) {
    throw new RuntimeException('matrix renumbering must classify rows from the central system label first');
}

echo "offer freight new structure test passed\n";

if (!str_contains($view, 'value="save_offer_matrix_and_next" form="customerMatrixForm"')
    || !str_contains($view, 'data-freight-next')
    || !str_contains($controller, 'OfferBlockNavigationService::nextUrl')
    || !str_contains($saveService, "'save_offer_matrix_and_next'")) {
    throw new RuntimeException('freight continuation must save the matrix and use canonical block navigation');
}
