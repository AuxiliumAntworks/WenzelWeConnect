<?php
declare(strict_types=1);
require __DIR__.'/offer_warehouse_bootstrap.php';
$data = ['warehouse_modules' => [
    ['type'=>'storage','title'=>'Lagerung von Paletten und sperrigen Sonderbauteilen mit langfristiger Bereitstellung','unit'=>'per_month_per_sqm','price_value'=>'0','quantity'=>'40','storage_location'=>'Halle 2','description'=>'Synthetische Testdaten'],
    ['type'=>'outbound','title'=>'Auslagern','unit'=>'per_operation','price_value'=>'12,50'],
    ['type'=>'special_services','title'=>'Zusatzleistung','price_value'=>''],
]];
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Lagerlogistik – isolierte Prüfung</title>
<?php foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset): ?><link rel="stylesheet" href="/<?= $asset ?>"><?php endforeach; ?>
</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><h1>Lagerlogistik</h1><form onsubmit="return false"><div class="uk-grid-small" uk-grid><?= App\Views\OfferWarehouseRenderer::formHtml($data) ?></div><button type="submit" class="uk-button uk-button-default">Formular prüfen</button></form></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>
