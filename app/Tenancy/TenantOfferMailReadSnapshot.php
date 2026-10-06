<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Owned, fresh read snapshot; internal readers cannot accept an arbitrary caller transaction. */
final class TenantOfferMailReadSnapshot
{
    private static ?\WeakMap $contexts = null;

    public static function run(PDO $pdo, int $actor, int $tenant, int $offer, string $action, callable $read): mixed
    {
        if (!OfferReadMode::enabled() || min($actor,$tenant,$offer)<=0
            || !in_array($action,['pdf.send','link.send','internal.send'],true)) {
            throw new \DomainException('Ungültiger Kontext für die Angebots-Mailvorbereitung.');
        }
        if ($pdo->inTransaction()) { throw new \LogicException('Mail preparation requires a fresh read snapshot.'); }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        self::$contexts ??= new \WeakMap();
        self::$contexts[$pdo]=[$actor,$tenant,$offer,$action];
        try {
            $result=$read();
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        } finally { unset(self::$contexts[$pdo]); }
    }

    public static function assertCurrent(PDO $pdo, int $actor, int $tenant, int $offer, string $action): void
    {
        if (!$pdo->inTransaction() || !OfferReadMode::enabled()
            || (self::$contexts[$pdo]??null)!==[$actor,$tenant,$offer,$action]) {
            throw new \LogicException('Mail reader requires the matching owned read snapshot.');
        }
    }
}
