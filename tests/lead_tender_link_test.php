<?php

declare(strict_types=1);

$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
$masterView = (string)file_get_contents(__DIR__.'/../app/Admin/lead_master_details.php');
$detailView = (string)file_get_contents(__DIR__.'/../app/Admin/lead_detail_view.php');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/272_lead_tender_link.sql');

foreach (['leadTenderColumnEnabled', 't.title tender_title', "\$_POST['tender_id']", 'Die ausgewählte Ausschreibung gehört nicht zum Unternehmen.', 'tender_id=:tender_id', 'leadEditTenders'] as $needle) {
    if (!str_contains($controller, $needle)) throw new RuntimeException('Ausschreibungsverknüpfung im Lead-Controller unvollständig: '.$needle);
}
foreach (['name="tender_id"', 'id="leadMasterTender"', '/system/tenders/show?id=', 'Keine Ausschreibung'] as $needle) {
    if (!str_contains($masterView, $needle)) throw new RuntimeException('Ausschreibungsverknüpfung in Lead-Details unvollständig: '.$needle);
}
if (!str_contains($detailView, 'Ausschreibungsbezug') || !str_contains($detailView, "\$lead['tender_id']")) {
    throw new RuntimeException('Ausschreibungsbezug fehlt in Seitenleiste oder Folgetermin.');
}
if (!str_contains($migration, 'ADD COLUMN IF NOT EXISTS tender_id') || !str_contains($migration, 'ON DELETE SET NULL')) {
    throw new RuntimeException('Migration für Lead-Ausschreibungsverknüpfung ist unvollständig.');
}

echo "lead tender link test passed\n";
