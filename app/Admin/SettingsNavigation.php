<?php
declare(strict_types=1);

namespace App\Admin;

final class SettingsNavigation
{
    public static function backButton(string $uri): string
    {
        $path = rtrim((string)(parse_url($uri, PHP_URL_PATH) ?? ''), '/');
        if (!preg_match('~^/(system|admin)/settings/[^/]+~', $path)
            || in_array($path, ['/system/settings/offers', '/admin/settings/offers'], true)) {
            return '';
        }
        return '<a class="wc-button wc-button--secondary wc-page-header__back" data-settings-back href="/system/settings/offers"><span uk-icon="arrow-left" aria-hidden="true"></span> Zurück zu den Einstellungen</a>';
    }
}
