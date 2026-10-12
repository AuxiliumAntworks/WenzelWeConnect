<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$items = array_map([Options::class, 'normalizeItem'], [
    ['title'=>'Ladehilfe <A>', 'price_mode'=>'percent_freight', 'price_value'=>'8.5', 'minimum_value'=>'25', 'transit_time'=>'24/48h', 'description'=>'Hinweis A', 'scale_rows'=>[['label'=>'Stufe A','runtime'=>'24h','price'=>'€ 8,50']], 'countries'=>['AT','DE'], 'category_codes'=>['ltl']],
    ['title'=>'Aviso B', 'price_mode'=>'absolute', 'price_value'=>'0', 'description'=>'Hinweis B', 'countries'=>['AT','IT'], 'category_codes'=>['ltl','ftl']],
    ['title'=>'Sonderleistung C', 'price_mode'=>'on_request', 'description'=>'Hinweis C', 'countries'=>['AT','HU'], 'category_codes'=>['ltl']],
]);

// Serialize the actual view fields in their visible order, as the browser does.
$postFor = static function (array $ordered): array {
    $pairs = [];
    foreach ($ordered as $index => $item) {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">'.Renderer::rowHtml($item, $index, 'service', true), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        foreach ($xpath->query('//input[@name]|//select[@name]|//textarea[@name]') as $field) {
            $value = $field->tagName === 'textarea' ? $field->textContent : $field->getAttribute('value');
            if ($field->tagName === 'select') {
                $selected = $xpath->query('option[@selected]', $field)->item(0);
                $value = $selected ? $selected->getAttribute('value') : '';
            }
            $pairs[] = urlencode($field->getAttribute('name')).'='.urlencode($value);
        }
    }
    parse_str(implode('&', $pairs), $post);
    return $post;
};

foreach ([[2,0,1], [1,2,0], [2,1], [1,0,2]] as $order) {
    $expected = array_map(static fn(int $index): array => $items[$index], $order);
    $actual = Options::optionsFromPost($postFor($expected));
    $assert($actual === $expected, 'Reordering/deleting detached a title from its price, description, countries, category or scale.');
    $data = ['service_options_source'=>'offer_snapshot', 'service_options'=>$actual];
    $serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10')->execute([json_encode($data, JSON_THROW_ON_ERROR)]);
    $stored = json_decode((string)$serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    $assert($stored['service_options'] === $expected, 'Stored order or values changed.');
    $block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
    $output = Options::outputItems($block, $stored);
    $assert(array_column($output, 'title') === array_column($expected, 'title'), 'Offer output changed stored order.');
    $pdf = Renderer::pdfHtml($block, $output, []);
    $last = -1;
    foreach ($expected as $item) {
        $pos = strpos($pdf, htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $assert($pos !== false && $pos > $last, 'PDF order differs from the saved order.');
        $last = $pos;
    }
}
echo "Additional services: reordered view fields, complete row values, deletion, SQLite storage/readback and PDF order passed.\n";
