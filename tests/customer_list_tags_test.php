<?php

declare(strict_types=1);

$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/CustomerController.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customers/index.php');

foreach (['customer_tag_assignments cta', 'customer_tags ct', 'ct.name LIKE :q_tag', 'COUNT(DISTINCT ctf.tag_id)', "':tag_filter_'", 'customer_tag_data', "'customerTags' => \$customerTags", "'tagIds' => \$tagIds"] as $needle) {
    if (!str_contains($controller, $needle)) throw new RuntimeException('Tag-Suche im Kundencontroller unvollständig: '.$needle);
}
foreach (['name="tag_ids[]"', 'customerLiveSearchTag', 'Nur Unternehmen mit allen ausgewählten Tags', 'Name, Nummer, UID, Ort oder Tag', 'w-customer-tags', 'Nach diesem Tag filtern'] as $needle) {
    if (!str_contains($view, $needle)) throw new RuntimeException('Tag-Suche in der Kundenliste unvollständig: '.$needle);
}

echo "customer list tags test passed\n";
