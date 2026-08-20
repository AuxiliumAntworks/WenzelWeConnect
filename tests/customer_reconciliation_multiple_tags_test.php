<?php

declare(strict_types=1);

$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerReconciliationService.php');
$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/CustomerReconciliationController.php');
$mapView = (string)file_get_contents(__DIR__.'/../app/Views/customer-reconciliation/map.php');
$reviewView = (string)file_get_contents(__DIR__.'/../app/Views/customer-reconciliation/review.php');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/270_customer_reconciliation_multiple_tags.sql');

foreach (['customer_reconciliation_import_tags', 'foreach ($tagIds as $tagId)', 'foreach ($tags as $tag)', "implode(', '"] as $needle) {
    if (!str_contains($service, $needle)) {
        throw new RuntimeException('Mehrfach-Tagging im Abgleich unvollständig: '.$needle);
    }
}
if (!str_contains($controller, "(array)(\$_POST['tag_ids'] ?? [])")) {
    throw new RuntimeException('Controller übernimmt keine Mehrfachauswahl von Tags.');
}
if (!str_contains($mapView, 'name="tag_ids[]"') || !str_contains($reviewView, "\$import['tags']")) {
    throw new RuntimeException('Mehrfachauswahl oder Tag-Vorschau fehlt.');
}
if (!str_contains($migration, 'PRIMARY KEY (import_id, tag_id)')) {
    throw new RuntimeException('Zuordnungstabelle erlaubt keine eindeutigen Mehrfach-Tags.');
}

echo "customer reconciliation multiple tags test passed\n";
