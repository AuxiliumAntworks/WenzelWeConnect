<?php
declare(strict_types=1);
namespace App\Services {
    final class M365ConnectionTokenService {
        public static int $calls=0;
        public static mixed $during=null;
        public static function accessToken(\PDO $pdo,int $actor,int $connection):string {
            if($pdo->inTransaction())throw new \LogicException('OAuth inside write transaction');
            self::$calls++;
            if(self::$during)(self::$during)();
            return 'SYNTHETIC-'.$actor.'-'.$connection;
        }
    }
    require dirname(__DIR__).'/app/Services/MailTransport.php';
    // Intercept the actual transport selected by TenantOfferDelivery, not a constructor override.
    final class GraphMailTransport implements MailTransport {
        public static array $messages=[];
        public static bool $fail=false;
        public static mixed $during=null;
        public function __construct(private ?array $sender=null){}
        public function send(MailMessage $mail):bool {
            self::$messages[]=[$mail,$this->sender];
            if(self::$during)(self::$during)($mail);
            if(self::$fail)throw new \RuntimeException('Synthetic ambiguous Graph result');
            return true;
        }
    }
}
namespace {
    define('TENANT_OFFER_PERSONAL_SENDER_TEST',true);
    require __DIR__.'/tenant_offer_workflow_mariadb_test.php';
}
