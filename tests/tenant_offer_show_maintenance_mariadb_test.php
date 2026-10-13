<?php
declare(strict_types=1);
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO {
            if(!empty($GLOBALS['maintenance_forbid_global_pdo']))throw new \LogicException('Unexpected global database');
            return $GLOBALS['pdo'];
        }
    }
}
namespace {
    final class ShowMaintenanceTestPdo extends PDO {
        public static ?Closure $afterCommit=null;
        public function commit():bool {
            $result=parent::commit();
            if(self::$afterCommit){$callback=self::$afterCommit;$callback();}
            return $result;
        }
    }
    define('TENANT_OFFER_SHOW_MAINTENANCE_TEST',true);
    define('TENANT_OFFER_AUTOMATIC_INTRO_TEST',true);
    define('TENANT_OFFER_AUTOMATIC_STRUCTURE_TEST',true);
    require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
}
