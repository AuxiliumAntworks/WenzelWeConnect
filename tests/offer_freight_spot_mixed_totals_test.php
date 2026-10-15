<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';

use App\Views\OfferFreightSpotRenderer as Renderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$ltl = ['spot_type'=>'ltl','relation_uid'=>'ltl-test','quantity'=>'2','price'=>'125',
    'loading_unit_label'=>'Europalette','weight_kg'=>'500'];
$ftl = ['spot_type'=>'ftl','relation_uid'=>'ftl-test','quantity'=>'1','price'=>'700',
    'loading_unit_label'=>'Standard-Planentrailer'];
$checks = 0;
foreach (['compact','legacy'] as $layout) {
    foreach ([false,true] as $units) {
        foreach ([[],['relation_weight_mode'=>'total','relation_total_weight_kg'=>'1000'],
            ['price_up_to_quantity'=>'1'],['price_up_to_quantity'=>'1','relation_weight_mode'=>'total','relation_total_weight_kg'=>'1000']] as $variant) {
            foreach ([false,true] as $showLtl) foreach ([false,true] as $showFtl) {
                $data = ['spot_rows'=>[array_replace($ltl,$variant),$ftl],
                    'spot_pdf_price_settings_v2'=>true,'spot_show_ltl_unit_prices_pdf'=>$units,
                    'spot_show_ftl_unit_prices_pdf'=>$units,'spot_pdf_total_settings_v1'=>true,
                    'spot_show_ltl_total_price_pdf'=>$showLtl,'spot_show_ftl_total_price_pdf'=>$showFtl];
                $html = Renderer::html($data,null,$layout);
                $dom = new DOMDocument();
                @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
                $xpath = new DOMXPath($dom);
                $tables = $xpath->query('//table[contains(@style,"font-size:10pt;") and (contains(@style,"margin:12px") or contains(@style,"margin:0 0"))]');
                $summaries = [];
                foreach ($tables as $table) {
                    // Only category summary tables carry this exact margin/font combination.
                    $rows = $xpath->query('./tr | ./tbody/tr',$table);
                    $widths = [];
                    foreach ($rows as $row) {
                        $cells = $xpath->query('./td',$row);
                        $widths[] = $cells->length;
                        $last = $cells->item($cells->length-1);
                        $assert($last !== null && str_contains($last->getAttribute('style'),'text-align:right'), 'Category price is not the final right-aligned cell.');
                        $summaries[] = trim(preg_replace('/\s+/u',' ',$row->textContent));
                    }
                    $assert(count(array_unique($widths)) <= 1, 'Mixed category totals share an inconsistent table grid.');
                }
                $assert(count($summaries) === (int)$showLtl+(int)$showFtl, 'Total visibility changed.');
                if ($showLtl) {
                    $assert(str_contains($summaries[0],'Stückgut / Teilladung'), 'Mixed-freight LTL total lost its category label.');
                    $amount = empty($variant['price_up_to_quantity']) ? '250,00 EUR' : '125,00 EUR';
                    $assert(str_contains($summaries[0],$amount), 'LTL total calculation changed.');
                }
                if ($showFtl) {
                    $summary = $summaries[count($summaries)-1];
                    $assert(str_contains($summary,'Gesamtpreis Komplettladung') && str_contains($summary,'700,00 EUR'), 'FTL amount is assigned to the wrong category.');
                }
                $plain = Renderer::plain($data);
                $assert(str_contains($plain,'Gesamtpreis Stückgut / Teilladung:') === $showLtl, 'Fallback LTL visibility changed.');
                $assert(str_contains($plain,'Gesamtpreis Komplettladung:') === $showFtl, 'Fallback FTL visibility changed.');
                $checks++;
            }
        }
    }
}
// The previously requested compact, LTL-only presentation keeps its omitted label.
$assert(!str_contains(Renderer::html(['spot_rows'=>[$ltl]],null,'compact'),'Stückgut / Teilladung'), 'LTL-only compact layout changed.');
echo "Mixed freight totals: $checks layout/price/visibility combinations passed.\n";
