<?php

declare(strict_types=1);

$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/CustomerController.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customers/index.php');

foreach (['customer_tag_assignments cta', 'customer_tags ct', 'ct.name LIKE :q_tag', 'COUNT(DISTINCT ctf.tag_id)', "':tag_filter_'", 'customer_tag_data', "'customerTags' => \$customerTags", "'tagIds' => \$tagIds"] as $needle) {
    if (!str_contains($controller, $needle)) throw new RuntimeException('Tag-Suche im Kundencontroller unvollständig: '.$needle);
}
foreach (['name="tag_ids[]"', 'customerLiveSearchTag', 'wc-tag-picker', 'wc-tag-picker__selection', 'wc-tag-picker__panel', 'wc-tag-picker__option', 'data-wc-tag-picker-input', 'Nur Unternehmen mit allen ausgewählten Tags', 'Name, Nummer, UID, Ort oder Tag', 'w-customer-tags', 'Nach diesem Tag filtern', 'wenzel_tag_badge_style($rowTagColor)'] as $needle) {
    if (!str_contains($view, $needle)) throw new RuntimeException('Tag-Suche in der Kundenliste unvollständig: '.$needle);
}
foreach (['uk-card uk-card-default uk-padding-small', 'style="cursor:pointer"', 'max-height:220px;overflow:auto'] as $legacyNeedle) {
    if (str_contains($view, $legacyNeedle)) throw new RuntimeException('Alte Sonderformatierung der Tag-Auswahl noch vorhanden: '.$legacyNeedle);
}

echo "customer list tags test passed\n";
