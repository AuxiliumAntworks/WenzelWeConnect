<?php
declare(strict_types=1);
require __DIR__.'/support/offer_warehouse_bootstrap.php';

use App\Services\OfferWarehouseService as Warehouse;
use App\Views\OfferWarehouseRenderer as Renderer;

$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$items = [
    ['type'=>'storage', 'title'=>'Lagerung A', 'unit'=>'per_month_per_sqm', 'price_value'=>'0', 'quantity'=>'40', 'storage_type'=>'Blocklager', 'storage_location'=>'Halle A', 'loading_unit'=>'Palette', 'description'=>'Lagerhinweis'],
    ['type'=>'outbound', 'title'=>'Auslagern B', 'unit'=>'per_operation', 'price_value'=>'12,50', 'description'=>'Auslagerhinweis'],
    ['type'=>'special_services', 'title'=>'Sonderleistung C', 'price_value'=>'', 'description'=>'Nach Vereinbarung'],
];
foreach ([[2,0,1], [1,2,0], [2,1]] as $order) {
    $ordered = array_map(static fn(int $index): array => $items[$index], $order);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">'.Renderer::formHtml(['warehouse_modules'=>$ordered]), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom); $pairs = [];
    foreach ($xpath->query('//input[@name]|//select[@name]|//textarea[@name]') as $field) {
        $value = $field->tagName === 'textarea' ? $field->textContent : $field->getAttribute('value');
        if ($field->tagName === 'select') {
            $selected = $xpath->query('option[@selected]', $field)->item(0) ?? $xpath->query('option', $field)->item(0);
            $value = $selected ? $selected->getAttribute('value') : '';
        }
        $pairs[] = urlencode($field->getAttribute('name')).'='.urlencode($value);
    }
    parse_str(implode('&', $pairs), $post);
    $data = Warehouse::dataFromPost($post);
    $modules = $data['warehouse_modules'];
    $assert(array_column($modules, 'title') === array_column($ordered, 'title'), 'Warehouse save changed visible order.');
    foreach ($ordered as $index => $row) {
        foreach ($row as $field => $value) $assert($modules[$index][$field] === $value, 'Warehouse order detached '.$field.' from '.$row['title']);
        $assert($modules[$index]['sort_order'] === ($index + 1) * 10, 'Warehouse sort_order differs from visible order.');
    }
    $saved = new PDO('sqlite::memory:');
    $saved->exec('CREATE TABLE block_data (data_json TEXT)');
    $saved->prepare('INSERT INTO block_data VALUES (?)')->execute([json_encode($data, JSON_THROW_ON_ERROR)]);
    $readback = json_decode($saved->query('SELECT data_json FROM block_data')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    $pdf = Renderer::pdfHtml($readback); $last = -1;
    foreach ($ordered as $row) {
        $pos = strpos($pdf, $row['title']);
        $assert($pos !== false && $pos > $last, 'Warehouse PDF order differs from stored order.');
        $last = $pos;
    }
}
echo "Warehouse reorder: view fields, full row values, sort_order, SQLite roundtrip and PDF order passed.\n";
