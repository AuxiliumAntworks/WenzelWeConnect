<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root.'/app/Services/MailHeaderSanitizer.php';
$source = (string)file_get_contents($root.'/public/index.php');
$start = strpos($source, 'function wenzel_mail_extract_inline_data_images');
$end = strpos($source, 'function wenzel_send_mail_with_attachments', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Inline-Mailfunktionen konnten nicht aus dem Anwendungseinstieg geladen werden.');
}
eval(substr($source, $start, $end - $start));

$pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
if ($pixel === false) { throw new RuntimeException('Testbild ist ungültig.'); }
$dataUrl = 'data:image/png;base64,'.base64_encode($pixel);
$input = '<p>Bild:</p><img src="'.$dataUrl.'" alt="Test"><img src="'.$dataUrl.'" alt="Doppelt">';
[$html, $inline] = wenzel_mail_extract_inline_data_images($input);

if (str_contains($html, 'data:image/')) { throw new RuntimeException('Data-URL wurde nicht aus dem Mailinhalt entfernt.'); }
if (substr_count($html, 'cid:wemail-inline-') !== 2) { throw new RuntimeException('CID-Referenzen wurden nicht korrekt eingesetzt.'); }
if (count($inline) !== 1) { throw new RuntimeException('Identische Inline-Bilder müssen nur einmal angehängt werden.'); }
if (empty($inline[0]['inline']) || empty($inline[0]['content_id']) || ($inline[0]['mime'] ?? '') !== 'image/png' || ($inline[0]['content'] ?? '') !== $pixel) {
    throw new RuntimeException('Inline-Anhang wurde nicht korrekt aufgebaut.');
}

[, $mime] = wenzel_mail_build_multi_mime(
    'kunde@example.com',
    'Inline-Test',
    $html,
    'sender@example.com',
    'Sender',
    'reply@example.com',
    array_merge($inline, [['name'=>'Dokument.txt', 'mime'=>'text/plain', 'content'=>'Test']])
);
foreach (['Content-Type: multipart/related', 'Content-ID: <'.$inline[0]['content_id'].'>', 'Content-Disposition: inline', 'Content-Disposition: attachment'] as $needle) {
    if (!str_contains($mime, $needle)) { throw new RuntimeException('MIME-Invariante fehlt: '.$needle); }
}

echo "mail_inline_images_test: ok\n";
