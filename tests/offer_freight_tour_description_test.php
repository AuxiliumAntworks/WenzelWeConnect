<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_spot_bootstrap.php';
use App\Views\OfferFreightSpotRenderer as Renderer;
function descriptionCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$render = static function (string $description): array {
    // Exercise the same freight renderer used by the offer/PDF output.
    $data = ['spot_tours'=>[['rate'=>'85', 'unit'=>'hour', 'description'=>$description]]];
    return [Renderer::html($data), Renderer::plain($data)];
};
foreach (['', '{"time":1790238936966,"blocks":[],"version":"2.31.6"}', '{"blocks":[{"type":"paragraph","data":{"text":""}}]}'] as $empty) {
    [$html, $plain] = $render($empty);
    descriptionCheck(!str_contains($html, '>Beschreibung</span>'), 'Empty description must hide its row.');
    descriptionCheck(!str_contains($html.$plain, '"blocks"') && !str_contains($html, '&quot;blocks&quot;'), 'Editor JSON must not leak.');
}
$rich = json_encode(['time'=>1790238936966, 'version'=>'2.31.6', 'blocks'=>[
    ['type'=>'paragraph', 'data'=>['text'=>'Abholung <b>vormittags</b><br>Tor 2 &amp; 3']],
    ['type'=>'list', 'data'=>['style'=>'ordered', 'items'=>['Aviso', 'Entladung']]],
]], JSON_THROW_ON_ERROR);
[$html, $plain] = $render($rich);
descriptionCheck(str_contains($html, '<b>vormittags</b>') && str_contains($html, '<ol>'), 'Rich description formatting must render.');
descriptionCheck(str_contains($plain, 'Abholung vormittags') && str_contains($plain, 'Aviso') && !str_contains($plain, '"blocks"'), 'Plain output must decode Editor content.');
[$html, $plain] = $render("Tor <Nord> & Süd\nBitte anrufen");
descriptionCheck(str_contains($html, 'Tor &lt;Nord&gt; &amp; Süd<br') && str_contains($plain, "Tor <Nord> & Süd\nBitte anrufen"), 'Existing plain text and line breaks must remain.');
[$html] = $render('{"blocks":[{"type":"paragraph","data":{"text":"<b onclick=\"alert(1)\">Hinweis</b><img src=\"x\" onerror=\"alert(1)\">"}}]}');
descriptionCheck(str_contains($html, '<b>Hinweis</b>') && !str_contains($html, 'onclick') && !str_contains($html, 'onerror'), 'Editor markup must be sanitized.');
echo "Tour description: empty Editor JSON, rich text, legacy plain text and escaping passed.\n";
