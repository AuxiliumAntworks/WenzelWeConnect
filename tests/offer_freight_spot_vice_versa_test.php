<?php
declare(strict_types=1);
// Checkbox „vice versa“ je Komplettladungs-Relation im Tagespreis-Baustein (Nutzerauftrag 11.11.2026).
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
require_once __DIR__.'/../app/Helpers/admin.php';

use App\Services\OfferFreightSpotService as Spot;
use App\Views\OfferFreightSpotRenderer as Renderer;
use App\Views\ViewRenderer;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};

// Bestandsdaten bleiben ohne neuen Schlüssel; Teilladung ignoriert das Feld.
$legacy = Spot::normalizeRows([
    ['spot_type'=>'ftl', 'sender_zip'=>'8055', 'recipient_zip'=>'9000', 'quantity'=>'1', 'price'=>'10'],
    ['spot_type'=>'ltl', 'sender_zip'=>'8055', 'recipient_zip'=>'9000', 'quantity'=>'1', 'price'=>'10', 'vice_versa'=>'1'],
    ['spot_type'=>'ftl', 'sender_zip'=>'8055', 'recipient_zip'=>'9000', 'quantity'=>'1', 'price'=>'10', 'vice_versa'=>'0'],
]);
$assert(!array_key_exists('vice_versa', $legacy[0]) && !array_key_exists('vice_versa', $legacy[1]) && !array_key_exists('vice_versa', $legacy[2]), 'Unexpected vice_versa key.');
$assert(!Spot::relationViceVersa($legacy[1] + ['vice_versa'=>'1']), 'LTL must never be vice versa.');

$post = ['spot_ftl_relations' => [
    ['sender_zip'=>'9000', 'sender_city'=>'Murska Sobota', 'recipient_zip'=>'8055', 'recipient_city'=>'Graz', 'vice_versa'=>'1', 'positions'=>[
        ['quantity'=>'1', 'trailer'=>'Planentrailer', 'loading_type'=>'side', 'price'=>'491,20'],
        ['quantity'=>'1', 'trailer'=>'Mega', 'loading_type'=>'rear', 'price'=>'500'],
    ]],
    ['sender_zip'=>'8055', 'recipient_zip'=>'80331', 'positions'=>[
        ['quantity'=>'1', 'trailer'=>'Planentrailer', 'loading_type'=>'side', 'price'=>'800'],
    ]],
]];
$rows = Spot::normalizeRows(Spot::rowsFromPost($post, []));
$assert(count($rows) === 3, 'Unexpected row count: '.count($rows));
$assert(($rows[0]['vice_versa'] ?? '') === '1' && ($rows[1]['vice_versa'] ?? '') === '1', 'vice versa not stored on each position row.');
$assert(!array_key_exists('vice_versa', $rows[2]), 'Unchecked relation must not store vice versa after normalize.');

// Editor: Wiederherstellung und Checkbox-Zustand.
$groups = Spot::ftlGroups($rows);
$assert(count($groups) === 2 && Spot::relationViceVersa($groups[0]) && !Spot::relationViceVersa($groups[1]), 'Editor groups lost vice versa.');
$view = new ViewRenderer();
$checked = $view->render('offers/spot/ftl-relation', ['relationIndex'=>0, 'row'=>$groups[0]]);
$unchecked = $view->render('offers/spot/ftl-relation', ['relationIndex'=>1, 'row'=>$groups[1]]);
$assert((bool)preg_match('/name="spot_ftl_relations\[0\]\[vice_versa\]" value="1"\s*checked/', $checked), 'Checked checkbox missing.');
$assert(str_contains($unchecked, 'name="spot_ftl_relations[1][vice_versa]" value="1"') && !preg_match('/\[vice_versa\]" value="1"\s*checked/', $unchecked), 'Unchecked checkbox wrong.');
$assert(str_contains($checked, '> vice versa</label>'), 'Checkbox label missing.');

// PDF: Doppelpfeil + Hinweis nur bei gesetzter Checkbox; Preise unverändert.
$html = Renderer::html(['spot_rows'=>$rows, 'spot_pdf_price_settings_v2'=>true, 'spot_show_ftl_unit_prices_pdf'=>true,
    'spot_pdf_total_settings_v1'=>true, 'spot_show_ftl_total_price_pdf'=>true]);
$assert(substr_count($html, '&#8596;') === 1 && substr_count($html, '>vice versa</span>') === 1, 'Vice versa marker count wrong.');
$assert(substr_count($html, '&#8594;</td>') === 1, 'Normal relation must keep the single arrow.');
$assert(str_contains($html, '1.791,20 EUR'), 'FTL total changed by vice versa.');

// Identische Folge-Relation mit abweichendem vice-versa-Zustand erhält eigenen Kopf.
$same = Spot::normalizeRows(Spot::rowsFromPost(['spot_ftl_relations'=>[
    ['sender_zip'=>'8055', 'recipient_zip'=>'9000', 'vice_versa'=>'1', 'positions'=>[['quantity'=>'1', 'price'=>'10']]],
    ['sender_zip'=>'8055', 'recipient_zip'=>'9000', 'positions'=>[['quantity'=>'1', 'price'=>'20']]],
]], []));
$html2 = Renderer::html(['spot_rows'=>$same]);
$assert(str_contains($html2, 'Relation 01') && str_contains($html2, 'Relation 02'), 'Different vice versa state must not share a relation header.');

// Textfassung bleibt unverändert (Nutzerentscheidung 11.11.2026).
$plain = Renderer::plain(['spot_rows'=>$rows]);
$assert(!str_contains($plain, 'vice versa') && !str_contains($plain, '↔'), 'Plain text must stay unchanged.');

// Editor-Titel: Doppelpfeil per JavaScript bei gesetzter Checkbox.
$js = (string)file_get_contents(__DIR__.'/../public/assets/admin/offer-relation-collapse.js');
$assert(str_contains($js, "[name$=\"[vice_versa]\"]") && str_contains($js, "' ↔ '"), 'Editor title double arrow missing.');

echo "offer_freight_spot_vice_versa_test: OK\n";
