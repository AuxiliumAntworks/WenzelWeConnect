<?php
declare(strict_types=1);

namespace App\Admin;

final class SettingsNavigation
{
    public static function backButton(string $uri): string
    {
        $path = rtrim((string)(parse_url($uri, PHP_URL_PATH) ?? ''), '/');
        $isSettingsDetail = preg_match('~^/(system|admin)/settings/[^/]+~', $path) === 1
            || $path === '/system/system/offer-freight-snapshot-check';
        if (!$isSettingsDetail
            || in_array($path, ['/system/settings/offers', '/admin/settings/offers',
                '/system/settings/pdf-templates', '/admin/settings/pdf-templates',
                '/system/settings/mail-senders', '/admin/settings/mail-senders',
                '/system/settings/mail-log', '/admin/settings/mail-log',
                '/system/settings/service-parameters', '/admin/settings/service-parameters',
                '/system/settings/bulkiness-units', '/admin/settings/bulkiness-units',
                '/system/settings/freight-price-units', '/admin/settings/freight-price-units',
                '/system/settings/toll', '/admin/settings/toll',
                '/system/settings/mail-log/show', '/admin/settings/mail-log/show'], true)) {
            return '';
        }
        return '<a class="wc-button wc-button--secondary wc-page-header__back" data-settings-back href="/system/settings/offers"><span uk-icon="arrow-left" aria-hidden="true"></span> Zurück zu den Einstellungen</a>';
    }
}
