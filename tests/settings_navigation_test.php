<?php
declare(strict_types=1);
require __DIR__.'/../app/Admin/SettingsNavigation.php';
use App\Admin\SettingsNavigation;
foreach (['/system/settings/design-patterns', '/system/settings/mail?tab=delivery', '/admin/settings/design/', '/system/settings/contacts/edit?id=2', '/system/system/offer-freight-snapshot-check?run=1'] as $uri) {
    $button = SettingsNavigation::backButton($uri);
    if (!str_contains($button, 'Zurück zu den Einstellungen') || !str_contains($button, 'href="/system/settings/offers"')) {
        throw new RuntimeException('Missing settings navigation: '.$uri);
    }
}
foreach (['/system/settings', '/system/settings/offers?ok=1', '/admin/settings/offers/', '/system/offers/show?id=1', '/system/settings-other/test', '/system/settings/mail-senders?tenant=1', '/admin/settings/mail-senders', '/system/settings/pdf-templates', '/admin/settings/pdf-templates', '/system/settings/toll?tenant=1', '/admin/settings/toll'] as $uri) {
    if (SettingsNavigation::backButton($uri) !== '') throw new RuntimeException('Unexpected settings navigation: '.$uri);
}
echo "Settings header navigation passed.\n";
