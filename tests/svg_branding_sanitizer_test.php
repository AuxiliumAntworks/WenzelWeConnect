<?php

declare(strict_types=1);

require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\SvgSanitizer;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$payload = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 50" onload="alert(1)">
  <script>alert(2)</script>
  <foreignObject><iframe src="javascript:alert(3)"/></foreignObject>
  <a xlink:href="javascript:alert(4)"><rect width="20" height="20" onclick="alert(5)"/></a>
  <image href="data:text/html,&lt;script&gt;alert(6)&lt;/script&gt;"/>
  <circle cx="50" cy="25" r="20" fill="#82bc21" style="background:url(javascript:alert(7))"/>
  <path d="M0 0 L10 10" stroke="#111429"/>
</svg>
SVG;

$clean = SvgSanitizer::sanitize($payload);
foreach (['<script', 'foreignObject', '<iframe', 'onload=', 'onclick=', 'javascript:', 'data:text/html', 'url('] as $dangerous) {
    if (stripos($clean, $dangerous) !== false) { $fail('dangerous SVG content remains: '.$dangerous); }
}
foreach (['<svg', '<circle', '<path', 'viewBox="0 0 100 50"', 'fill="#82bc21"'] as $legitimate) {
    if (!str_contains($clean, $legitimate)) { $fail('legitimate SVG content was removed: '.$legitimate); }
}

$sources = (string)file_get_contents(dirname(__DIR__).'/public/index.php')
    .(string)file_get_contents(dirname(__DIR__).'/app/Http/Controller/DesignSettingsController.php');
foreach (['main_logo', 'site_favicon', 'login_background_image', 'pdf_destination_pickup_icon_file', 'pdf_destination_delivery_icon_file'] as $uploadKey) {
    if (!str_contains($sources, $uploadKey)) { $fail('branding upload is not covered: '.$uploadKey); }
}
// Nutzerentscheidung 09.11.2026: Branding-Uploads werden verweisfrei umgerechnet; der Umrechner bereinigt zuerst zentral.
if (substr_count($sources, 'SvgSelfContained::fromFile') < 1
    || !str_contains((string)file_get_contents(dirname(__DIR__).'/app/Services/SvgSelfContained.php'), 'SvgSanitizer::sanitizeFile($path)')) {
    $fail('design controller must use the central SVG sanitizer and self-contained conversion');
}

try {
    SvgSanitizer::sanitize('<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg>&xxe;</svg>');
    $fail('SVG with external entity was accepted');
} catch (RuntimeException) {
    // expected
}

$illustrator = '<?xml version="1.0" encoding="utf-8"?>'."\n"
    .'<!-- Generator: Adobe Illustrator 15.0.0, SVG Export Plug-In . SVG Version: 6.00 Build 0)  -->'."\n"
    .'<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'."\n"
    .'<svg version="1.1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 92.268 51.075"><rect fill="#2e5294" width="92.268" height="51.075"/></svg>';
$cleanIllustrator = SvgSanitizer::sanitize($illustrator);
if (stripos($cleanIllustrator, '<!DOCTYPE') !== false || !str_contains($cleanIllustrator, 'fill="#2e5294"')) {
    $fail('plain Illustrator DOCTYPE must be removed and the graphic kept');
}
foreach ([
    'internal subset' => '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "svg11.dtd" [<!ENTITY a "x">]><svg xmlns="http://www.w3.org/2000/svg">&a;</svg>',
    'second doctype' => '<!DOCTYPE svg><!DOCTYPE svg SYSTEM "file:///etc/passwd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'other root doctype' => '<!DOCTYPE html SYSTEM "x.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>',
    'entity only' => '<!ENTITY a "x"><svg xmlns="http://www.w3.org/2000/svg"/>',
] as $label => $unsafe) {
    try {
        SvgSanitizer::sanitize($unsafe);
        $fail('unsafe DOCTYPE accepted: '.$label);
    } catch (RuntimeException) {
        // expected
    }
}

fwrite(STDOUT, "SVG branding sanitizer tests passed\n");
