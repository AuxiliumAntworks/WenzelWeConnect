<?php

namespace App\Services;

use RuntimeException;

/**
 * Executes the route-specific service handlers extracted from the former front
 * controller. The explicit allowlist keeps handler selection non-user-driven.
 */
final class RouteHandlerService
{
    private const HANDLERS = [
        'improvement-suggestion-create', 'improvement-suggestion-screenshot',
        'public-request-uid-check', 'public-request',
        'microsoft-login-start', 'microsoft-login-callback', 'two-factor-redirect', 'logout',
        'debug-mode', 'build-check', 'impersonate', 'impersonate-stop',
        'monthly-vat-report', 'login-invite', 'device-pairing', 'profile-microsoft-photo', 'profile',
        'users-invite', 'users-reassign-records', 'users-edit', 'roles-edit',
        'help-context', 'help-asset', 'help-article', 'help',
        'address0-bmd-import-process', 'address0-import-test', 'customer-data-compare',
        'mssql-contacts-queue-worker',
    ];

    public function handle(string $name): void
    {
        if (!in_array($name, self::HANDLERS, true)) {
            throw new RuntimeException('Unbekannter Route-Handler: '.$name);
        }

        $handler = require __DIR__.'/RouteHandlers/'.$name.'.php';
        if (!is_callable($handler)) {
            throw new RuntimeException('Ungültiger Route-Handler: '.$name);
        }
        $handler();
    }
}
