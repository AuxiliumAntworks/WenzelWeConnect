<?php
declare(strict_types=1);

namespace App\Admin {
    final class Ui
    {
        public static function __callStatic(string $name, array $arguments): string
        {
            return implode(' ', array_filter($arguments, 'is_string'));
        }
    }
}

namespace {
    require_once dirname(__DIR__).'/app/Tenancy/TenantTenderPermissionCatalog.php';
    function page_start(...$arguments): void {}
    function page_end(): void {}
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

    $contexts = [
        ['tenant_id'=>1,'name'=>'Wenzel','scope_code'=>'tenders.approval','is_enabled'=>0,'max_access_level'=>3],
        ['tenant_id'=>1,'name'=>'Wenzel','scope_code'=>'tenders.documents','is_enabled'=>1,'max_access_level'=>3],
    ];
    $panel = null;
    $actor = 1;
    $tenant = 0;
    $scope = '';
    $error = '';
    $form = static fn(): array => [];
    ob_start();
    require dirname(__DIR__).'/app/Views/tenancy/permissions.php';
    $html = (string)ob_get_clean();

    foreach (['Verwaltungsbereiche','Ausschreibungsfreigaben','Ausschreibungsdokumente','Vorbereitet, operativ gesperrt','Operativ freigegeben'] as $needle) {
        if (!str_contains($html, $needle)) {
            throw new RuntimeException('Permission catalogue view is missing: '.$needle);
        }
    }
    if (str_contains($html, 'Freigegebene Verwaltungsbereiche')) {
        throw new RuntimeException('Prepared scopes are still described as released.');
    }
    echo "Tenant tender permission catalogue view: labels and operative state passed.\n";
}
