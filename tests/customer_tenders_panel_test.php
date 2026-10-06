<?php

declare(strict_types=1);

$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerShowService.php');
$sections = (string)file_get_contents(__DIR__.'/../app/Services/CustomerDetailSections.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customers/show.php');

foreach (['customerTendersVisible', 'customerTenderCount', 'customerTenders', 'FROM tenders t'] as $needle) {
    if (!str_contains($sections, $needle)) throw new RuntimeException('Ausschreibungen fehlen in den Kundenakt-Abschnitten: '.$needle);
}
foreach (['new CustomerDetailSections($pdo,$offerContext)', 'extract($sections->tenders($id,$query,$permissions))', '$customerCommercialCount = $customerOfferCount + $customerTenderCount'] as $needle) {
    if (!str_contains($service, $needle)) throw new RuntimeException('Ausschreibungen fehlen im Kundenakt-Service: '.$needle);
}
foreach (['Angebote &amp; Ausschreibungen', 'Ausschreibungen dieses Unternehmens', '/system/tenders?customer_id=', '/system/tenders/create?customer_id=', '/system/tenders/show?id=', 'TenderCatalogService::priorityLabel', 'TenderCatalogService::finalStatuses', 'customerTenderCount'] as $needle) {
    if (!str_contains($view, $needle)) throw new RuntimeException('Ausschreibungen fehlen im Angebots-Reiter: '.$needle);
}

$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php');
foreach (["t.customer_id=:customer_id", "\App\Views\TenderRenderer::renderForm(\App\Services\TenderPageService::form(\$pdo, \$tender, \current_user_id()))"] as $needle) {
    if (!str_contains($controller, $needle)) throw new RuntimeException('Unternehmensbezug in der Ausschreibungssteuerung fehlt: '.$needle);
}

echo "customer tenders panel test passed\n";
