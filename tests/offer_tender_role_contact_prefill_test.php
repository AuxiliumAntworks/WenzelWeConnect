<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$legacy = file_get_contents($root.'/public/index.php');
$offerFormData = file_get_contents($root.'/app/Services/OfferFormDataService.php');
$tenderRenderer = file_get_contents($root.'/app/Views/TenderRenderer.php');
if ($legacy === false || $offerFormData === false || $tenderRenderer === false) {
    throw new RuntimeException('Quelldateien für die Ansprechpartner-Vorbelegung fehlen.');
}

foreach (['sales_internal', 'Innendienst', 'sales_external', 'Außendienst'] as $roleMarker) {
    if (!str_contains($legacy, $roleMarker)) {
        throw new RuntimeException('Systemrolle für die Vorbelegung fehlt: '.$roleMarker);
    }
}
foreach (['function wenzel_current_user_processor_contact_id', 'function wenzel_current_user_sales_contact_id', "wenzel_contact_is_valid_for_offer_role(\$pdo, \$contactId, 'processor')", "wenzel_contact_is_valid_for_offer_role(\$pdo, \$contactId, 'sales')"] as $needle) {
    if (!str_contains($legacy, $needle)) {
        throw new RuntimeException('Rollengetreue Kontaktauflösung fehlt: '.$needle);
    }
}
$tenderFormStart = strpos($tenderRenderer, 'public static function renderForm(');
$tenderFormEnd = $tenderFormStart === false ? false : strpos($tenderRenderer, "\n    public static function ", $tenderFormStart + 1);
$tenderForm = $tenderFormStart === false ? '' : substr($tenderRenderer, $tenderFormStart, $tenderFormEnd === false ? null : $tenderFormEnd - $tenderFormStart);
foreach (['wenzel_current_user_processor_contact_id', 'wenzel_current_user_sales_contact_id', "(int)(\$tender['id'] ?? 0) <= 0"] as $needle) {
    if (!str_contains($tenderForm, $needle)) {
        throw new RuntimeException('Ausschreibungs-Vorbelegung ist unvollständig: '.$needle);
    }
}
foreach (['wenzel_current_user_processor_contact_id', 'wenzel_current_user_sales_contact_id', '$offerId<=0'] as $needle) {
    if (!str_contains($offerFormData, $needle)) {
        throw new RuntimeException('Angebots-Vorbelegung ist unvollständig: '.$needle);
    }
}

echo "offer and tender role contact prefill test passed\n";
