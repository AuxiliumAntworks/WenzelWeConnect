<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/**
 * VIES-Warteschlange des Translogica-Abgleichs (Nutzerentscheidung 19.11.2026, Nr. 25/26).
 *
 * - Der Testlauf reiht UIDs ohne gespeicherte VIES-Prüfung ein.
 * - Der minütliche Translogica-Worker fragt höchstens MAX_CHECKS UIDs je Aufruf und höchstens TIME_BUDGET Sekunden ab.
 * - Ergebnisse werden in customer_vat_checks gespeichert (check_source 'translogica', ohne Kunden-ID).
 * - VIES nicht erreichbar oder Adresse nicht zerlegbar: erneuter Versuch mit wachsendem Abstand (höchstens 24 h).
 */
final class TranslogicaViesQueue
{
    private const LOCK = 'weconnect_translogica_vies_queue';
    public const MAX_CHECKS = 15;
    public const TIME_BUDGET = 40.0;
    public const CHECK_SOURCE = 'translogica';
    private const UNPARSED = 'VIES-Adresse nicht zerlegbar.';

    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'translogica_vies_queue');
    }

    /**
     * Reiht UIDs ein. Bereits wartende bleiben unverändert; erledigte ohne verwertbares Ergebnis werden erneut fällig.
     *
     * @param list<string> $uids
     */
    public function enqueue(array $uids): int
    {
        if (!$this->available()) {
            return 0;
        }
        $uids = array_values(array_unique(array_filter(array_map([TranslogicaSyncComparison::class, 'uid'], $uids), static fn(string $u): bool => $u !== '' && strlen($u) <= 20)));
        $added = 0;
        foreach (array_chunk($uids, 300) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), "(?, 'pending', 0, NOW(), NOW(), NOW())"));
            $stmt = $this->pdo->prepare('INSERT INTO translogica_vies_queue (uid, status, attempts, next_attempt_at, created_at, updated_at) VALUES '.$placeholders
                ." ON DUPLICATE KEY UPDATE next_attempt_at = IF(status = 'done', NOW(), next_attempt_at), updated_at = IF(status = 'done', NOW(), updated_at), status = 'pending'");
            $stmt->execute($chunk);
            $added += count($chunk);
        }
        return $added;
    }

    /** Anzahl offener UIDs (für die Anzeige im Testlauf). */
    public function openCount(): ?int
    {
        if (!$this->available()) {
            return null;
        }
        return (int)$this->pdo->query("SELECT COUNT(*) FROM translogica_vies_queue WHERE status = 'pending'")->fetchColumn();
    }

    /**
     * Live-Status für die Einstellungsseite (Nutzerauftrag 19.11.2026): offene UIDs und VIES-Zustand aus dem letzten
     * Worker-Versuch. Keine eigene VIES-Abfrage. Eine Abfrage; „nicht zerlegbar“ zählt als erreichbar.
     *
     * @return array{open:int,vies:string,last_attempt_at:?string,last_error:string}|null null ohne Migration 520
     */
    public function liveStatus(): ?array
    {
        if (!$this->available()) {
            return null;
        }
        $row = $this->pdo->query("SELECT (SELECT COUNT(*) FROM translogica_vies_queue WHERE status = 'pending') AS open_count, l.last_attempt_at, l.last_error"
            .' FROM (SELECT 1 AS one) d LEFT JOIN (SELECT last_attempt_at, last_error FROM translogica_vies_queue WHERE last_attempt_at IS NOT NULL'
            ." ORDER BY last_attempt_at DESC, (last_error IS NULL OR last_error = '".self::UNPARSED."') LIMIT 1) l ON 1 = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $error = trim((string)($row['last_error'] ?? ''));
        $last = ($row['last_attempt_at'] ?? null) !== null ? (string)$row['last_attempt_at'] : null;
        return [
            'open' => (int)($row['open_count'] ?? 0),
            'vies' => $last === null ? 'unknown' : (($error === '' || $error === self::UNPARSED) ? 'ok' : 'error'),
            'last_attempt_at' => $last,
            'last_error' => $error === self::UNPARSED ? '' : $error,
        ];
    }

    /** @return array<string,true> UIDs, die noch auf VIES warten */
    public function pendingUids(): array
    {
        if (!$this->available()) {
            return [];
        }
        $uids = [];
        foreach ($this->pdo->query("SELECT uid FROM translogica_vies_queue WHERE status = 'pending'")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $uids[(string)$uid] = true;
        }
        return $uids;
    }

    /**
     * Arbeitet fällige UIDs ab. Läuft nur einmal gleichzeitig.
     *
     * @param callable(string):array $check ViesVatService::check-kompatibel
     * @return array{status:string,checked:int,done:int,retry:int,open:int}
     */
    public function processBatch(callable $check, int $maxChecks = self::MAX_CHECKS, float $timeBudget = self::TIME_BUDGET): array
    {
        $result = ['status' => 'idle', 'checked' => 0, 'done' => 0, 'retry' => 0, 'open' => 0];
        if (!$this->available()) {
            return ['status' => 'migration_required'] + $result;
        }
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) {
            return ['status' => 'busy'] + $result;
        }
        try {
            $started = microtime(true);
            $stmt = $this->pdo->prepare("SELECT uid, attempts FROM translogica_vies_queue WHERE status = 'pending' AND next_attempt_at <= NOW() ORDER BY next_attempt_at, uid LIMIT ".max(1, $maxChecks));
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($result['checked'] > 0 && (microtime(true) - $started) >= $timeBudget) {
                    break;
                }
                $uid = (string)$row['uid'];
                $attempts = (int)$row['attempts'] + 1;
                $result['checked']++;
                try {
                    $vies = $check($uid);
                } catch (Throwable $e) {
                    $vies = ['ok' => false, 'valid' => false, 'message' => 'VIES-Abfrage fehlgeschlagen: '.$e->getMessage()];
                }
                $error = '';
                if (empty($vies['ok'])) {
                    $error = (string)($vies['message'] ?? 'VIES nicht erreichbar.');
                } else {
                    VatCheckStore::store(null, $this->pdo, 0, $uid, $vies, [], self::CHECK_SOURCE, null, 0);
                    $address = trim((string)($vies['address'] ?? ''));
                    if (!empty($vies['valid']) && $address !== '' && !TranslogicaViesMatch::parse($address, $uid)['ok']) {
                        $error = self::UNPARSED;
                    }
                }
                if ($error === '') {
                    $this->pdo->prepare("UPDATE translogica_vies_queue SET status = 'done', attempts = ?, last_attempt_at = NOW(), last_error = NULL, updated_at = NOW() WHERE uid = ?")->execute([$attempts, $uid]);
                    $result['done']++;
                } else {
                    $delay = min(1440, 15 * (2 ** min(7, $attempts - 1)));
                    $this->pdo->prepare('UPDATE translogica_vies_queue SET attempts = ?, last_attempt_at = NOW(), last_error = ?, next_attempt_at = NOW() + INTERVAL '.(int)$delay.' MINUTE, updated_at = NOW() WHERE uid = ?')
                        ->execute([$attempts, mb_substr($error, 0, 500), $uid]);
                    $result['retry']++;
                }
            }
            $result['status'] = $result['checked'] > 0 ? 'processed' : 'idle';
            $result['open'] = (int)$this->openCount();
            return $result;
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /**
     * Letzte erfolgreich durchgeführte VIES-Prüfung je UID (gültig oder ungültig), gebündelt gelesen.
     *
     * @return array<string,array{valid:bool,address:string,checked_at:string}>
     */
    public static function latestResults(PDO $pdo): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'customer_vat_checks')) {
            return [];
        }
        $results = [];
        // vies_name für die VIES-Spalte der Detailzeile (Nutzerauftrag 19.11.2026).
        $sql = 'SELECT v.uid_checked, v.is_valid, v.vies_name, v.vies_address, v.checked_at FROM customer_vat_checks v'
            .' JOIN (SELECT uid_checked, MAX(id) AS id FROM customer_vat_checks WHERE check_ok = 1 AND uid_checked IS NOT NULL GROUP BY uid_checked) m ON m.id = v.id';
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = TranslogicaSyncComparison::uid((string)$row['uid_checked']);
            if ($uid === '' || (isset($results[$uid]) && $results[$uid]['checked_at'] > (string)$row['checked_at'])) continue;
            $results[$uid] = [
                'valid' => (int)$row['is_valid'] === 1,
                'name' => trim((string)($row['vies_name'] ?? '')),
                'address' => trim((string)($row['vies_address'] ?? '')),
                'checked_at' => (string)$row['checked_at'],
            ];
        }
        return $results;
    }
}
