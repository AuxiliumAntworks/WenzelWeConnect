<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root.'/app/Views/offers/comments.php');
$css = file_get_contents($root.'/public/assets/design-system/wc-design-system.css');

if ($view === false || $css === false) {
    throw new RuntimeException('offer comment sources missing');
}

foreach ([
    'id="offerCommentText"',
    'wc-offer-comments__textarea',
    'data-editorjs="off"',
] as $needle) {
    if (!str_contains($view, $needle)) {
        throw new RuntimeException('offer comment textarea incomplete: '.$needle);
    }
}

foreach ([
    '.w-offer-comments-offcanvas .wc-offer-comments__textarea',
    'color: #111429 !important;',
    '-webkit-text-fill-color: #111429;',
    'caret-color: #111429;',
    '.wc-offer-comments__textarea::placeholder',
    '-webkit-text-fill-color: #667085;',
] as $needle) {
    if (!str_contains($css, $needle)) {
        throw new RuntimeException('offer comment textarea contrast rule missing: '.$needle);
    }
}

echo "offer comment textarea contrast test passed\n";
