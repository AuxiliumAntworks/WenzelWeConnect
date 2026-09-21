<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
$env=$runtime.'/site/.env';$contents=file_get_contents($env);
foreach(['TENANT_OFFER_READS','TENANT_WORKSPACE_UI'] as $flag)if(!preg_match('/^'.$flag.'=1$/m',$contents))throw new RuntimeException('Local offer reads and workspace must be enabled first.');
foreach(['hidden_at','hidden_by','hidden_reason','restored_at','restored_by','updated_at'] as $column){$s=$pdo->query('SHOW COLUMNS FROM offers LIKE '.$pdo->quote($column));if(!$s->fetch())throw new RuntimeException('Existing offer visibility schema must be installed first.');}
$contents=preg_replace('/^TENANT_OFFER_TRASH=.*\R?/m','',$contents);file_put_contents($env,rtrim($contents)."\nTENANT_OFFER_TRASH=1\n");chmod($env,0600);
echo "Local tenant offer trash ready; no offers changed.\n";
