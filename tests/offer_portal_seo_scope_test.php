<?php

declare(strict_types=1);

$source = (string)file_get_contents(dirname(__DIR__).'/public/index.php');
$start = strpos($source, 'function wenzel_offer_portal_public_head');
$end = strpos($source, 'function wenzel_offer_portal_public_foot', $start === false ? 0 : $start);
if ($start === false || $end === false) {
    throw new RuntimeException('offer portal head function missing');
}
$function = substr($source, $start, $end - $start);

foreach ([
    "\$portalNoindexNofollow = (bool)(\$GLOBALS['seoNoindexNofollow'] ?? true)",
    '$portalNoindexNofollow ?',
] as $needle) {
    if (!str_contains($function, $needle)) {
        throw new RuntimeException('offer portal SEO scope fallback missing: '.$needle);
    }
}
if (preg_match('/(?<![A-Za-z])\\$seoNoindexNofollow\\s*\\?/', $function)) {
    throw new RuntimeException('offer portal head still reads the global SEO variable as an undefined local');
}

echo "offer portal SEO scope test passed\n";
