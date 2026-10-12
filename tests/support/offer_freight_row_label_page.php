<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_matrix_bootstrap.php';
use App\Services\OfferFreightRowLabelService as Label;
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as Pdf;
use App\Views\OfferFreightPdfRenderer as PdfRenderer;
session_start(); matrixStorageSeed(); Matrix::materialize($contactPdo,10,50,120,77);
if ($_SERVER['REQUEST_METHOD']==='POST') { $_SESSION['row_flags']=$_POST['offer_row_from']??[]; header('Location: /preview'); exit; }
Label::save($contactPdo,10,120,50,$_SESSION['row_flags']??[],77);Matrix::syncSnapshot($contactPdo,10,50,120,77);
$customerRows=$contactPdo->query('SELECT price_row_id AS id,from_text AS row_label FROM offer_freight_tariff_lines WHERE block_instance_id=120 GROUP BY price_row_id ORDER BY price_row_id')->fetchAll();
$customerRows[]=['id'=>999,'row_label'=>'123 Europaletten mit sehr langer Lademittelbezeichnung'];
$zones=$contactPdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=50 ORDER BY id')->fetchAll();
$zonePlzMap=[801=>'8010–8055',802=>'74–75'];$offerId=10;$blockInstanceId=120;$selectedSetId=50;$offerLineByRowZone=[];
foreach($contactPdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120')->fetchAll() as $line){$offerLineByRowZone[$line['price_row_id'].'_'.$line['zone_id']]=$line;}
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Frachtmatrix – isolierte Prüfung</title>
<?php foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset): ?><link rel="stylesheet" href="/<?= $asset ?>"><?php endforeach; ?>
</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><h1>Frachtmatrix</h1><section id="customer-matrix" class="uk-card uk-card-default w-card">
<?php
// Exercise the actual complete table markup, including its existing tools/prices.
$source=file_get_contents(__DIR__.'/../../'.(isset($_GET['before']) ? 'baseline/' : '').'app/Views/offers/freight.php');
$start=strpos($source, '        echo \'<form id="customerMatrixForm"');
$end=strpos($source, "        $".'legendLong =', $start);
$markup=substr($source,$start,$end-$start);
$markup=str_replace("__DIR__.'/freight-row-label.php'",var_export(__DIR__.'/../../app/Views/offers/freight-row-label.php',true),$markup);
eval($markup);
?>
<button class="uk-button uk-button-primary uk-margin" form="customerMatrixForm">Testdaten speichern</button></section>
<h2>Angebots-/PDF-Ausgabe</h2><?= PdfRenderer::html(Pdf::prepare(Pdf::customerMatrixRows($contactPdo,10,120,50),120)) ?></main>
<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/offer-freight-row-label.js"></script></body></html>
