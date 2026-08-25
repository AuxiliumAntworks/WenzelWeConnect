<?php
declare(strict_types=1);

$frontController = (string)file_get_contents(dirname(__DIR__).'/public/index.php');

foreach ([
    'function wenzel_lead_content_sanitize_html',
    "if (\$value !== strip_tags(\$value))",
    'wenzel_lead_content_sanitize_html($value)',
    "['http', 'https', 'mailto', 'tel']",
    'noopener noreferrer',
    "<(script|style|iframe|object|embed|form)",
] as $needle) {
    if (!str_contains($frontController, $needle)) {
        fwrite(STDERR, "Missing safe lead HTML display invariant: {$needle}\n");
        exit(1);
    }
}

echo "lead_html_content_display_test: ok\n";
