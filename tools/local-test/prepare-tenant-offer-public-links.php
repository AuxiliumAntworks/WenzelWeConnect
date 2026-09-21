<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
$env=$runtime.'/site/.env';$contents=file_get_contents($env);
foreach(['TENANT_OFFER_READS','TENANT_WORKSPACE_UI'] as $flag)if(!preg_match('/^'.$flag.'=1$/m',$contents))throw new RuntimeException('Local offer reads and workspace must be enabled first.');
// Explicit opt-in, disabled by default. Never silently migrate or reactivate bearer links.
$contents=preg_replace('/^TENANT_PUBLIC_OFFER_LINKS=.*\R?/m','',$contents);
file_put_contents($env,rtrim($contents)."\nTENANT_PUBLIC_OFFER_LINKS=1\n");chmod($env,0600);
echo "Local public offer read guard ready. No tokens created, bound or enabled.\n";
