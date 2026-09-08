<?php
declare(strict_types=1);
$root=dirname(__DIR__);$service=file_get_contents($root.'/app/Services/OfferFormDataService.php');$view=file_get_contents($root.'/app/Views/offers/form.php');if($service===false||$view===false)throw new RuntimeException('offer form data sources missing');
foreach(['OfferCustomerContactService::forOffer','\\App\\Services\\CustomerAddressService::branches','offer_templates','wenzel_contact_departments','offer_contact_assignments','OfferContactAssignmentService::ensureAuthorProcessor','OfferContactDefaultService::salesContact'] as $needle)if(!str_contains($service,$needle))throw new RuntimeException('form data service incomplete: '.$needle);
foreach(['offer-form','offer-customer-search','customer_contact_ids[]','save_close'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('offer form view incomplete: '.$needle);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');if($controller===false||str_contains($controller,'wenzel_offer_form_dispatch'))throw new RuntimeException('active offer controller still delegates form to legacy dispatch');foreach(['private function offerForm','OfferFormSaveService',"render('offers/form'"] as $needle)if(!str_contains($controller,$needle))throw new RuntimeException('offer controller form orchestration incomplete: '.$needle);
echo "offer form data service test passed\n";
