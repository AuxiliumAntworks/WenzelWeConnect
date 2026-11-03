<?php
declare(strict_types=1);
// Bausteinauswahl: Bibliotheks-Strukturbereich wird gelesen und für die Reihenfolge verwendet.
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferBlockOrderingService;
use App\Services\OfferStructureLayout;

$fixture = static function (string $mode, bool $structure): array {
    $cmd = ($structure ? 'PICKER_FIXTURE_STRUCTURE=1 ' : '').escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/offer_acceptance_picker_catalog.php').' '.$mode;
    $json = shell_exec($cmd);
    $result = json_decode((string)$json, true, 512, JSON_THROW_ON_ERROR);
    return array_column($result['rows'], null, 'id') + ['_catalog_queries' => $result['catalog_queries']];
};

// 1. Projektion: Bisheriger Weg liest den Bereich, wenn die Spalte existiert; ohne Spalte unverändert.
$legacy = $fixture('legacy', true);
if (($legacy[105]['structure_area_key'] ?? null) !== 'contact_acceptance') throw new RuntimeException('Legacy catalog drops library structure area.');
if ($legacy['_catalog_queries'] !== 1) throw new RuntimeException('Catalog reloaded per row.');
$legacyWithoutColumn = $fixture('legacy', false);
if (array_key_exists('structure_area_key', $legacyWithoutColumn[105])) throw new RuntimeException('Missing column must not be selected.');
// Mandantenweg bleibt unverändert: dort fehlen produktiv Freigaben für contact_acceptance/framework_agreements.
$tenant = $fixture('tenant', true);
if (array_key_exists('structure_area_key', $tenant[105])) throw new RuntimeException('Tenant catalog projection changed unexpectedly.');
echo "PASS: legacy catalog selects library structure area (guarded); tenant projection unchanged.\n";

// 2. Reihenfolge mit dem produktiven Regelstand vom 02.11.2026 (Ausschnitt).
$ruleRows = [
    ['front', '', 10, 1], ['logistics_container', '', 20, 1], ['charges_container', '', 30, 1], ['general', '', 40, 1],
    ['rights', '', 50, 1], ['contact_container', '', 60, 1], ['terms', '', 70, 1], ['sea', 'logistics_container', 260, 1],
    ['framework_agreements', 'general', 410, 1], ['contact_persons', 'contact_container', 610, 1],
    ['contact_booking', 'contact_container', 620, 1], ['contact_company', 'contact_container', 630, 1],
    ['contact_acceptance', 'contact_container', 640, 1],
];
$rules = [];
foreach ($ruleRows as $i => [$area, $parent, $sort, $active]) {
    $rules[$area] = ['id' => $i + 1, 'area_key' => $area, 'label' => $area, 'parent_key' => $parent, 'sort_order' => $sort,
        'numbering_enabled' => 1, 'is_superblock' => $parent === '' ? 1 : 0, 'is_active' => $active];
}
$block = static fn(int $id, string $code, string $name, string $group, ?string $area, int $sort = 10): array
    => ['id' => $id, 'code' => $code, 'name' => $name, 'group_code' => $group, 'block_type' => 'text', 'sort_order' => $sort,
        'description' => '', 'default_title' => $name, 'picker_config_json' => '{"editor":"acceptance_signature"}']
        + ($area === null ? [] : ['structure_area_key' => $area]);
$catalog = static fn(bool $withArea): array => [
    $block(1, 'custom.acceptance_signature.annahme', 'Schriftliche Angebotsannahme', 'acceptance_signature', $withArea ? 'contact_acceptance' : null),
    $block(2, 'wenzel.contact_placeholder', 'Unternehmen', 'contact', $withArea ? 'contact_company' : null),
    $block(3, 'custom.text.rahmenvereinbarungen', 'Rahmenvereinbarungen', 'terms', $withArea ? 'framework_agreements' : null),
    $block(4, 'terms.conditions', 'Offert- und Übernahmebedingungen', 'terms', $withArea ? 'terms' : null),
    $block(5, 'custom.text.offert_und_uebernahmebedingungen_seefracht', 'Seefracht-Bedingungen', 'sea', $withArea ? 'terms' : null),
];
$layout = new OfferStructureLayout($rules);
$order = static fn(array $rows): array => array_column(OfferBlockOrderingService::sortTemplates($rows, array_values($rules), $layout), 'id');
$after = $order($catalog(true));
$before = $order($catalog(false));
if ($after !== [3, 2, 1, 4, 5]) throw new RuntimeException('Library structure area not honoured: '.json_encode($after));
if ($before === $after) throw new RuntimeException('Fixture does not reproduce the reported misordering.');
echo 'PASS: picker order follows library structure areas (before '.json_encode($before).', after '.json_encode($after).").\n";
