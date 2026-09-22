<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Admin/Layout.php';
require_once __DIR__ . '/../app/Admin/PageHeaderContext.php';

$method = new ReflectionMethod(\App\Admin\Layout::class, 'pageStart');
$kicker = $method->getParameters()[3];
if ($kicker->getDefaultValue() !== null) {
    throw new RuntimeException('Der gemeinsame Seitenkopf benötigt die automatische Bereichszuordnung.');
}

// Fachliche Dachzeilen müssen weiterhin über den vorhandenen Parameter ausgebbar sein.
$source = file(__DIR__ . '/../app/Admin/Layout.php');
$body = implode('', array_slice($source, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
if (!str_contains($body, 'e($kicker)')) {
    throw new RuntimeException('Individuelle Dachzeilen müssen weiterhin escaped ausgegeben werden.');
}

$catalog = file_get_contents(__DIR__ . '/../app/Views/settings/design-system.php');
if (!str_contains($catalog, 'wc-page-header__kicker">Kunden</div>')) {
    throw new RuntimeException('Der Designkatalog muss die Standard-Dachzeile zeigen.');
}

foreach ([
    ['/system/leads?scope=mine', null, 'Leads'],
    ['/system/leads/edit?id=42', null, 'Leads'],
    ['/system/leads/show?id=618', 'Muster & Partner GmbH', 'Muster & Partner GmbH'],
    ['/admin/leads', null, 'Leads'],
    ['/system/tenant-leads', null, 'Leads'],
    ['/system/customers', null, 'Kunden'],
    ['/system/offers', null, 'Angebote'],
    ['/system/settings/mail', null, 'Einstellungen'],
    ['/system/offers', 'Muster & Partner', 'Muster & Partner'],
    ['/system/leads', '', ''],
    ['/system/leads-other', null, 'WeConnect'],
    ['/unknown?next=/system/leads', null, 'WeConnect'],
] as [$uri, $explicit, $expected]) {
    if (\App\Admin\PageHeaderContext::kicker($uri, $explicit) !== $expected) {
        throw new RuntimeException('Falsche Dachzeile für ' . $uri);
    }
}
if (!str_contains($body, 'PageHeaderContext::kicker(')) {
    throw new RuntimeException('Das Layout muss die zentrale Bereichszuordnung verwenden.');
}
echo "Page header kicker: OK\n";
