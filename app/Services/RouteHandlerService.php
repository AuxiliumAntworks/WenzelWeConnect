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

        'debug-mode', 'build-check',

        'help-context', 'help-asset', 'help-article', 'help',
        'address0-bmd-import-process', 'customer-data-compare',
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
