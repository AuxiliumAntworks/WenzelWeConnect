<?php

declare(strict_types=1);

$catalog = (string)file_get_contents(__DIR__.'/../app/Views/settings/design-system.php');
$customerView = (string)file_get_contents(__DIR__.'/../app/Views/customers/index.php');
$layout = (string)file_get_contents(__DIR__.'/../app/Admin/Layout.php');
$css = (string)file_get_contents(__DIR__.'/../public/assets/design-system/wc-design-system.css');
$javascript = (string)file_get_contents(__DIR__.'/../public/assets/admin/tag-picker.js');

foreach (['id="tag-picker"', 'Tag-Auswahl', 'wc-tag-picker', 'Höchstens zwei ausgewählte Tags', 'Escape und ein Klick außerhalb', 'Farbe unterstützt nur die Wiedererkennung'] as $needle) {
    if (!str_contains($catalog, $needle)) throw new RuntimeException('Globale Tag-Picker-Richtlinie unvollständig: '.$needle);
}
foreach (['wc-tag-picker', 'wc-tag-picker__summary', 'wc-tag-picker__panel', 'wc-tag-chip', 'wc-tag-picker__option:has', '.w-actionbar:has(.wc-tag-picker[open])', 'overflow: visible', '--wc-control-height', '--wc-z-dropdown'] as $needle) {
    if (!str_contains($css, $needle)) throw new RuntimeException('Globale Tag-Picker-Gestaltung unvollständig: '.$needle);
}
foreach (['data-wc-tag-picker', 'data-max-chips="2"', 'data-wc-tag-picker-clear', 'data-wc-tag-picker-count'] as $needle) {
    if (!str_contains($customerView, $needle)) throw new RuntimeException('Tag-Picker in Kundenliste unvollständig: '.$needle);
}
foreach (['updatePicker', 'replaceChildren', "event.key === 'Escape'", "document.addEventListener('pointerdown'"] as $needle) {
    if (!str_contains($javascript, $needle)) throw new RuntimeException('Globale Tag-Picker-Interaktion unvollständig: '.$needle);
}
if (!str_contains($layout, "staticAssetVersion('assets/admin/tag-picker.js'")) {
    throw new RuntimeException('Globales Tag-Picker-Skript wird nicht geladen.');
}

echo "design tag picker test passed\n";
