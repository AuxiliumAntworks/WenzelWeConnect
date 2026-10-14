<?php
declare(strict_types=1);
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO {
            if (!empty($GLOBALS['group_forbid_global_pdo'])) throw new \LogicException('Unexpected global PDO');
            return $GLOBALS['pdo'];
        }
        public static function optionalPdo(): ?\PDO {
            if (!empty($GLOBALS['group_forbid_global_pdo'])) throw new \LogicException('Unexpected optional global PDO');
            return null;
        }
    }
}
namespace {
    final class GroupMutationTestPdo extends PDO {
        public function lastInsertIdForTable(string $table):string|false{return parent::lastInsertId();}
        public static ?Closure $beforeEvent=null;
        public static bool $forbidDdl=false;
        public function exec(string $sql):int|false {
            if(self::$forbidDdl && preg_match('/^\s*(CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i',$sql))throw new LogicException('Unexpected schema maintenance');
            return parent::exec($sql);
        }
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            if(self::$beforeEvent && str_starts_with($sql,'INSERT INTO offer_service_group_events')) {
                $callback=self::$beforeEvent;self::$beforeEvent=null;$callback($this);
            }
            return parent::prepare($sql,$options);
        }
    }
    define('TENANT_OFFER_GROUP_MUTATION_TEST',true);
    define('TENANT_OFFER_CREATION_TEMPLATE_TEST',true);
    require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
}
