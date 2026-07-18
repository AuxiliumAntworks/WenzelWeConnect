<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Helpers/helpers.php';

$renderParagraph = static function (string $inline): string {
    return editorjs_html((string)json_encode([
        'blocks' => [[
            'type' => 'paragraph',
            'data' => ['text' => $inline],
        ]],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};

$assertSame = static function (string $expected, string $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, $message."\nExpected: ".$expected."\nActual:   ".$actual."\n");
        exit(1);
    }
};
$assertNotContains = static function (string $needle, string $actual, string $message): void {
    if (stripos($actual, $needle) !== false) {
        fwrite(STDERR, $message."\nUnexpected fragment: ".$needle."\nActual: ".$actual."\n");
        exit(1);
    }
};

$eventPayload = $renderParagraph('<b onmouseover="fetch(\'https://evil.example/\')">hover</b>');
$assertSame('<p><b>hover</b></p>', $eventPayload, 'Event attributes must be removed from allowed tags.');
$assertNotContains('onmouseover', $eventPayload, 'No event handler may survive sanitization.');

$formatted = $renderParagraph('<strong class="x">Fett</strong> <i style="color:red">kursiv</i> <u data-x="1">unterstrichen</u><br onclick="x">Zeile 2');
$assertSame('<p><strong>Fett</strong> <i>kursiv</i> <u>unterstrichen</u><br>Zeile 2</p>', $formatted, 'Allowed formatting must remain without attributes.');

$encoded = $renderParagraph('&lt;b onmouseover=&quot;alert(1)&quot;&gt;Text&lt;/b&gt;');
$assertNotContains('<b onmouseover', $encoded, 'Entity-encoded markup must not become executable markup.');
$assertSame('<p>&lt;b onmouseover="alert(1)"&gt;Text&lt;/b&gt;</p>', $encoded, 'Entity-encoded markup must remain inert text.');

$unknownTags = $renderParagraph('<a href="javascript:alert(1)">Linktext</a><img src=x onerror=alert(1)>');
$assertSame('<p>Linktext</p>', $unknownTags, 'Unknown tags must be removed while readable text remains.');
$assertNotContains('javascript:', $unknownTags, 'Dangerous URLs must not survive sanitization.');
$assertNotContains('onerror', $unknownTags, 'Image event handlers must not survive sanitization.');

$lineBreak = $renderParagraph("Zeile 1\nZeile 2");
$assertSame("<p>Zeile 1<br>\nZeile 2</p>", $lineBreak, 'Real line breaks must remain visible.');

fwrite(STDOUT, "editorjs_html security tests passed\n");
