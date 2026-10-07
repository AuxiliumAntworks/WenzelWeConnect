<?php
declare(strict_types=1);
namespace App\Core {final class Database {public static function pdo():\PDO{return $GLOBALS['pdo'];}}}
namespace {define('TENANT_OFFER_AUTOMATIC_INTRO_TEST',true);define('TENANT_OFFER_AUTOMATIC_STRUCTURE_TEST',true);require __DIR__.'/tenant_offer_workflow_mariadb_test.php';}
