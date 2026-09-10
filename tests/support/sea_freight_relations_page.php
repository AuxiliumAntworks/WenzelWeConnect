<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Services\SeaFreightOfferService;
use App\Services\SeaFreightRenderer;
$data = ['relations'=>[
    ['origin_place'=>'Shenzhen', 'destination_place'=>'Koper', 'price'=>'3500', 'currency'=>'USD', 'notes'=>'Erste Relation'],
    ['origin_place'=>'Koper', 'destination_place'=>'Nagykanizsa', 'price'=>'1885', 'currency'=>'EUR', 'notes'=>'Zweite Relation'],
]];
if (($argv[1] ?? '') === 'save') {
    parse_str(stream_get_contents(STDIN), $_POST);
    $data = SeaFreightOfferService::dataFromPost($data);
    echo json_encode(['data'=>$data, 'pdf'=>SeaFreightRenderer::pdfHtml($data), 'plain'=>SeaFreightRenderer::plain($data)], JSON_THROW_ON_ERROR);
    exit;
}
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><script src="/vendor/uikit/uikit.min.js"></script><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>Seefracht</h1><form>
<?php echo SeaFreightRenderer::formHtml($data, '', null, [['label'=>'Hauptadresse', 'zip'=>'8055', 'city'=>'Graz'], ['label'=>'Niederlassung', 'zip'=>'6000', 'city'=>'Koper']]); ?>
<button type="submit">Speichern</button></form></main></body></html>
