<?php
declare(strict_types=1);

$pdo->exec('CREATE TABLE tenant_contact_rollout(id INT PRIMARY KEY,enabled TINYINT NOT NULL) ENGINE=InnoDB');
$pdo->exec('INSERT INTO tenant_contact_rollout VALUES(1,1)');
$pdo->exec('CREATE TABLE tenant_contact_settings(contact_id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
$pdo->prepare('INSERT INTO tenant_contact_settings VALUES(11,?),(12,?)')->execute([$w,$g]);
try {
    repairAssert(App\Tenancy\TenantContactScope::enabled($pdo),'Active contact ownership unavailable');
    App\Tenancy\TenantContactScope::requireAsset($pdo,2,11);
    $reject=static function(callable $call):void {try{$call();}catch(DomainException){return;}throw new RuntimeException('Expected contact asset rejection');};
    $reject(fn()=>App\Tenancy\TenantContactScope::requireAsset($pdo,2,12));
    $reject(fn()=>App\Tenancy\TenantContactScope::requireAsset($pdo,2,999));
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w");
    $reject(fn()=>App\Tenancy\TenantContactScope::requireAsset($pdo,2,11));
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");$reject(fn()=>App\Tenancy\TenantContactScope::requireAsset($pdo,2,11));$pdo->exec("UPDATE users SET status='active' WHERE id=2");
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    App\Tenancy\TenantContactScope::requireAsset($pdo,3,12);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>App\Tenancy\TenantContactScope::requireAsset($pdo,3,12));$pdo->exec('DELETE FROM roles WHERE id=90');
    echo "Offer contact asset: contact-owner membership, account status and live Sysadmin role passed.\n";
} finally {
    $pdo->exec('DROP TABLE tenant_contact_settings');$pdo->exec('DROP TABLE tenant_contact_rollout');
}
