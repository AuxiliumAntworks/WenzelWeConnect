<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';

use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
$snapshot = ($argv[1] ?? '') === 'snapshot';
$items = $snapshot ? Options::additionalServicesSnapshotForBlock($block) : [];
$data = $snapshot ? ['service_options_source'=>'offer_snapshot', 'service_options'=>$items] : [];
echo '<!doctype html><meta charset="utf-8"><form method="post" action="/system/offers/block-edit/">'
    .'<input type="hidden" name="_csrf" value="fixture-csrf">'
    .'<input type="hidden" name="offer_id" value="1"><input type="hidden" name="id" value="10">'
    .'<input type="hidden" name="w_save_action" value="save">'
    .'<textarea name="content" data-editorjs="on">Einleitung</textarea>'
    .Renderer::optionsFormHtml(Options::formData($items, 'service', $block, $data))
    .'<button type="submit" name="save_action" value="save">Baustein speichern</button>'
    .'<button type="submit" name="save_action" value="save_next">Speichern und weiter</button></form>'
    .'<script src="/vendor/editorjs/editorjs.umd.js"></script>'
    .'<script src="/vendor/editorjs/header.umd.js"></script>'
    .'<script src="/vendor/editorjs/list.umd.js"></script>'
    .'<script src="/assets/admin/editorjs-init.js"></script>';
