<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$defaults = file_get_contents($root.'/app/Services/OfferContactDefaultService.php');
$offerFormData = file_get_contents($root.'/app/Services/OfferFormDataService.php');
$tenderRenderer = file_get_contents($root.'/app/Views/TenderRenderer.php');
if ($defaults === false || $offerFormData === false || $tenderRenderer === false) {
    throw new RuntimeException('Quelldateien für die Ansprechpartner-Vorbelegung fehlen.');
}

foreach (['sales_internal', 'innendienst', 'sales_external', 'außendienst'] as $roleMarker) {
    if (!str_contains($defaults, $roleMarker)) {
        throw new RuntimeException('Systemrolle für die Vorbelegung fehlt: '.$roleMarker);
    }
}
foreach (['function userProcessorId', 'function userSalesId', "OfferContactRoleService::isValid(\$pdo, \$contactId, 'processor')", "OfferContactRoleService::isValid(\$pdo, \$contactId, 'sales')"] as $needle) {
    if (!str_contains($defaults, $needle)) {
        throw new RuntimeException('Rollengetreue Kontaktauflösung fehlt: '.$needle);
    }
}
$tenderFormStart = strpos($tenderRenderer, 'public static function renderForm(');
$tenderFormEnd = $tenderFormStart === false ? false : strpos($tenderRenderer, "\n    public static function ", $tenderFormStart + 1);
$tenderForm = $tenderFormStart === false ? '' : substr($tenderRenderer, $tenderFormStart, $tenderFormEnd === false ? null : $tenderFormEnd - $tenderFormStart);
foreach (['OfferContactDefaultService::userProcessorId', 'OfferContactDefaultService::userSalesId', "(int)(\$tender['id'] ?? 0) <= 0"] as $needle) {
    if (!str_contains($tenderForm, $needle)) {
        throw new RuntimeException('Ausschreibungs-Vorbelegung ist unvollständig: '.$needle);
    }
}
foreach (['OfferContactDefaultService::userProcessorId', 'OfferContactDefaultService::userSalesId', '$offerId<=0'] as $needle) {
    if (!str_contains($offerFormData, $needle)) {
        throw new RuntimeException('Angebots-Vorbelegung ist unvollständig: '.$needle);
    }
}

echo "offer and tender role contact prefill test passed\n";
