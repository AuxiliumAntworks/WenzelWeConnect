<?php
declare(strict_types=1);
namespace App\Services {
    final class M365ConnectionTokenService {
        public static int $calls=0;
        public static mixed $during=null;
        public static function accessToken(\PDO $pdo,int $actor,int $connection):string {
            if($pdo->inTransaction())throw new \LogicException('OAuth inside transaction');
            self::$calls++;if(self::$during)(self::$during)();return 'SYNTHETIC-LOCAL-TOKEN';
        }
    }
}
namespace {
    // Real MariaDB connection; inject committed concurrent changes after the durable attempt, not in production code.
    final class OfferDispatchTestPdo extends PDO {
        public ?Closure $afterCommit=null;
        public function commit():bool {
            $result=parent::commit();
            if($this->afterCommit&&($this->afterCommit)())$this->afterCommit=null;
            return $result;
        }
    }
    define('TENANT_OFFER_DISPATCH_TEST',true);
    require __DIR__.'/tenant_offer_mail_edited_mariadb_test.php';
}
