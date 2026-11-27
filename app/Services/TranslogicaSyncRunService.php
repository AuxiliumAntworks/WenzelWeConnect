<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Testläufe des Translogica-Abgleichs: Warteschlange, Hintergrundverarbeitung und Ergebnisseiten.
 * Ein Testlauf schreibt ausschließlich in translogica_sync_runs/_run_rows, nie in Kundendaten.
 */
final class TranslogicaSyncRunService
{
    private const LOCK = 'weconnect_translogica_sync_worker';
    private const STALE_MINUTES = 30;
    private const KEEP_COMPLETED = 5;
    public const PER_PAGE = [25, 50, 100];

    public function __construct(private readonly PDO $pdo) {}

    /** Reiht einen Testlauf ein; läuft bereits einer oder wartet einer, wird dieser zurückgegeben. */
    public function enqueue(int $actorId): array
    {
        $open = $this->pdo->query("SELECT * FROM translogica_sync_runs WHERE status IN ('queued','running') ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($open) {
            return $open;
        }
        $stmt = $this->pdo->prepare("INSERT INTO translogica_sync_runs (kind, status, requested_by, created_at, message) VALUES ('preview', 'queued', ?, NOW(), ?)");
        $stmt->execute([$actorId > 0 ? $actorId : null, 'Wartet auf den Hintergrund-Worker (minütlicher Cron).']);
        $id = $this->pdo instanceof \App\Core\AuditedPDO ? $this->pdo->lastInsertIdForTable('translogica_sync_runs') : $this->pdo->lastInsertId();
        return $this->run((int)$id);
    }

    public function run(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM translogica_sync_runs WHERE id = ?');
        $stmt->execute([$id]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) {
            throw new RuntimeException('Testlauf nicht gefunden.');
        }
        $run['summary'] = json_decode((string)($run['summary_json'] ?? ''), true) ?: [];
        return $run;
    }

    /** Neuester Lauf (beliebiger Status) und neuester abgeschlossener Lauf. */
    public function overview(): array
    {
        $latest = $this->pdo->query('SELECT id FROM translogica_sync_runs ORDER BY id DESC LIMIT 1')->fetchColumn();
        $completed = $this->pdo->query("SELECT id FROM translogica_sync_runs WHERE status = 'completed' ORDER BY id DESC LIMIT 1")->fetchColumn();
        return [
            'latest' => $latest ? $this->run((int)$latest) : null,
            'completed' => $completed ? $this->run((int)$completed) : null,
        ];
    }

    public function status(int $id): array
    {
        $run = $this->run($id);
        return array_intersect_key($run, array_flip(['id', 'status', 'message', 'error_text', 'created_at', 'started_at', 'finished_at']));
    }

    /**
     * Verarbeitet den ältesten wartenden Lauf. Läuft nur einmal gleichzeitig (MariaDB-Sperre).
     *
     * @param callable():array{addresses:list<array<string,mixed>>,contacts:list<array<string,mixed>>} $fetch
     *        liest Translogica (Produktiv: TranslogicaSyncRunService::fromTranslogica())
     */
    public function processNext(callable $fetch): array
    {
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) {
            return ['ok' => true, 'status' => 'busy'];
        }
        try {
            $this->pdo->exec("UPDATE translogica_sync_runs SET status = 'failed', finished_at = NOW(), message = 'Abgebrochen: keine Rückmeldung des Workers.' WHERE status = 'running' AND COALESCE(heartbeat_at, started_at) < (NOW() - INTERVAL ".self::STALE_MINUTES.' MINUTE)');
            $id = $this->pdo->query("SELECT id FROM translogica_sync_runs WHERE status = 'queued' ORDER BY id LIMIT 1")->fetchColumn();
            if (!$id) {
                return ['ok' => true, 'status' => 'idle'];
            }
            $id = (int)$id;
            $this->update($id, ['status' => 'running', 'started_at' => date('Y-m-d H:i:s'), 'message' => 'Translogica wird gelesen …']);
            try {
                $started = microtime(true);
                $data = $fetch();
                $addresses = $data['addresses'];
                $contacts = $data['contacts'];
                $this->update($id, ['message' => 'WeConnect wird verglichen …']);
                $data = new TranslogicaSyncWeConnectData($this->pdo);
                $groups = TranslogicaSyncComparison::plan($addresses, $contacts, $data->companyTenants());
                $rows = TranslogicaSyncComparison::compare($groups, $data->load());
                $this->store($id, $rows);
                // UIDs ohne VIES-Prüfung für den Worker einreihen (Entscheidung Nr. 25/26); der Testlauf selbst fragt VIES nicht ab.
                $viesQueued = (new TranslogicaViesQueue($this->pdo))->enqueue(TranslogicaSyncComparison::viesPendingUids($rows));
                $summary = $this->summarize($rows) + [
                    'vies_queued' => $viesQueued,
                    'vies_thresholds' => array_intersect_key(TranslogicaViesThresholds::load($this->pdo), ['same' => 0, 'review' => 0]),
                    'tl_addresses' => count($addresses),
                    'tl_contacts' => count($contacts),
                    'duration_seconds' => round(microtime(true) - $started, 1),
                ];
                $this->update($id, [
                    'status' => 'completed',
                    'finished_at' => date('Y-m-d H:i:s'),
                    'message' => 'Testlauf abgeschlossen.',
                    'summary_json' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
                $this->cleanup();
                return ['ok' => true, 'status' => 'completed', 'run_id' => $id] + $summary;
            } catch (Throwable $e) {
                $this->update($id, ['status' => 'failed', 'finished_at' => date('Y-m-d H:i:s'), 'message' => 'Testlauf fehlgeschlagen.', 'error_text' => mb_substr($e->getMessage(), 0, 2000)]);
                throw $e;
            }
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /** Produktive Datenbeschaffung: lesende Verbindung zu Translogica (nur im Worker). */
    public static function fromTranslogica(): callable
    {
        return static function (): array {
            $source = new TranslogicaSyncSource(\App\External\TranslogicaConfig::connect());
            return ['addresses' => $source->addresses(), 'contacts' => $source->contacts()];
        };
    }

    /**
     * Ergebnisseite eines Laufs für einen Mandanten.
     *
     * „Alle“ (leere Kategorie) zeigt und zählt „Unverändert“ nicht (Nutzerentscheidung 21.11.2026, alle Mandanten: importiert und
     * stimmig); über die Kategorie „Unverändert“ bleiben sie abrufbar und durchsuchbar.
     *
     * @return array{counts:array<string,int>,all:int,total:int,rows:list<array<string,mixed>>,page:int,pages:int,per_page:int,offset:int}
     */
    public function page(int $runId, int $tenantId, string $category, string $search, int $page, int $perPage): array
    {
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 50;
        $counts = array_fill_keys(array_keys(TranslogicaSyncComparison::CATEGORIES), 0);
        $where = 'run_id = ? AND tenant_id = ?';
        $params = [$runId, $tenantId];
        $search = trim(mb_strtolower($search, 'UTF-8'));
        if ($search !== '') {
            $where .= ' AND search_text LIKE ?';
            $params[] = '%'.addcslashes($search, '%_\\').'%';
        }
        $stmt = $this->pdo->prepare('SELECT category, COUNT(*) AS n FROM translogica_sync_run_rows WHERE '.$where.' GROUP BY category');
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(string)$row['category']] = (int)$row['n'];
        }
        if ($category !== '' && isset($counts[$category])) {
            $where .= ' AND category = ?';
            $params[] = $category;
            $total = $counts[$category];
        } else {
            $where .= " AND category <> 'same'";
            $total = array_sum($counts) - $counts['same'];
        }
        $all = array_sum($counts) - $counts['same'];
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare('SELECT tl_customer_no, category, match_type, customer_id, payload_json FROM translogica_sync_run_rows WHERE '.$where.' ORDER BY sort_name, tl_customer_no LIMIT '.(int)$perPage.' OFFSET '.(int)$offset);
        $stmt->execute($params);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['payload'] = json_decode((string)$row['payload_json'], true) ?: [];
            unset($row['payload_json']);
            $rows[] = $row;
        }
        return compact('counts', 'all', 'total', 'rows', 'page', 'pages', 'offset') + ['per_page' => $perPage];
    }

    /** @param list<array<string,mixed>> $rows */
    private function store(int $runId, array $rows): void
    {
        $this->pdo->beginTransaction();
        try {
            // 100 Zeilen je INSERT: Mit den Detaildaten (19.11.2026) bleibt auch ein Block großer Einträge sicher unter max_allowed_packet (16 MB).
            foreach (array_chunk($rows, 100) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?)'));
                $values = [];
                foreach ($chunk as $row) {
                    array_push($values, $runId, $row['tenant_id'], $row['tl_no'], $row['category'], $row['match_type'], $row['customer_id'], $row['sort_name'], $row['search_text'],
                        json_encode($row['payload'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
                }
                $this->pdo->prepare('INSERT INTO translogica_sync_run_rows (run_id, tenant_id, tl_customer_no, category, match_type, customer_id, sort_name, search_text, payload_json) VALUES '.$placeholders)->execute($values);
                $this->pdo->prepare('UPDATE translogica_sync_runs SET heartbeat_at = NOW() WHERE id = ?')->execute([$runId]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param list<array<string,mixed>> $rows */
    private function summarize(array $rows): array
    {
        $tenants = [];
        foreach ($rows as $row) {
            $tenant = (int)$row['tenant_id'];
            $tenants[$tenant] ??= array_fill_keys(array_keys(TranslogicaSyncComparison::CATEGORIES), 0);
            $tenants[$tenant][$row['category']]++;
        }
        ksort($tenants);
        return ['groups' => count($rows), 'tenants' => $tenants];
    }

    private function update(int $id, array $fields): void
    {
        $fields['heartbeat_at'] = date('Y-m-d H:i:s');
        $set = implode(', ', array_map(static fn(string $f): string => $f.' = ?', array_keys($fields)));
        $this->pdo->prepare('UPDATE translogica_sync_runs SET '.$set.' WHERE id = ?')->execute([...array_values($fields), $id]);
    }

    /** Behält die letzten abgeschlossenen Läufe; ältere Ergebniszeilen werden per Fremdschlüssel mitgelöscht. */
    private function cleanup(): void
    {
        $keep = $this->pdo->query("SELECT id FROM translogica_sync_runs WHERE status = 'completed' ORDER BY id DESC LIMIT ".self::KEEP_COMPLETED)->fetchAll(PDO::FETCH_COLUMN);
        if (count($keep) < self::KEEP_COMPLETED) {
            return;
        }
        $oldest = min(array_map('intval', $keep));
        $this->pdo->prepare("DELETE FROM translogica_sync_runs WHERE id < ? AND status IN ('completed','failed')")->execute([$oldest]);
    }
}
