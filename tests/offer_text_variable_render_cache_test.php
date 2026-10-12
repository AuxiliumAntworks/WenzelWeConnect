<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferTextVariableService as Variables;

// PDF-Erzeugung: Variablen je Angebot/Benutzer nur einmal auflösen, ohne veraltete Werte außerhalb des Renderlaufs.
$text = 'Hallo {customer.name} – {render_probe} – {{mandant_signatur}}';
textTestGlobal('render_probe', 'vorher');
$uncached = Variables::replace($text, textTestOffer(), 10, 104);
orderingAssertSame(true, str_contains($uncached, 'vorher'), 'Global variable not resolved.');

$result = Variables::withRenderCache(static function () use ($text, $uncached): array {
    $first = Variables::replace($text, textTestOffer(), 10, 104);
    textTestGlobal('render_probe', 'nachher');
    $second = Variables::replace($text, textTestOffer(), 10, 104);
    $nested = Variables::withRenderCache(static fn(): string => Variables::replace($text, textTestOffer(), 10, 104));
    $otherOffer = textTestOffer();
    $otherOffer['customer_name'] = 'Andere GmbH';
    $other = Variables::replace($text, $otherOffer, 10, 104);
    return [$first, $second, $nested, $other];
});
[$first, $second, $nested, $other] = $result;
orderingAssertSame($uncached, $first, 'Cached render output must equal uncached output.');
orderingAssertSame($first, $second, 'Variable map must be resolved only once per render.');
orderingAssertSame($first, $nested, 'Nested render must reuse the outer cache.');
orderingAssertSame(true, str_contains($other, 'Andere GmbH') && str_contains($other, 'nachher'), 'Different offer data must not reuse another map.');

$after = Variables::replace($text, textTestOffer(), 10, 104);
orderingAssertSame(true, str_contains($after, 'nachher'), 'Cache must end with the render.');

try {
    Variables::withRenderCache(static function () use ($text): void {
        Variables::replace($text, textTestOffer(), 10, 104);
        throw new RuntimeException('render failed');
    });
} catch (RuntimeException) {}
textTestGlobal('render_probe', 'danach');
orderingAssertSame(true, str_contains(Variables::replace($text, textTestOffer(), 10, 104), 'danach'), 'Failed render must clear the cache.');

$source = (string)file_get_contents(dirname(__DIR__).'/app/Services/OfferPdfGenerationService.php');
orderingAssertSame(1, preg_match('/function render\(.*?\{\s*\/\/[^\n]*\n\s*return OfferTextVariableService::withRenderCache\(/s', $source), 'PDF render must run inside the variable render cache.');

echo "offer text variable render cache test passed\n";
