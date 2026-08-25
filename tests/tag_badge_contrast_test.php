<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Helpers/helpers.php';

$assertContains = static function (string $needle, string $haystack, string $message): void {
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException($message.' Erwartet: '.$needle.'; erhalten: '.$haystack);
    }
};

$lightStyle = wenzel_tag_badge_style('#FFFFFF');
$assertContains('background-color:#FFFFFF', $lightStyle, 'Weiße Tags behalten ihren Hintergrund.');
$assertContains('color:#111429', $lightStyle, 'Weiße Tags benötigen dunkle Schrift.');
$assertContains('border:1px solid', $lightStyle, 'Sehr helle Tags benötigen einen sichtbaren Rand.');

$darkStyle = wenzel_tag_badge_style('#111429');
$assertContains('background-color:#111429', $darkStyle, 'Dunkle Tags behalten ihren Hintergrund.');
$assertContains('color:#FFFFFF', $darkStyle, 'Dunkle Tags benötigen weiße Schrift.');

$shortStyle = wenzel_tag_badge_style('#fff');
$assertContains('background-color:#FFFFFF', $shortStyle, 'Dreistellige Hexfarben werden normalisiert.');
$assertContains('color:#111429', $shortStyle, 'Normalisierte helle Farben benötigen dunkle Schrift.');

$fallbackStyle = wenzel_tag_badge_style('transparent');
$assertContains('background-color:#667085', $fallbackStyle, 'Ungültige Tag-Farben benötigen einen sicheren Fallback.');
$assertContains('color:#FFFFFF', $fallbackStyle, 'Der neutrale Fallback benötigt weiße Schrift.');

foreach ([
    'app/Views/customers/index.php',
    'app/Views/settings/customer-tags.php',
    'app/Views/customer-reconciliation/map.php',
    'app/Views/customer-reconciliation/review.php',
] as $relativePath) {
    $source = (string)file_get_contents(dirname(__DIR__).'/'.$relativePath);
    $assertContains('wenzel_tag_badge_style(', $source, 'Die Ansicht '.$relativePath.' muss die globale Kontrastlogik verwenden.');
}

echo "tag badge contrast test passed\n";
