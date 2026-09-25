<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';
$model = App\Services\OfferServiceOptionsService::formData([], 'service', ['id'=>11,'offer_id'=>1,'block_code'=>'surcharge.transit_time'], ['selected_service_id'=>1]);
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body class="wc-design-system"><main class="uk-container"><form><div class="uk-grid-small" uk-grid>';
echo App\Views\OfferServiceOptionsRenderer::optionsFormHtml($model);
echo '</div></form></main></body></html>';
