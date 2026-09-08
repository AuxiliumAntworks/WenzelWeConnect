<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy=file_get_contents($root.'/public/index.php');
$service=file_get_contents($root.'/app/Services/OfferPdfDownloadService.php');
$view=file_get_contents($root.'/app/Views/offers/download-log.php');
foreach([$controller,$legacy,$service,$view] as $source){if(!is_string($source)){throw new RuntimeException('offer PDF download structure source unavailable');}}
foreach(['wenzel_offer_download_log_page_dispatch','wenzel_offer_pdf_archive_download_dispatch','wenzel_offer_pdf_download_dispatch'] as $dispatcher){if(str_contains($legacy,'function '.$dispatcher)){throw new RuntimeException('legacy PDF download dispatcher remains: '.$dispatcher);}}
if(!str_contains($controller,'OfferPdfDownloadService::pageData(')||!str_contains($controller,"render('offers/download-log',")){throw new RuntimeException('Download log must render prepared data');}
$archive=file_get_contents($root.'/app/Services/OfferPdfArchiveService.php');
if(!str_contains($archive,"str_starts_with(\$binary,'%PDF')")||!str_contains($archive,"hash('sha256',\$binary)")||!str_contains($archive,'dirname(__DIR__, 2)')||!str_contains($view,'PDF-Zugriffe')){throw new RuntimeException('PDF download integrity or view integration incomplete');}
echo "offer PDF download new structure test passed\n";
