<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$saveService = file_get_contents($root.'/app/Services/OfferFormSaveService.php');
$assignmentService = file_get_contents($root.'/app/Services/OfferContactAssignmentService.php');
$customerShowView = file_get_contents($root.'/app/Views/customers/show.php');

if ($saveService === false || $assignmentService === false || $customerShowView === false) {
    throw new RuntimeException('offer form services missing');
}

foreach ([
    '$isNew=$id<=0;',
    "'is_new'=>\$isNew",
] as $needle) {
    if (!str_contains($saveService, $needle)) {
        throw new RuntimeException('new offer state missing: '.$needle);
    }
}

foreach ([
    'assignCustomerDefaultSalesContact',
    'OfferContactDefaultService::customerContactIds',
    "!empty(\$saved['is_new'])",
    "'role'=>'sales'",
    "'show_on_pdf'=>1",
] as $needle) {
    if (!str_contains($assignmentService, $needle)) {
        throw new RuntimeException('customer default sales assignment missing: '.$needle);
    }
}

if (!str_contains($assignmentService, 'if(!$isNew')) {
    throw new RuntimeException('customer default sales assignment must only run for new offers');
}

if (!str_contains($customerShowView, "\$customerOfferContactsManageLink = Auth::can('offers.blocks')")) {
    throw new RuntimeException('customer offer contact management link must respect offers.blocks permission');
}

echo "offer customer default sales assignment test passed\n";
