<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$style=['colors'=>['accepted'=>'#82BC21','change_requested'=>'#ffdd00','rejected'=>'#aa0000'], 'logo_height'=>60];
foreach ([true, false] as $noindex) {
    ob_start();
    \App\Views\OfferPortalRenderer::head('Angebot Müller & Söhne', $style, $noindex);
    $html=(string)ob_get_clean();
    if (str_contains($html, 'noindex,nofollow') !== $noindex) { throw new RuntimeException('Portal robots flag was not passed to renderer'); }
    if (!str_contains($html, 'Müller &amp; Söhne')) { throw new RuntimeException('Portal title encoding changed'); }
}
echo "offer portal SEO scope test passed\n";
