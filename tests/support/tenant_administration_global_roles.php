<?php
// Global roles exist in production; these delegated-admin fixtures grant none.
require_once dirname(__DIR__,2).'/app/Tenancy/TenantAdministrationAuthority.php';
require_once dirname(__DIR__,2).'/app/Auth/SysadminAccess.php';
$pdo->exec('CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100))');
$pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id))');
