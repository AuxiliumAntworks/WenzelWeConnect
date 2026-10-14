<?php
declare(strict_types=1);

require __DIR__.'/support/offer_logistics_context_bootstrap.php';

$root = dirname(__DIR__);
$options = file_get_contents($root.'/app/Services/OfferServiceOptionsService.php');
$serviceViews = file_get_contents($root.'/app/Views/offers/service-options/transit-form.php').file_get_contents($root.'/app/Views/offers/service-options/row.php');
$blockDataSource = file_get_contents($root.'/app/Services/OfferBlockDataService.php');
$context = file_get_contents($root.'/app/Services/OfferLogisticsContextService.php');
$blockView = file_get_contents($root.'/app/Views/offers/block-edit.php');
$blockSave = file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');
$migration = file_get_contents($root.'/_database/migrations/252_offer_service_category_warehouse.sql');

foreach ([$blockDataSource, $blockView, $blockSave, $migration] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('logistics freight type source unavailable');
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(
    str_contains($context, "function freightTypeOptions")
    && str_contains($context, "'piece_goods' => 'Stückgut'")
    && str_contains($context, "'ltl' => 'Teilladung'")
    && str_contains($context, "'ftl' => 'Komplettladung'")
    && str_contains($context, "'warehouse' => 'Lager'"),
    'supported logistics freight types are incomplete'
);
$assert(
    str_contains($options, 'return in_array($freightType, \\App\\Services\\OfferServiceCatalogService::categoryCodesFromDb'),
    'central services are not filtered by the logistics freight type'
);
$assert(
    str_contains($context, "\$sections['freight']")
    && str_contains($context, 'freightTypeFromBlock')
    && str_contains($context, "\$freightData['freight_type']")
    && str_contains($context, "in_array(\$blockType, ['ltl', 'ftl'], true)")
    && str_contains($context, "self::normalizeFreightType(\$freightStored, 'piece_goods')"),
    'freight table type is not the authoritative logistics group type'
);
$assert(
    str_contains($blockDataSource, "'freight_type' => (string)(\$data['freight_type'] ?? '')"),
    'Block instance data drops the stored freight type before logistics filtering'
);
$assert(
    str_contains($context, "\$hasLtl xor \$hasFtl")
    && str_contains($context, "return \$hasLtl ? 'ltl' : 'ftl'"),
    'LTL/FTL freight block type is not derived from the block itself'
);
$assert(
    str_contains($context, "\$child['structure_parent_id']")
    && str_contains($context, 'count($fallbackTypes) === 1'),
    'legacy logistics assignments do not resolve an unambiguous freight type'
);
$assert(
    str_contains($options, '!isset($servicesById[$selectedId])')
    && str_contains($serviceViews, "data-transit-time-service-preview=\"'.\$serviceId.'\"")
    && str_contains($serviceViews, 'foreach ($services as $service)'),
    'a stale selected transit service can bypass the filtered service list'
);
$assert(
    str_contains($options, '$additionalServicesOfferSnapshot')
    && str_contains($serviceViews, "\$prefix.'_category_codes_text[")
    && str_contains($options, 'self::filterServicesByRecipientCountry($snapshotItems, $recipientCountry)'),
    'offer-specific additional-service snapshots can bypass freight type or country filters'
);
$assert(
    str_contains($blockView, 'name="freight_type"')
    && str_contains($blockView, 'OfferLogisticsContextService::freightTypeFromParent'),
    'logistics group editor does not expose the inferred freight type'
);
$assert(
    str_contains($blockSave, "\$dataJson['freight_type'] = \\App\\Services\\OfferLogisticsContextService::normalizeFreightType"),
    'logistics group editor does not persist the freight type'
);
$assert(
    str_contains($migration, "VALUES ('warehouse', 'Lager'"),
    'warehouse service category migration is missing'
);

$serviceBlock = ['id'=>2521, 'offer_id'=>1];
logisticsTestBlock(2521, 'surcharge.additional_services');
logisticsTestBlock(2532, 'freight.table', ['freight_type'=>'ltl']);
$serviceOptionsPdo->exec("INSERT INTO offer_blocks (id,name) VALUES (1,'Frachtkosten-Tabelle Stückgut')");
$serviceOptionsPdo->exec('UPDATE offer_block_instances SET block_id=1 WHERE id=2532');
$services = [
    ['id' => 10, 'title' => 'Nur Stückgut', 'category_codes' => ['piece_goods']],
    ['id' => 20, 'title' => 'Nur LTL', 'category_codes' => ['ltl']],
    ['id' => 30, 'title' => 'Stückgut und LTL', 'category_codes' => ['piece_goods', 'ltl']],
    ['id' => 40, 'title' => 'Nur FTL', 'category_codes' => ['ftl']],
];

$assert(
    \App\Services\OfferLogisticsContextService::freightTypeForChild(1, 2521) === 'ltl',
    'offer 1 / block 2521 does not inherit stored LTL from freight matrix 2532 when its historical library name says piece goods'
);
$filteredIds = array_column(\App\Services\OfferServiceOptionsService::filterServicesForAdditionalContext($services, $serviceBlock), 'id');
$assert(
    $filteredIds === [20, 30],
    'LTL service filtering admits piece-goods-only or FTL services'
);

logisticsTestBlock(2500, 'logistics.services', ['freight_type'=>'piece_goods']);
$serviceOptionsPdo->exec('UPDATE offer_block_instances SET structure_parent_id=2500 WHERE id=2521');
$assert(
    \App\Services\OfferLogisticsContextService::freightTypeForChild(1, 2521) === 'ltl',
    'the sole legacy freight matrix LTL type is not authoritative when the transit block has a stale piece-goods parent without an assigned matrix'
);
$filteredIdsWithParent = array_column(\App\Services\OfferServiceOptionsService::filterServicesForAdditionalContext($services, $serviceBlock), 'id');
$assert(
    $filteredIdsWithParent === [20, 30],
    'parented LTL service filtering admits piece-goods-only or FTL services'
);

$typedServices = [
    ['id' => 101, 'title' => 'LTL Standardlaufzeit', 'service_type' => 'transit_time', 'category_codes' => ['ltl']],
    ['id' => 102, 'title' => 'LTL Expresslaufzeit', 'service_type' => 'transit_time', 'category_codes' => ['ltl']],
    ['id' => 103, 'title' => 'LTL Aviso', 'service_type' => 'additional_service', 'category_codes' => ['ltl']],
    ['id' => 104, 'title' => 'Stückgut Laufzeit', 'service_type' => 'transit_time', 'category_codes' => ['piece_goods']],
];
$ltlServices = \App\Services\OfferServiceOptionsService::filterServicesForAdditionalContext($typedServices, $serviceBlock);
$assert(
    array_column(\App\Services\OfferServiceOptionsService::filterServicesByType($ltlServices, 'transit_time'), 'id') === [101, 102],
    'LTL transit-time selection includes an additional service or another freight type'
);
$assert(
    array_column(\App\Services\OfferServiceOptionsService::filterServicesByType($ltlServices, 'additional_service'), 'id') === [103],
    'LTL additional-service selection includes a transit-time service'
);

echo "offer logistics freight type test passed\n";
