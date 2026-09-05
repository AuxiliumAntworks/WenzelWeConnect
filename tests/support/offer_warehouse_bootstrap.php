<?php
declare(strict_types=1);

require_once __DIR__.'/../../app/bootstrap.php';

// Isolate the existing shared settings store from the production database.
$GLOBALS['warehouseTestSettings'] = [];
$GLOBALS['warehouseTestWrites'] = [];
function offer_setting_value(string $key, string $default = ''): string {
    return $GLOBALS['warehouseTestSettings'][$key] ?? $default;
}
function wenzel_offer_setting_save(string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
    $GLOBALS['warehouseTestSettings'][$key] = $value;
    $GLOBALS['warehouseTestWrites'][$key] = compact('value', 'type', 'label', 'description');
}
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
