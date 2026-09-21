<?php
declare(strict_types=1);
require __DIR__.'/offer_type_statistics_bootstrap.php';
parse_str($argv[1] ?? '', $_GET);
$_GET += ['from'=>'2026-01-01','to'=>'2026-03-31'];
$controller = new App\Http\Controller\OfferTypeStatisticsController();
ob_start();
echo isset($_GET['detail_page']) ? $controller->offers() : $controller->index();
$html=(string)ob_get_clean();
echo str_replace('</head>','<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head>',$html);
