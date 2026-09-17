<?php
declare(strict_types=1);
require __DIR__.'/offer_type_statistics_bootstrap.php';
parse_str($argv[1] ?? '', $_GET);
$_GET += ['from'=>'2026-01-01','to'=>'2026-03-31'];
echo (new App\Http\Controller\OfferTypeStatisticsController())->index();
