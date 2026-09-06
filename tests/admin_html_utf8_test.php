<?php
declare(strict_types=1);

require __DIR__.'/../app/Admin/Layout.php';

use App\Admin\Layout;

$formatter = new ReflectionMethod(Layout::class, 'formatHtmlSource');
$format = static fn(string $html): string => $formatter->invoke(null, $html);
$check = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

// Several UTF-8 sequences contain 0x85, which byte-oriented \R treats as a newline.
$names = ['Dąbek', 'Åström', 'ÄÖÜ äöü ß', 'Елена', '先', '👅'];
foreach ($names as $name) {
    $escaped = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $link = '<a href="/contact" title="'.$escaped.'">'.$escaped.'</a>';
    $result = $format('<html><body><div>'.$link.'</div></body></html>');
    $check(preg_match('//u', $result) === 1, 'HTML formatting produced invalid UTF-8 for '.$name);
    $check(str_contains($result, $link), 'HTML formatting changed a name or attribute: '.$name);
}

// Actual line breaks still produce separate source lines with the usual indentation.
$expected = "<div>\n  <p>Grüße</p>\n  <p>Åland</p>\n</div>\n";
foreach (["\n", "\r\n", "\r", "\u{0085}", "\u{2028}", "\u{2029}"] as $newline) {
    $input = '<div>'.$newline.'<p>Grüße</p>'.$newline.'<p>Åland</p>'.$newline.'</div>';
    $check($format($input) === $expected, 'Actual source line breaks no longer format correctly.');
}

// Embedded editor values and code must remain byte-for-byte intact, including spacing.
foreach (['script', 'style', 'pre', 'textarea'] as $tag) {
    $block = '<'.$tag.'>' . "\n  Dąbek Åström\r\n    ÄÖÜ &amp; Grüße\n" . '</'.$tag.'>';
    $result = $format('<div>'.$block.'</div>');
    $check(str_contains($result, $block), 'Formatting changed a protected '.$tag.' block.');
}

echo "admin HTML UTF-8 test passed\n";
