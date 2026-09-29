<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
use App\Services\OfferExternalOrderService;
$_SESSION = ['_csrf'=>'fixture'];
$pdo = new PDO('sqlite:'.$argv[1], null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE IF NOT EXISTS offers (id INTEGER PRIMARY KEY, shippingnet_order_number TEXT, external_order_numbers_json TEXT, updated_at TEXT)');
$pdo->exec("INSERT OR IGNORE INTO offers VALUES (1,'SN-ALT',NULL,NULL)");
parse_str($argv[2] ?? '', $post);
if ($post) {
    if (($post['_csrf'] ?? '') !== 'fixture') { throw new RuntimeException('Invalid fixture CSRF'); }
    (new OfferExternalOrderService())->update($pdo, (int)$post['offer_id'], $post);
}
$o = $pdo->query('SELECT * FROM offers WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$canEditExternalOrders = ($argv[3] ?? '') !== 'readonly';
$externalOrdersReady = true;
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main style="max-width:960px;margin:20px auto;padding:12px"><div class="w-offer-contact-grid"><div id="reference-contact-card" class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">Disponenten</div><div class="w-card-title">Testkontakt</div></div>';
require __DIR__.'/../../app/Views/offers/external-orders.php';
echo '</div></main></body></html>';
