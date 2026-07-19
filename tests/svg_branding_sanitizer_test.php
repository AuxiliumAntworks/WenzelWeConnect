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
if (substr_count($sources, 'SvgSanitizer::sanitizeFile') < 2) {
    $fail('controller and legacy upload paths must use the central SVG sanitizer');
}

try {
    SvgSanitizer::sanitize('<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg>&xxe;</svg>');
    $fail('SVG with external entity was accepted');
} catch (RuntimeException) {
    // expected
}

fwrite(STDOUT, "SVG branding sanitizer tests passed\n");
