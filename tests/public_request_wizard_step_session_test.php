<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    "var wizardStepStorageKey='wenzel.publicRequestWizard.step'",
    'sessionStorage.getItem(wizardStepStorageKey)',
    'current=Math.max(0,Math.min(pages.length-1,storedWizardStep))',
    'sessionStorage.setItem(wizardStepStorageKey,String(current))',
    'sessionStorage.setItem(wizardStepStorageKey,\'0\')',
    'id="publicCustomerAccessReset"',
    'sessionStorage.removeItem("wenzel.publicRequestWizard.step")',
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Wizard-Schritt bleibt beim Reload nicht erhalten: '.$needle);
    }
}

echo "public request wizard step session test passed\n";
