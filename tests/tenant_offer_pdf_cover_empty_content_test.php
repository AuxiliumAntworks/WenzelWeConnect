<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Tenancy\TenantOfferPdfDocument as Document;

// Regression 09.11.2026 (WeCombi-Angebot 917): the cover block stores an empty editor
// document by default. Only real content keeps aborting the tenant PDF.
$check = static function (bool $expected, string $content, string $message): void {
    if (Document::coverContentIsEmpty($content) !== $expected) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
};
$check(true, '', 'Empty string is no content.');
$check(true, "  \n ", 'Whitespace is no content.');
$check(true, '{"time":1779774900005,"blocks":[],"version":"2.31.6"}', 'Saved empty editor document (production default) aborted.');
$check(true, ' {"blocks":[]} ', 'Minimal empty editor document aborted.');
$check(false, '{"time":1,"blocks":[{"type":"paragraph","data":{"text":"Hallo"}}],"version":"2.31.6"}', 'Real editor content was ignored.');
$check(false, '{"time":1,"blocks":[{"type":"paragraph","data":{"text":""}}]}', 'Editor document with blocks treated as empty.');
$check(false, 'Freitext auf dem Deckblatt', 'Plain text was ignored.');
$check(false, '{"blocks":[]', 'Broken JSON treated as empty.');
$check(false, '{"time":1}', 'Document without blocks treated as empty.');
$check(true, '{"blocks":{}}', 'Empty blocks object aborted.');
$check(false, '[]', 'JSON list treated as empty.');
echo "tenant offer pdf cover empty content test passed\n";
