<?php
declare(strict_types=1);
define('SERVICE_SEARCH_TEST_NO_RENDER',true);
require __DIR__.'/offer_service_search_page.php';
$serviceOptionsPdo->exec("UPDATE offer_service_options SET service_type='surcharge',title='Zuschlag mit langer Leistungsbezeichnung für empfindliche Sendungen',price_mode='percent_freight',minimum_value='25' WHERE id=3");
(new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
