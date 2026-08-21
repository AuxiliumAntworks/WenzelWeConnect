<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$legacy = file_get_contents($root.'/public/index.php');
$blockView = file_get_contents($root.'/app/Views/offers/block-edit.php');
$blockSave = file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');
$migration = file_get_contents($root.'/_database/migrations/252_offer_service_category_warehouse.sql');

foreach ([$legacy, $blockView, $blockSave, $migration] as $source) {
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
    str_contains($legacy, "function offer_logistics_freight_type_options")
    && str_contains($legacy, "'piece_goods' => 'Stückgut'")
    && str_contains($legacy, "'ltl' => 'LTL'")
    && str_contains($legacy, "'ftl' => 'FTL'")
    && str_contains($legacy, "'warehouse' => 'Lager'"),
    'supported logistics freight types are incomplete'
);
$assert(
    str_contains($legacy, 'return in_array($freightType, offer_service_category_codes_from_db'),
    'central services are not filtered by the logistics freight type'
);
$assert(
    str_contains($legacy, "\$sections['freight']")
    && str_contains($legacy, 'offer_logistics_freight_type_from_block')
    && str_contains($legacy, "\$freightData['freight_type']")
    && str_contains($legacy, "in_array(\$blockType, ['ltl', 'ftl'], true)")
    && str_contains($legacy, "offer_logistics_freight_type_normalize(\$freightStored, 'piece_goods')"),
    'freight table type is not the authoritative logistics group type'
);
$assert(
    str_contains($legacy, "'freight_type' => (string)(\$data['freight_type'] ?? '')"),
    'offer_block_instance_data drops the stored freight type before logistics filtering'
);
$assert(
    str_contains($legacy, "\$hasLtl xor \$hasFtl")
    && str_contains($legacy, "return \$hasLtl ? 'ltl' : 'ftl'"),
    'LTL/FTL freight block type is not derived from the block itself'
);
$assert(
    str_contains($legacy, "\$child['structure_parent_id']")
    && str_contains($legacy, 'count($fallbackTypes) === 1'),
    'legacy logistics assignments do not resolve an unambiguous freight type'
);
$assert(
    str_contains($legacy, '!isset($servicesById[$selectedId])')
    && str_contains($legacy, "data-transit-time-service-preview=\"'.\$serviceId.'\"")
    && str_contains($legacy, 'foreach ($services as $service)'),
    'a stale selected transit service can bypass the filtered service list'
);
$assert(
    str_contains($legacy, '$additionalServicesOfferSnapshot')
    && str_contains($legacy, "\$prefix.'_category_codes_text[")
    && str_contains($legacy, 'offer_filter_services_by_recipient_country($snapshotItems, $recipientCountry)'),
    'offer-specific additional-service snapshots can bypass freight type or country filters'
);
$assert(
    str_contains($blockView, 'name="freight_type"')
    && str_contains($blockView, 'offer_logistics_freight_type_from_parent'),
    'logistics group editor does not expose the inferred freight type'
);
$assert(
    str_contains($blockSave, "\$dataJson['freight_type'] = offer_logistics_freight_type_normalize"),
    'logistics group editor does not persist the freight type'
);
$assert(
    str_contains($migration, "VALUES ('warehouse', 'Lager'"),
    'warehouse service category migration is missing'
);

/*
 * Execute the production resolver/filter functions with the concrete legacy
 * constellation from offer 1: the edited service block (2521) has no reliable
 * parent assignment, while the only freight matrix (2532) stores LTL.
 * Extracting the function bodies keeps this a behavioral test of the code that
 * public/index.php actually executes instead of a duplicated test algorithm.
 */
$extractFunction = static function (string $source, string $name): string {
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($index = 0; $index < $count; $index++) {
        if (!is_array($tokens[$index]) || $tokens[$index][0] !== T_FUNCTION) {
            continue;
        }
        $nameIndex = $index + 1;
        while ($nameIndex < $count) {
            $token = $tokens[$nameIndex];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true)) {
                $nameIndex++;
                continue;
            }
            break;
        }
        if ($nameIndex >= $count || !is_array($tokens[$nameIndex]) || $tokens[$nameIndex][0] !== T_STRING || $tokens[$nameIndex][1] !== $name) {
            continue;
        }
        $function = '';
        $depth = 0;
        $bodyStarted = false;
        for ($cursor = $index; $cursor < $count; $cursor++) {
            $token = $tokens[$cursor];
            $text = is_array($token) ? $token[1] : $token;
            $function .= $text;
            if ($text === '{') {
                $depth++;
                $bodyStarted = true;
            } elseif ($text === '}') {
                $depth--;
                if ($bodyStarted && $depth === 0) {
                    return $function;
                }
            }
        }
    }
    throw new RuntimeException('production function not found: '.$name);
};

$runtimeBlocks = [];
$runtimeParent = null;

function offer_blocks_for_context(int $offerId): array {
    global $runtimeBlocks;
    return $offerId === 1 ? $runtimeBlocks : [];
}

function offer_logistics_parent_for_child(array $blocks, int $childId): ?array {
    global $runtimeParent;
    return $runtimeParent;
}

function offer_logistics_group_sections(array $blocks, array $parent): array {
    $parentId = (int)($parent['id'] ?? 0);
    return [
        'freight' => array_values(array_filter(
            $blocks,
            static fn(array $block): bool => offer_is_freight_matrix_block($block)
                && (int)($block['structure_parent_id'] ?? 0) === $parentId
        )),
        'warehouse' => [],
    ];
}

function offer_block_effective_instance_data(array $block): array {
    return is_array($block['data'] ?? null) ? $block['data'] : [];
}

function offer_is_freight_matrix_block(array $block): bool {
    return !empty($block['is_freight_matrix']);
}

function offer_additional_services_has_freight_matrix_context(array $block): bool {
    global $runtimeBlocks;
    foreach ($runtimeBlocks as $candidate) {
        if (offer_is_freight_matrix_block($candidate)) {
            return true;
        }
    }
    return false;
}

function offer_service_category_codes_from_db($raw, $fallback = null): array {
    $codes = is_array($raw) ? $raw : (json_decode((string)$raw, true) ?: []);
    if (!$codes && $fallback !== null && trim((string)$fallback) !== '') {
        $codes = [(string)$fallback];
    }
    return array_values(array_unique(array_map(
        static fn($code): string => strtolower(trim((string)$code)),
        $codes
    )));
}

foreach ([
    'offer_logistics_freight_type_options',
    'offer_logistics_freight_type_normalize',
    'offer_logistics_freight_type_from_block',
    'offer_logistics_freight_type_from_parent',
    'offer_logistics_freight_type_for_child',
    'offer_filter_services_for_additional_context',
    'offer_service_type_options',
    'offer_service_type_normalize',
    'offer_service_type_from_row',
    'offer_filter_services_by_type',
] as $functionName) {
    eval($extractFunction($legacy, $functionName));
}

$serviceBlock = ['id' => 2521, 'offer_id' => 1, 'data' => []];
$ltlMatrix = [
    'id' => 2532,
    'offer_id' => 1,
    'title' => 'Frachtkosten-Tabelle',
    'library_name' => 'Frachtkosten-Tabelle Stückgut',
    'is_freight_matrix' => true,
    'data' => ['freight_type' => 'ltl'],
];
$runtimeBlocks = [$serviceBlock, $ltlMatrix];
$services = [
    ['id' => 10, 'title' => 'Nur Stückgut', 'category_codes' => ['piece_goods']],
    ['id' => 20, 'title' => 'Nur LTL', 'category_codes' => ['ltl']],
    ['id' => 30, 'title' => 'Stückgut und LTL', 'category_codes' => ['piece_goods', 'ltl']],
    ['id' => 40, 'title' => 'Nur FTL', 'category_codes' => ['ftl']],
];

$assert(
    offer_logistics_freight_type_for_child(1, 2521) === 'ltl',
    'offer 1 / block 2521 does not inherit stored LTL from freight matrix 2532 when its historical library name says piece goods'
);
$filteredIds = array_column(offer_filter_services_for_additional_context($services, $serviceBlock), 'id');
$assert(
    $filteredIds === [20, 30],
    'LTL service filtering admits piece-goods-only or FTL services'
);

$runtimeParent = ['id' => 2500, 'offer_id' => 1, 'data' => ['freight_type' => 'piece_goods']];
$assert(
    offer_logistics_freight_type_for_child(1, 2521) === 'ltl',
    'the sole legacy freight matrix LTL type is not authoritative when the transit block has a stale piece-goods parent without an assigned matrix'
);
$filteredIdsWithParent = array_column(offer_filter_services_for_additional_context($services, $serviceBlock), 'id');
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
$ltlServices = offer_filter_services_for_additional_context($typedServices, $serviceBlock);
$assert(
    array_column(offer_filter_services_by_type($ltlServices, 'transit_time'), 'id') === [101, 102],
    'LTL transit-time selection includes an additional service or another freight type'
);
$assert(
    array_column(offer_filter_services_by_type($ltlServices, 'additional_service'), 'id') === [103],
    'LTL additional-service selection includes a transit-time service'
);

echo "offer logistics freight type test passed\n";
