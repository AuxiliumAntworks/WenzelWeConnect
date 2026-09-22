<?php
declare(strict_types=1);

// Bootstrap ohne Composer-Pflicht. Wenn vendor/autoload.php vorhanden ist, wird Composer genutzt.
$vendorAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require $vendorAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require $file;
        }
    });
}

// Early host isolation also covers physical login and other direct PHP entry points.
\App\Tenancy\TenantDomain::enforceSetupLock($_SERVER);

// Canonical URL migration runs before sessions, CSRF and physical entry points.
if (PHP_SAPI !== 'cli') {
    \App\Http\SystemUrl::redirectLegacyRequest($_SERVER);
}

require_once __DIR__ . '/Helpers/helpers.php';

// The early monitor owns capture; register delivery only after the autoloader is ready.
if (class_exists(\App\Core\ServerErrorMonitor::class, false) && method_exists(\App\Core\ServerErrorMonitor::class, 'setNotifier')) {
    \App\Core\ServerErrorMonitor::setNotifier(static function(): void {
        \App\Services\SystemErrorNotificationService::process(\App\Core\Database::optionalPdo());
    });
}
