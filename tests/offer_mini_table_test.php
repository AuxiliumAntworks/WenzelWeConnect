<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Views\OfferContentRenderer;
use App\Views\OfferMiniTableRenderer;

$offer = textTestOffer(1);
$render = static fn(string $text): string => OfferContentRenderer::htmlForPdf($text, $offer, 1, null, null, 104);
$inspect = static function (string $html): DOMXPath {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    return new DOMXPath($dom);
};
foreach ([
    "Vorwort\nFracht | 100 €\nZoll | 0\nNachwort",
    json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorwort<br>Fracht | 100 €<br>Zoll | 0<br>Nachwort']]]]),
    json_encode(['blocks'=>[
        ['type'=>'paragraph','data'=>['text'=>'Vorwort']],
        ['type'=>'paragraph','data'=>['text'=>'Fracht | 100 €']],
        ['type'=>'paragraph','data'=>['text'=>'Zoll | 0']],
        ['type'=>'paragraph','data'=>['text'=>'Nachwort']],
    ]]),
] as $input) {
    $html = $render($input); $xpath = $inspect($html);
    contactRoleAssert($xpath->query('//table[@class="w-mini-table"]')->length === 1, 'Expected one mini table.');
    contactRoleAssert($xpath->query('//table[@class="w-mini-table"]/tr')->length === 2, 'Expected two rows.');
    contactRoleAssert(trim($xpath->query('//table[@class="w-mini-table"]/tr[2]/td[2]')[0]->textContent) === '0', 'Zero lost.');
    contactRoleAssert(strpos($html,'Vorwort') < strpos($html,'<table') && strpos($html,'</table>') < strpos($html,'Nachwort'), 'Surrounding prose moved.');
}
$input = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>A | B</b><br>C | | 0 |<br>&lt;img src=x onerror=alert(1)&gt; | Ende']]]]);
$html = $render($input); $xpath = $inspect($html);
contactRoleAssert($xpath->query('//tr[1]/td[1]/b')->length === 1 && $xpath->query('//tr[1]/td[2]/b')->length === 1, 'Formatting across cells lost.');
contactRoleAssert($xpath->query('//tr[2]/td')->length === 4 && trim($xpath->query('//tr[2]/td[2]')[0]->textContent) === '', 'Empty cells lost.');
contactRoleAssert($xpath->query('//img[@onerror]')->length === 0, 'Encoded HTML became executable.');
$html = $render("A | B\n{pdf_pagebreak}\nC | D");
contactRoleAssert(substr_count($html, 'class="w-mini-table"') === 2 && str_contains($html, '</table>'), 'Page break did not separate tables.');
contactRoleAssert(!preg_match('/<td[^>]*>[^<]*<!--WENZEL_PDF_PAGEBREAK-->/', $html), 'Page break ended up in a table cell.');
orderingAssertSame('<p>Normal <b>Text</b></p>', OfferMiniTableRenderer::html('<p>Normal <b>Text</b></p>'), 'Non-table text changed.');
orderingAssertSame('<h3>A | B</h3>', OfferMiniTableRenderer::html('<h3>A | B</h3>'), 'Heading converted unexpectedly.');
contactRoleAssert(str_contains(OfferContentRenderer::plainForPdf('A | B', $offer, 1, 104), 'A | B'), 'Plain output lost text.');
$html = $render("Birkfeld | 29.9.2026\nSchiff | Linah voy 640 e\noder\nBirkfeld | 07.10.2026\nYokohama | 14.12.2026 (selbe Ankunft wie oben, da selbes Feeder Shanghai - Yokohama)\nOder\nBirkfeld | 13.10.2026\nSchiff | AL NASRIYAH voy 642 e");
$xpath = $inspect($html);
contactRoleAssert($xpath->query('//table[@class="w-mini-table"]')->length === 3, 'Expected three separate tables.');
foreach ($xpath->query('//table[@class="w-mini-table"]/tr') as $row) {
    $cells = $xpath->query('./td', $row);
    orderingAssertSame('25.0000%', $cells[0]->getAttribute('width'), 'Label widths differ between tables.');
    orderingAssertSame('75.0000%', $cells[1]->getAttribute('width'), 'Value widths depend on content.');
}
$xpath = $inspect($render('A | B | C | D'));
foreach ($xpath->query('//table[@class="w-mini-table"]/tr/td') as $cell) {
    orderingAssertSame('25.0000%', $cell->getAttribute('width'), 'Multi-column tables must divide width equally.');
}
echo "offer_mini_table_test: OK\n";
