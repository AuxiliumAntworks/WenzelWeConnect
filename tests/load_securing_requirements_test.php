<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Services/LoadSecuringService.php';

if (!function_exists('e')) {
    function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

use App\Services\LoadSecuringService;

$html = LoadSecuringService::snapshotHtml([
    'text' => "Nur mit Kantenschutz\nund Antirutschmatten",
    'images' => [
        ['id' => 17, 'name' => 'Beispiel.jpg'],
        ['id' => 18, 'name' => 'Zurrung.png'],
    ],
]);

if (!str_contains($html, 'Ladungssicherung')
    || !str_contains($html, 'Kantenschutz')
    || !str_contains($html, '/system/load-securing/image?id=17')
    || !str_contains($html, '2 Bilder')) {
    fwrite(STDERR, "Ladungssicherungs-Galerie wurde nicht vollständig gerendert.\n");
    exit(1);
}

$emailHtml = LoadSecuringService::snapshotHtml([
    'text' => '<keine losen Teile>',
    'images' => [['id' => 19, 'name' => 'x.jpg']],
], true);
if (str_contains($emailHtml, '<keine losen Teile>') || !str_contains($emailHtml, '&lt;keine losen Teile&gt;')) {
    fwrite(STDERR, "Ladungssicherungstext wird im E-Mail-Kontext nicht sicher escaped.\n");
    exit(1);
}
if (str_contains($emailHtml, '<img')) {
    fwrite(STDERR, "Authentifizierte Galeriebilder dürfen nicht direkt in E-Mails eingebettet werden.\n");
    exit(1);
}

if (LoadSecuringService::snapshotHtml(['text'=>'', 'images'=>[]]) !== '') {
    fwrite(STDERR, "Leere Ladungssicherungsdaten dürfen keinen Block erzeugen.\n");
    exit(1);
}

$offerControllerSource = (string)file_get_contents(__DIR__.'/../app/Http/Controller/OfferController.php');
$offerFormSource = (string)file_get_contents(__DIR__.'/../app/Views/offers/form.php');
if (!str_contains($offerControllerSource, "'has_load_securing'")
    || !str_contains($offerControllerSource, 'LoadSecuringService::customerProfile')
    || !str_contains($offerFormSource, 'offer-load-securing-preview')
    || !str_contains($offerFormSource, 'setLoadSecuringPreview(data.load_securing || null)')) {
    fwrite(STDERR, "Ladungssicherungsanforderungen werden nach der Kundenauswahl nicht dynamisch angezeigt.\n");
    exit(1);
}

echo "load_securing_requirements_test: OK\n";
