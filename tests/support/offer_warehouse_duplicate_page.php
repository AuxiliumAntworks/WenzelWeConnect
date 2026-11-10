<?php
declare(strict_types=1);

// Synthetic warehouse module editor for tests/offer_warehouse_duplicate_browser_test.js (no database, no production data).
require __DIR__.'/offer_warehouse_bootstrap.php';

use App\Services\OfferWarehouseCatalogService as Catalog;
use App\Views\OfferWarehouseRenderer as Renderer;

Catalog::saveSettings(['locations' => 'Testlager | orders@example.test | Lagerteam']);
$form = Renderer::formHtml(['warehouse_location' => 'Testlager', 'warehouse_modules' => [
    ['type' => 'storage', 'title' => 'Einlagern Testkunde', 'unit' => 'per_month_per_sqm', 'price_value' => '4,20', 'quantity' => '40', 'storage_type' => 'Regallager', 'loading_unit' => 'Palette', 'storage_location' => 'Halle 2', 'description' => "Trocken\nStapeln"],
    ['type' => 'outbound', 'title' => 'Auslieferung mit sehr langer Bezeichnung für den Umbruch im Kopfbereich des Moduls', 'unit' => 'per_operation', 'price_value' => ''],
]]);
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    .'<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css">'
    .'<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head>'
    .'<body><main class="uk-container uk-margin-top"><form method="post" action="/save" id="offerForm"><div class="uk-grid-small" uk-grid>'.$form.'</div><button type="submit" class="uk-button w-primary">Speichern</button></form></main></body></html>';
