<?php

declare(strict_types=1);

require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\SvgSanitizer;
use App\Services\SvgSelfContained;

$fail = static function (string $message): never { fwrite(STDERR, 'FAIL: '.$message."\n"); exit(1); };
$pdfRule = '~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i';
$noReference = '~\b(?:href|src)\s*=|url\s*\(|@import~i';
$rejects = static function (string $svg, string $label) use ($fail): void {
    try { SvgSelfContained::fromUpload($svg); } catch (RuntimeException) { return; }
    $fail($label.' was not rejected');
};

// Muster des Produktivfalls (Illustrator-Export): Zuschnitt auf die gesamte Zeichenfläche.
$fullClip = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="35.212" viewBox="0 0 200 35.212"><defs><clipPath id="clip-path"><rect width="200" height="35.212" fill="none"/></clipPath></defs><g id="Group" clip-path="url(#clip-path)"><path d="M10 5h50v20H10Z" fill="#264963"/></g></svg>';
$converted = SvgSelfContained::fromUpload($fullClip);
if (preg_match($noReference, $converted) || preg_match($pdfRule, $converted)) $fail('Full-canvas clip still referenced: '.$converted);
if (!str_contains($converted, 'd="M10 5h50v20H10Z"') || !str_contains($converted, 'fill="#264963"') || str_contains($converted, 'clipPath')) $fail('Full-canvas clip conversion lost content: '.$converted);
if (SvgSelfContained::convert(SvgSanitizer::sanitize($converted)) !== $converted) $fail('Conversion is not idempotent');
if (SvgSanitizer::sanitize($converted) !== $converted) $fail('Converted SVG is not stable under the sanitizer');

// <use> wird ausgeschrieben, inklusive Versatz und Symbol ohne viewBox.
$use = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 50"><defs><path id="bar" d="M0 0h10v5H0Z"/><symbol id="sym"><circle cx="5" cy="5" r="4" fill="#d00"/></symbol></defs><use xlink:href="#bar" x="20" y="10" fill="#123456"/><use href="#sym" transform="scale(2)"/><use href="#bar"/></svg>';
$converted = SvgSelfContained::fromUpload($use);
if (preg_match($noReference, $converted)) $fail('<use> still referenced: '.$converted);
if (substr_count($converted, 'd="M0 0h10v5H0Z"') !== 2 || !str_contains($converted, 'translate(20 10)') || !str_contains($converted, '<circle') || !str_contains($converted, 'fill="#123456"')) $fail('<use> not inlined correctly: '.$converted);

// Verschachteltes <use>.
$nested = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><rect id="r" width="1" height="1"/><g id="g"><use href="#r"/></g></defs><use href="#g"/></svg>';
$converted = SvgSelfContained::fromUpload($nested);
if (preg_match($noReference, $converted) || !str_contains($converted, '<rect')) $fail('Nested <use> not inlined: '.$converted);

// Link nach außen entfällt, Inhalt bleibt.
$link = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><a href="https://example.invalid/" target="_blank" fill="#00f"><rect width="5" height="5"/></a></svg>';
$converted = SvgSelfContained::fromUpload($link);
if (preg_match($noReference, $converted) || str_contains($converted, 'example.invalid') || !str_contains($converted, '<g fill="#00f"><rect')) $fail('<a> not unwrapped: '.$converted);

// Unbenutzte Definitionen mit Verweisen entfallen.
$unused = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"><defs><linearGradient id="a"><stop offset="0" stop-color="#000"/></linearGradient><linearGradient id="b" xlink:href="#a"/></defs><rect width="5" height="5" fill="#111"/></svg>';
$converted = SvgSelfContained::fromUpload($unused);
if (preg_match($noReference, $converted) || str_contains($converted, 'Gradient') || str_contains($converted, '<defs')) $fail('Unused definitions not removed: '.$converted);

// Nicht verlustfrei umrechenbar: abgelehnt.
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><linearGradient id="a"><stop offset="0" stop-color="#000"/></linearGradient></defs><rect width="5" height="5" fill="url(#a)"/></svg>', 'Used gradient');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><clipPath id="c"><rect width="50" height="50"/></clipPath></defs><g clip-path="url(#c)"><rect width="100" height="100"/></g></svg>', 'Partial clip');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><clipPath id="c"><rect width="100" height="100"/></clipPath></defs><g transform="scale(2)"><g clip-path="url(#c)"><rect width="100" height="100"/></g></g></svg>', 'Clip in transformed user space');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><image href="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=" width="10" height="10"/></svg>', 'Embedded raster image');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><image href="https://example.invalid/a.png" width="10" height="10"/></svg>', 'External image');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="5" height="5" fill="url(https://example.invalid/p.svg#a)"/></svg>', 'External paint');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><use href="https://example.invalid/s.svg#a"/></svg>', 'External <use>');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><use href="#missing"/></svg>', 'Missing <use> target');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><g id="loop"><use href="#loop"/></g></svg>', 'Circular <use>');
$rejects('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><symbol id="s" viewBox="0 0 1 1"><rect width="1" height="1"/></symbol></defs><use href="#s" width="10" height="10"/></svg>', 'Scaled symbol');

// Unveränderte, bereits verweisfreie SVGs bleiben inhaltlich gleich.
$plain = '<svg xmlns="http://www.w3.org/2000/svg" width="30" height="10"><path d="M1 1L20 8" stroke="#000000"/></svg>';
if (SvgSelfContained::fromUpload($plain) !== SvgSanitizer::sanitize($plain)) $fail('Plain SVG changed');

// Upload-Weg Kundenlogo/Kontaktbilder speichert die umgerechnete Fassung.
$root = sys_get_temp_dir().'/svg-self-contained-'.bin2hex(random_bytes(6));
mkdir($root, 0700, true);
$tmp = $root.'/upload.svg';
file_put_contents($tmp, $fullClip);
try {
    $service = new App\Services\CustomerContactImageService($root, static fn(string $path): bool => $path === $tmp);
    $relative = $service->store(['error'=>UPLOAD_ERR_OK, 'tmp_name'=>$tmp, 'name'=>'logo.svg'], 'customer-logo');
    $stored = (string)file_get_contents($root.'/'.$relative);
    if (preg_match($noReference, $stored) || !str_contains($stored, 'M10 5h50v20H10Z')) $fail('Stored customer logo not converted: '.$stored);
    file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><linearGradient id="a"/></defs><rect width="5" height="5" fill="url(#a)"/></svg>');
    try { $service->store(['error'=>UPLOAD_ERR_OK, 'tmp_name'=>$tmp, 'name'=>'logo.svg'], 'signature'); $fail('Gradient signature upload accepted'); } catch (RuntimeException) {}
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($root);
}

// Mandanten-Designlogo: Validierung des gespeicherten Werts bleibt stabil.
$logo = App\Tenancy\TenantDesignCatalog::logo($fullClip, 'image/svg+xml');
$decoded = base64_decode(substr($logo, strlen('data:image/svg+xml;base64,')), true);
if (!is_string($decoded) || preg_match($noReference, $decoded) || App\Tenancy\TenantDesignCatalog::logo($decoded, 'image/svg+xml') !== $logo) $fail('Tenant design logo not converted or not stable');

echo "PASS: SVG upload conversion (full-canvas clip, <use>, <a>, unused definitions), rejections, idempotence, customer image and tenant logo paths.\n";
