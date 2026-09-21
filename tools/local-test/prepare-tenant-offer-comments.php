<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
$env=$runtime.'/site/.env';$contents=file_get_contents($env);
foreach(['TENANT_OFFER_READS','TENANT_WORKSPACE_UI'] as $flag)if(!preg_match('/^'.$flag.'=1$/m',$contents))throw new RuntimeException('Local offer reads and workspace must be enabled first.');
$contents=preg_replace('/^TENANT_OFFER_COMMENTS=.*\R?/m','',$contents);file_put_contents($env,rtrim($contents)."\nTENANT_OFFER_COMMENTS=1\n");chmod($env,0600);
echo "Local tenant comments ready; no leads or notifications created.\n";
