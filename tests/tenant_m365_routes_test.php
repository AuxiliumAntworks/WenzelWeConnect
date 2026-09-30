<?php
declare(strict_types=1);
$root=dirname(__DIR__);$routes=(string)file_get_contents($root.'/app/Http/routes.php');$controller=(string)file_get_contents($root.'/app/Http/Controller/TenantM365ConnectionController.php');$view=(string)file_get_contents($root.'/app/Views/tenancy/operations.php');
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
foreach([
    "->get('/system/settings/tenant-operations/oauth/start', [\\App\\Http\\Controller\\TenantM365ConnectionController::class, 'start'], Router::LOGIN)",
    "->get('/system/settings/tenant-operations/oauth/callback', [\\App\\Http\\Controller\\TenantM365ConnectionController::class, 'callback'], Router::LOGIN)",
    "->post('/system/settings/tenant-operations/oauth/disconnect', [\\App\\Http\\Controller\\TenantM365ConnectionController::class, 'disconnect'], Router::LOGIN)",
] as $route)$assert(str_contains($routes,$route),'Missing declarative route: '.$route);
$assert(!str_contains($controller,'M365SystemConnectionService'),'Tenant OAuth controller references global Microsoft connection');
$assert(str_contains($controller,"unset(\$_SESSION['tenant_m365_oauth'][\$state])"),'OAuth state is not consumed before exchange');
$assert(str_contains($controller,'PermissionFormContext::verify')&&str_contains($controller,'csrf_check'),'Disconnect is not bound to signed CSRF context');
$assert(str_contains($view,'tenant-operations/oauth/start?tenant=')&&str_contains($view,'tenant-operations/oauth/disconnect'),'Tenant connection controls missing');
echo "Tenant Microsoft 365 routes and administration boundary passed.\n";
