<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Einleitungsbausteine mit „Blocksatz“ wurden im PDF linksbündig gesetzt,
// weil mPDF text-align:justify nicht vom Wrapper-DIV in die Absätze übernimmt. Beide PDF-Wege
// (Wenzel-Pfad und Mandantenpfad, alle Mandanten/Vorlagen) setzen die Ausrichtung jetzt direkt an den Absätzen.
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
require_once $root.'/app/bootstrap.php';
require_once $root.'/app/Helpers/helpers.php';

use App\Views\OfferContentRenderer;

function introAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }

// 1) Beide Renderer richten die Einleitung an den Absätzen aus.
$legacy = (string)file_get_contents($root.'/app/Views/OfferPdfDocumentRenderer.php');
introAssert(str_contains($legacy, '$introPartHtml = \App\Views\OfferContentRenderer::applyTextAlign($introPartHtml, $introAlign);'), 'Wenzel-Pfad: Einleitungstext ohne Absatzausrichtung');
introAssert(str_contains($legacy, 'applyTextAlign($introOverrideHtml, $introAlign)'), 'Wenzel-Pfad: übersteuerte Einleitung ohne Absatzausrichtung');
$tenant = (string)file_get_contents($root.'/app/Tenancy/TenantOfferPdfDocument.php');
introAssert(preg_match('/if\(\$isIntro\)\{\s*(?:\/\/[^\n]*\n\s*)?\$html\.=OfferContentRenderer::applyTextAlign\(\$contentHtml,\$align\);/', $tenant) === 1, 'Mandantenpfad: Einleitung ohne Absatzausrichtung');

// 2) Echte mPDF-Geometrie: Nicht-letzte Zeilen enden im Blocksatz exakt am rechten Rand.
$content = json_encode(['blocks' => [
    ['type' => 'paragraph', 'data' => ['text' => 'Wir bedanken uns für das entgegengebrachte Interesse an unserem Unternehmen und einer langfristigen Zusammenarbeit.']],
    ['type' => 'paragraph', 'data' => ['text' => 'Auf Basis der erhaltenen Informationen möchten wir Ihnen wie folgt unsere Frachtkosten Österreich anbieten.']],
    ['type' => 'paragraph', 'data' => ['text' => 'Sollten sich während der Prüfung unseres Angebotes Fragen auftun, stehen wir Ihnen jederzeit gerne zur Verfügung!']],
    ['type' => 'paragraph', 'data' => ['text' => 'Name<br><small>Funktion</small><br>']],
]], JSON_UNESCAPED_UNICODE);
$css = '<style>.offer-intro-content p { margin-left:0; padding-left:0; text-indent:0; } .offer-text-block p, .offer-intro-content p, .freight-free-text p { text-align:inherit; }</style>';

/** @return list<array{x:float,text:string}> */
function introLines(string $html): array {
    $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 20, 'margin_right' => 20, 'default_font' => 'Montserrat', 'default_font_size' => 10, 'simpleTables' => true, 'useSubstitutions' => false, 'tempDir' => sys_get_temp_dir()]);
    $mpdf->WriteHTML($html);
    $pdf = tempnam(sys_get_temp_dir(), 'intro');
    file_put_contents($pdf, $mpdf->Output('', 'S'));
    $xml = shell_exec('pdftotext -bbox-layout '.escapeshellarg($pdf).' - 2>/dev/null');
    @unlink($pdf);
    introAssert(is_string($xml) && $xml !== '', 'pdftotext nicht verfügbar');
    preg_match_all('/<line xMin="[\d.]+" yMin="[\d.]+" xMax="([\d.]+)"[^>]*>(.*?)<\/line>/s', $xml, $m, PREG_SET_ORDER);
    return array_map(static fn(array $l): array => ['x' => (float)$l[1], 'text' => trim(html_entity_decode(strip_tags(preg_replace('/<\/word>\s*<word[^>]*>/', ' ', $l[2]))))], $m);
}

$align = 'justify';
$wrapperOnly = OfferContentRenderer::wrapHtmlBlock(editorjs_html($content), 'offer-intro-content', OfferContentRenderer::textAlignStyle($align));
$fixed = OfferContentRenderer::wrapHtmlBlock(OfferContentRenderer::applyTextAlign(editorjs_html($content), $align), 'offer-intro-content', OfferContentRenderer::textAlignStyle($align));

$before = introLines($css.$wrapperOnly);
$after = introLines($css.$fixed);
$full = static fn(array $lines): array => array_values(array_filter($lines, static fn(array $l): bool => str_starts_with($l['text'], 'Wir bedanken') || str_starts_with($l['text'], 'Auf Basis') || str_starts_with($l['text'], 'Sollten sich')));
$afterFull = $full($after);
$beforeFull = $full($before);
introAssert(count($afterFull) === 3 && count($beforeFull) === 3, 'Erste Absatzzeilen nicht gefunden: '.json_encode($after, JSON_UNESCAPED_UNICODE));
$edges = array_column($afterFull, 'x');
introAssert(max($edges) - min($edges) < 0.5, 'Blocksatz: Zeilen enden nicht bündig '.json_encode($edges));
$oldEdges = array_column($beforeFull, 'x');
introAssert(max($oldEdges) - min($oldEdges) > 5, 'Ausgangsfehler nicht reproduziert (mPDF-Verhalten geändert?) '.json_encode($oldEdges));
// Zeilenumbrüche bleiben gleich, nur die Wortabstände ändern sich.
introAssert(array_column($before, 'text') === array_column($after, 'text'), 'Zeilenumbrüche haben sich verändert');
// Zeilen vor <br> (Unterschriftsblock) und letzte Absatzzeilen werden nicht gestreckt.
$nameLine = array_values(array_filter($after, static fn(array $l): bool => $l['text'] === 'Name'));
introAssert($nameLine !== [] && $nameLine[0]['x'] < 200, 'Unterschriftszeile wurde gestreckt');

// 3) Linksbündig bleibt linksbündig (keine Änderung bei „Linksbündig“).
introAssert(str_contains(OfferContentRenderer::applyTextAlign('<p>x</p>', 'left'), 'text-align:left;'), 'Linksbündig nicht gesetzt');

echo "offer_pdf_intro_justify_test: OK\n";
