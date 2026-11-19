<?php
declare(strict_types=1);
// Grafiken (.svg/.pdf) am Ende des Bausteins „Unternehmen“ (Nutzerauftrag 12.11.2026):
// Upload-Prüfung, Stand-Prüfung, HTML-Ausgabe und echtes mPDF-Rendering ohne Datenbank.
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/Helpers/helpers.php';

use App\Services\OfferPdfCompanyGraphics as Graphics;

function graphicsAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function graphicsFails(callable $fn, string $type, string $contains = ''): void {
    try { $fn(); } catch (Throwable $error) {
        if ($error instanceof $type && ($contains === '' || str_contains($error->getMessage(), $contains))) return;
        throw new RuntimeException('Unexpected '.get_class($error).': '.$error->getMessage(), 0, $error);
    }
    throw new RuntimeException('Expected '.$type.($contains !== '' ? ' ('.$contains.')' : ''));
}
function graphicsPdf(int $pages, string $label): string {
    $pdf = new \Mpdf\Mpdf(['format' => [120, 40], 'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0]);
    for ($page = 1; $page <= $pages; $page++) {
        if ($page > 1) $pdf->AddPage();
        $pdf->WriteHTML('<div style="border:1.5mm solid #0a7d3b;height:34mm;padding:3mm;font-size:16pt">'.$label.' '.$page.'</div>');
    }
    return $pdf->Output('', 'S');
}

$svg = '<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 50" width="200" height="50"><script>alert(1)</script><rect x="2" y="2" width="196" height="46" fill="none" stroke="#c0392b" stroke-width="4" onclick="x()"/><text x="12" y="32" font-size="20">SVG-Zertifikat</text></svg>';
$onePage = graphicsPdf(1, 'PDF-Grafik Seite');
$twoPages = graphicsPdf(2, 'Mehrseitig');

// Upload-Prüfung.
$svgUpload = Graphics::prepareUpload($svg, 'zertifikat.SVG');
graphicsAssert($svgUpload['mime_type'] === Graphics::MIME_SVG, 'SVG type not detected');
graphicsAssert(!str_contains($svgUpload['bytes'], '<script') && !str_contains($svgUpload['bytes'], 'onclick') && !str_contains($svgUpload['bytes'], 'DOCTYPE'), 'SVG not sanitized');
graphicsAssert(str_contains($svgUpload['bytes'], 'SVG-Zertifikat'), 'SVG content lost');
$pdfUpload = Graphics::prepareUpload($onePage, 'Urkunde.pdf');
graphicsAssert($pdfUpload === ['mime_type' => Graphics::MIME_PDF, 'bytes' => $onePage], 'Single-page PDF changed or rejected');
graphicsFails(fn() => Graphics::prepareUpload($twoPages, 'mehrseitig.pdf'), InvalidArgumentException::class, 'einseitige');
graphicsFails(fn() => Graphics::prepareUpload('%PDF-1.4 kaputt', 'kaputt.pdf'), InvalidArgumentException::class);
graphicsFails(fn() => Graphics::prepareUpload($svg, 'logo.png'), InvalidArgumentException::class, 'SVG- oder PDF');
graphicsFails(fn() => Graphics::prepareUpload($onePage, 'getarnt.svg'), InvalidArgumentException::class, 'kein gültiges SVG');
graphicsFails(fn() => Graphics::prepareUpload('<html><body>x</body></html>', 'seite.svg'), InvalidArgumentException::class, 'kein gültiges SVG');
graphicsFails(fn() => Graphics::prepareUpload('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="https://example.invalid/x.png" width="10" height="10"/></svg>', 'extern.svg'), InvalidArgumentException::class, 'externe Verweise');
graphicsFails(fn() => Graphics::prepareUpload('<svg xmlns="http://www.w3.org/2000/svg"><use href="other.svg#a"/></svg>', 'extern2.svg'), InvalidArgumentException::class, 'externe Verweise');
graphicsFails(fn() => Graphics::prepareUpload(str_repeat('a', Graphics::MAX_BYTES + 1), 'gross.svg'), InvalidArgumentException::class, '5 MB');
$local = Graphics::prepareUpload('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><rect id="r" width="5" height="5"/></defs><use href="#r"/></svg>', 'intern.svg');
graphicsAssert($local['mime_type'] === Graphics::MIME_SVG, 'Internal SVG reference rejected');

// Stand-Prüfung.
$items = [Graphics::item(Graphics::MIME_SVG, 40, $svgUpload['bytes']), Graphics::item(Graphics::MIME_PDF, 100, $onePage)];
graphicsAssert(Graphics::normalize($items) === $items && Graphics::normalize(null) === [], 'Valid graphics changed');
foreach (['hash', 'width', 'type', 'key', 'list', 'base64'] as $case) {
    $bad = $items;
    if ($case === 'hash') $bad[1]['content_base64'] = base64_encode($onePage.' ');
    if ($case === 'width') $bad[0]['width_percent'] = 101;
    if ($case === 'type') $bad[0]['mime_type'] = 'image/png';
    if ($case === 'key') $bad[0]['path'] = '/etc/passwd';
    if ($case === 'list') $bad = ['a' => $items[0]];
    if ($case === 'base64') $bad[0]['content_base64'] = '***';
    graphicsFails(fn() => Graphics::normalize($bad), DomainException::class);
}
graphicsFails(fn() => Graphics::normalize(array_fill(0, Graphics::MAX_COUNT + 1, $items[0])), DomainException::class);

// HTML: Reihenfolge, Breite, linksbündig; ohne Grafiken unverändert.
$html = Graphics::html($items);
graphicsAssert(substr_count($html, '<img ') === 2 && strpos($html, 'width:40%') < strpos($html, 'width:100%') && substr_count($html, 'text-align:left') === 2, 'Graphic HTML order/width/alignment wrong');
graphicsAssert(Graphics::html([]) === '', 'Empty graphics produced HTML');
$company = ['central' => ['company_name' => 'Beispiel GmbH', 'street' => 'Teststraße 1', 'zip' => '1010', 'city' => 'Wien', 'country' => '', 'phone' => '', 'email' => '', 'website' => '', 'uid' => '', 'company_register' => '', 'court' => '', 'legal_notes' => '', 'certifications' => ''], 'branches' => [['name' => 'Graz', 'street' => '', 'zip' => '', 'city' => 'Graz', 'country' => '', 'phone' => '', 'email' => '']], 'baseFontSize' => 9];
$plain = App\Views\OfferContactRenderer::companyPdfHtml($company);
graphicsAssert(str_ends_with($plain, '</table></div>') && !str_contains($plain, 'wenzel-company-graphic'), 'Company block changed without graphics');
graphicsAssert(App\Views\OfferContactRenderer::companyPdfHtml($company + ['graphics' => []]) === $plain, 'Empty graphics changed company block');
$withGraphics = App\Views\OfferContactRenderer::companyPdfHtml($company + ['graphics' => $items]);
graphicsAssert(str_ends_with($withGraphics, '</table>'.$html.'</div>') && str_starts_with($withGraphics, substr($plain, 0, -strlen('</table></div>'))), 'Graphics not appended at block end');

// Echtes mPDF-Rendering: PDF-Grafik als Formobjekt mit importierter Seite, Seitenumbruch im Fluss.
$render = static function (string $body, array $graphics): array {
    $pdf = new \Mpdf\Mpdf(['simpleTables' => true]);
    $pdf->compress = false;
    $pdf->showImageErrors = true;
    Graphics::register($pdf, $graphics, $body);
    $imported = count($pdf->getImportedPages());
    $pdf->WriteHTML($body);
    return ['bytes' => $pdf->Output('', 'S'), 'pages' => count($pdf->pages), 'imported' => $imported];
};
$single = $render('<p>Vorher</p>'.$withGraphics.'<p>Nachher</p>', $items);
graphicsAssert($single['imported'] === 1 && preg_match('#/TPL\d+ Do Q#', $single['bytes']) && preg_match_all('#/FO\d+ Do Q#', $single['bytes']) >= 2, 'PDF graphic not drawn as form object');
graphicsAssert(str_contains($single['bytes'], 'PDF-Grafik Seite') || str_contains($single['bytes'], '/Subtype /Form'), 'Imported page content missing');
$skipped = $render('<p>Ohne Unternehmen</p>', $items);
graphicsAssert($skipped['imported'] === 0 && !preg_match('#/TPL\d+#', $skipped['bytes']), 'Unused PDF graphic was imported');
$long = $render(str_repeat('<p>Füllzeile</p>', 48).$withGraphics, $items);
graphicsAssert($long['pages'] >= 2, 'Graphics did not flow onto the next page');
$tampered = $items; $tampered[1]['content_base64'] = base64_encode($twoPages);
graphicsFails(fn() => $render($withGraphics, $tampered), DomainException::class);
if ($path = getenv('COMPANY_GRAPHICS_TEST_PDF')) { file_put_contents($path, $single['bytes']); file_put_contents(preg_replace('/\.pdf$/', '-long.pdf', $path), $long['bytes']); }

echo "Company graphics: SVG sanitizing, single-page PDF, external references, stand integrity, block-end HTML and mPDF form-object rendering passed.\n";
