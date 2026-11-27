<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Tägliche Vorberechnung der Kennzeichen für den Kundenlistenfilter „Adressabgleich“ (Paket 4b, Entscheidung 16, Migration 535).
 *
 * - tl:   TL-Hauptadresse (je Mandant und TL-Nummer, wie CustomerSourceLinks::mainAddresses) weicht von der WeConnect-Hauptadresse ab
 *         → eine Zeile je Unternehmen und Mandant (Filter berücksichtigt die sichtbaren Mandanten).
 * - vies: letzte gültige VIES-Prüfung der eingetragenen UID weicht ab (wie CustomerViesAddressHint) → Mandant 0.
 * Gleiche Vergleichsregeln wie die Hinweiskarten; Stand des letzten Laufs. Läufe in customer_source_pool_runs (source „flags“).
 */
final class CustomerSourceFlags
{
    public const SOURCE = 'flags';
    private const LOCK = 'wc_customer_source_flags';
    private const TZ = 'Europe/Vienna';
    private const START = '00:45';
    private const CHUNK = 500;

    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'customer_source_flags') && DatabaseSchema::tableExists($this->pdo, 'customer_source_pool_runs');
    }

    /** Täglich ab 0:45 (nach dem TL-Pool-Lauf ab 0:30) einmal; der erste Lauf sofort. */
    public function refreshIfDue(?DateTimeImmutable $now = null): array
    {
        if (!$this->ready()) return ['status' => 'idle', 'reason' => 'not_ready'];
        $now ??= new DateTimeImmutable('now', new DateTimeZone(self::TZ));
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) return ['status' => 'busy'];
        try {
            $s = $this->pdo->prepare("SELECT MAX(started_at) FROM customer_source_pool_runs WHERE source = ? AND status = 'done'");
            $s->execute([self::SOURCE]);
            $last = $s->fetchColumn();
            if ($last) {
                $lastAt = new DateTimeImmutable((string)$last, new DateTimeZone(self::TZ));
                $start = new DateTimeImmutable($now->format('Y-m-d').' '.self::START, new DateTimeZone(self::TZ));
                if ($now < $start || $lastAt >= $start) return ['status' => 'idle'];
            }
            return $this->refresh($now);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    public function refresh(DateTimeImmutable $now): array
    {
        $at = $now->format('Y-m-d H:i:s');
        $this->pdo->prepare("INSERT INTO customer_source_pool_runs (source, status, started_at) VALUES (?, 'running', ?)")->execute([self::SOURCE, $at]);
        $runId = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('customer_source_pool_runs') : $this->pdo->lastInsertId());
        try {
            $flags = array_merge($this->tlFlags(), $this->viesFlags());
            $this->withoutAudit(function () use ($flags, $at): void {
                $this->pdo->beginTransaction();
                try {
                    $this->pdo->exec('DELETE FROM customer_source_flags');
                    foreach (array_chunk($flags, self::CHUNK) as $chunk) {
                        $params = [];
                        foreach ($chunk as [$customer, $kind, $tenant]) array_push($params, $customer, $kind, $tenant, $at);
                        $this->pdo->prepare('INSERT IGNORE INTO customer_source_flags (customer_id, kind, tenant_id, computed_at) VALUES '.implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?)')))->execute($params);
                    }
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    throw $e;
                }
            });
            $counts = ['tl' => count(array_filter($flags, static fn(array $f): bool => $f[1] === 'tl')), 'vies' => count(array_filter($flags, static fn(array $f): bool => $f[1] === 'vies'))];
            $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'done', finished_at = ?, counts_json = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), json_encode($counts), $runId]);
            return ['status' => 'done', 'run' => $runId] + $counts;
        } catch (Throwable $e) {
            $this->pdo->prepare("UPDATE customer_source_pool_runs SET status = 'failed', finished_at = ?, error_message = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), mb_substr($e->getMessage(), 0, 500), $runId]);
            return ['status' => 'failed', 'run' => $runId, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    /** @return list<array{0:int,1:string,2:int}> */
    private function tlFlags(): array
    {
        $rows = $this->pdo->query("SELECT id, source, customer_id, tenant_id, source_customer_number, is_fibu_address, invoice_count, street, zip, city, country_code
            FROM customer_source_addresses WHERE source = 'translogica' AND customer_id IS NOT NULL AND missing_since IS NULL")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) return [];
        $main = CustomerSourceLinks::mainAddresses($rows);
        $mainRows = array_values(array_filter($rows, static fn(array $r): bool => isset($main[(int)$r['id']])));
        $customers = $this->customers(array_values(array_unique(array_map(static fn(array $r): int => (int)$r['customer_id'], $mainRows))));
        $flags = [];
        foreach ($mainRows as $row) {
            $customer = $customers[(int)$row['customer_id']] ?? null;
            if ($customer !== null && !CustomerSourceLinks::sameAddress($row, $customer)) $flags[] = [(int)$row['customer_id'], 'tl', (int)$row['tenant_id']];
        }
        return $flags;
    }

    /** @return list<array{0:int,1:string,2:int}> */
    private function viesFlags(): array
    {
        if (!DatabaseSchema::tableExists($this->pdo, 'customer_vat_checks')) return [];
        $customers = $this->pdo->query("SELECT id, uid_number, street, zip, city, country_code FROM customers WHERE uid_number IS NOT NULL AND uid_number <> ''")->fetchAll(PDO::FETCH_ASSOC);
        $byUid = [];
        foreach ($customers as $customer) {
            $uid = TranslogicaSyncComparison::uid((string)$customer['uid_number']);
            if ($uid !== '' && TranslogicaViesMatch::addressExpected($uid)) $byUid[$uid][] = $customer;
        }
        $flags = [];
        foreach (array_chunk(array_keys($byUid), self::CHUNK) as $chunk) {
            $s = $this->pdo->prepare('SELECT v.id, v.uid_checked, v.is_valid, v.vies_address, v.checked_at FROM customer_vat_checks v
                JOIN (SELECT uid_checked, MAX(id) AS id FROM customer_vat_checks WHERE check_ok = 1 AND uid_checked IN ('.implode(',', array_fill(0, count($chunk), '?')).') GROUP BY uid_checked) m ON m.id = v.id');
            $s->execute(array_map('strval', $chunk));
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $check) {
                foreach ($byUid[TranslogicaSyncComparison::uid((string)$check['uid_checked'])] ?? [] as $customer) {
                    if (CustomerViesAddressHint::compare($customer, $check) !== null) $flags[] = [(int)$customer['id'], 'vies', 0];
                }
            }
        }
        return $flags;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    private function customers(array $ids): array
    {
        $result = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $s = $this->pdo->prepare('SELECT id, street, zip, city, country_code FROM customers WHERE id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $result[(int)$row['id']] = $row;
        }
        return $result;
    }

    private function withoutAudit(callable $callback): mixed
    {
        return method_exists($this->pdo, 'withoutAudit') ? $this->pdo->withoutAudit(static fn() => $callback()) : $callback();
    }
}
