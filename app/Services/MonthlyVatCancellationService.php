<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;

/** Cancellation is a durable state, observed between individual registry requests. */
final class MonthlyVatCancellationService
{
    public static function cancel(PDO $pdo, int $runId, ?int $userId): bool
    {
        if ($runId < 1) throw new RuntimeException('Prüflauf-ID fehlt.');
        $stmt = $pdo->prepare('SELECT status FROM monthly_vat_check_runs WHERE id=?');
        $stmt->execute([$runId]);
        if ($stmt->fetchColumn() === false) throw new RuntimeException('Prüflauf wurde nicht gefunden.');
        $stmt = $pdo->prepare(self::updateSql().' AND id=?');
        $stmt->execute([$runId]);
        $changed = $stmt->rowCount() > 0;
        if ($changed) Audit::log('monthly_vat_check.cancelled', $userId, 'monthly_vat_check_runs', (string)$runId);
        return $changed;
    }

    public static function cancelAll(PDO $pdo, ?int $userId): int
    {
        $count = (int)$pdo->exec(self::updateSql());
        Audit::log('monthly_vat_check.queue_cancelled', $userId, 'monthly_vat_check_runs', null, ['cancelled_runs'=>$count]);
        return $count;
    }

    public static function isCancelled(PDO $pdo, int $runId): bool
    {
        $stmt = $pdo->prepare('SELECT status FROM monthly_vat_check_runs WHERE id=?');
        $stmt->execute([$runId]);
        return $stmt->fetchColumn() === 'cancelled';
    }

    private static function updateSql(): string
    {
        return "UPDATE monthly_vat_check_runs SET status='cancelled',finished_at=NOW(),updated_at=NOW(),error_message='Vom Benutzer abgebrochen.',report_mail_status='cancelled' WHERE status='running'";
    }
}
