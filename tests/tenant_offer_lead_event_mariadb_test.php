<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferLeadReferenceHooks {
        public static array $calls=[];
        public static function ensure(\PDO $pdo):void {}
        public static function notify(...$args):void {self::$calls[]='activity';}
        public static function sync(...$args):bool {self::$calls[]='calendar';return true;}
    }
}
namespace {
    define('TENANT_OFFER_LEAD_EVENT_TEST',true);
    require __DIR__.'/tenant_offer_completion_mariadb_test.php';
}
