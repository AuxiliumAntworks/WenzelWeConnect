<?php
declare(strict_types=1);
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO {
            if (!empty($GLOBALS['validation_forbid_global_pdo'])) {
                $GLOBALS['validation_global_pdo_calls']++;
                throw new \LogicException('Unexpected global PDO');
            }
            return $GLOBALS['pdo'];
        }
        public static function optionalPdo(): ?\PDO {
            return !empty($GLOBALS['validation_snapshot_active']) ? self::pdo() : null;
        }
    }
}
namespace {
    final class OfferOverviewTestPdo extends PDO {
        public static ?Closure $beforeHeader=null;
        public static bool $forbidWrites=false;
        public static int $writeAttempts=0;
        private static function checkRead(string $query):void {
            if(self::$forbidWrites&&preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i',$query)){
                self::$writeAttempts++;
                throw new LogicException('Unexpected write in display reader');
            }
        }
        public function exec(string $statement):int|false {
            self::checkRead($statement);return parent::exec($statement);
        }
        public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
            self::checkRead($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
        }
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            self::checkRead($query);
            if(self::$beforeHeader&&str_starts_with($query,'SELECT o.*,oc.name')){
                $callback=self::$beforeHeader;self::$beforeHeader=null;$callback($this);
            }
            return parent::prepare($query,$options);
        }
    }
    define('TENANT_OFFER_SHOW_OVERVIEW_TEST',true);
    require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
}
