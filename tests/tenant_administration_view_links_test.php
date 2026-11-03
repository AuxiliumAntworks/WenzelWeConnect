<?php
declare(strict_types=1);
namespace App\Admin {
    final class Ui {
        public static function __callStatic(string $name,array $args): string { return implode(' ',array_filter($args,'is_string')); }
    }
}
namespace {
    require __DIR__.'/../app/Core/Env.php';
    require __DIR__.'/../app/Tenancy/TenantRequestContext.php';
    require __DIR__.'/../app/Tenancy/OfferReadMode.php';
    function page_start(...$args): void {}
    function page_end(): void {}
    function e($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
    foreach (['production','local'] as $env) foreach (['0','1'] as $flag) foreach (['role-actions','offer-scope-settings'] as $view) {
        $_ENV['APP_ENV']=$env; $_ENV['TENANT_OFFER_READS']=$flag;
        $tenant=1; $contexts=[]; $error='';
        $panel=$view==='role-actions'?null:['context'=>['name'=>'Test'],'role'=>['own_role'=>true]];
        ob_start();require __DIR__.'/../app/Views/tenancy/'.$view.'.php';$html=ob_get_clean();
        if (str_contains($html,'Angebote prüfen')!==($env==='local'&&$flag==='1')) throw new RuntimeException('Unavailable offer pilot linked');
        if (str_contains($html,'/system/tenant-offers')) throw new RuntimeException('Dead fallback link');
    }
    echo "Administration views link only to enabled offer reads.\n";
}
