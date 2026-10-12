<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;
session_start();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['accordion_items'] = Options::optionsFromPost($_POST, 'service');
    header('Location: /preview'); exit;
}
$items = $_SESSION['accordion_items'] ?? array_map([Options::class, 'normalizeItem'], [
    ['title'=>'Ladehilfe für lange und sperrige Sonderbauteile mit zusätzlichem Personalbedarf', 'price_mode'=>'percent_freight', 'price_value'=>'8.5','minimum_value'=>'25', 'transit_time'=>'24/48h','description'=>'Synthetischer Hinweis', 'scale_rows'=>[['label'=>'Standard','runtime'=>'24h','price'=>'€ 8,50']], 'countries'=>['AT'], 'category_codes'=>['ltl']],
    ['title'=>'Telefonisches Aviso','price_mode'=>'absolute','price_value'=>'0','countries'=>['AT']],
    ['title'=>'Sonderleistung','price_mode'=>'on_request','countries'=>['AT']],
]);
$model = ['view'=>'edit-form','prefix'=>'service','items'=>$items, 'isAdditionalServicesContext'=>true];
if (isset($_GET['before'])) { $model['isAdditionalServicesContext'] = false; }
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Zusatzleistungen – isolierte Prüfung</title>
<?php foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset): ?><link rel="stylesheet" href="/<?= $asset ?>"><?php endforeach; ?>
</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><h1>Zusatzleistungen</h1><form method="post"><div class="uk-grid-small" uk-grid><?= Renderer::optionsFormHtml($model) ?></div><button class="uk-button uk-button-primary uk-margin" type="submit">Testdaten speichern</button></form></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>
