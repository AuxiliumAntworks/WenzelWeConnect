<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});

function tenderModeAssert(bool $condition,string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$_ENV['APP_ENV']='production';
$_ENV['TENANT_OFFER_READS']='0';
$_ENV['TENANT_TENDER_WORKFLOWS']='0';
$_ENV['TENANT_WORKSPACE_UI']='0';
tenderModeAssert(!App\Tenancy\TenantTenderMode::enabled(),'Tender mode enabled without flag');
tenderModeAssert(!App\Tenancy\TenantWorkspace::enabled(),'Workspace enabled without flag');
tenderModeAssert(!App\Tenancy\OfferReadMode::enabled(),'Offer pilot unexpectedly enabled');

$_ENV['TENANT_TENDER_WORKFLOWS']='1';
$_ENV['TENANT_WORKSPACE_UI']='1';
tenderModeAssert(App\Tenancy\TenantTenderMode::enabled(),'Production tender flag ignored');
tenderModeAssert(App\Tenancy\TenantWorkspace::enabled(),'Production workspace flag ignored');
tenderModeAssert(!App\Tenancy\OfferReadMode::enabled(),'Tender rollout enabled offer pilot');

$_ENV['TENANT_TENDER_WORKFLOWS']='0';
tenderModeAssert(!App\Tenancy\TenantTenderMode::enabled(),'Tender revocation ignored');
echo "Tenant tender mode: independent production rollout and revocation passed.\n";
