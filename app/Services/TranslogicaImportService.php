<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Translogica-Import Paket B (Nutzerentscheidungen 19.11.2026): Import-Läufe (Trockenlauf, Import, Rücknahme) als
 * Warteschlange für den Hintergrund-Worker, Auswahl der Datensätze je Stufe und Entscheidungen je Datensatz.
 *
 * - Stufen „Unstrittig“, „Neu“, „Ändern“, „VIES abweichend“ (Paket E, 20.11.2026); Prüffälle nur nach „Freigeben“
 *   (Import nach Plan trotz Prüfgrund).
 * - Jeder Lauf liest Translogica und WeConnect frisch und vergleicht neu (nicht der gespeicherte Testlauf).
 * - „Anzahl“: in der Reihenfolge der Ergebnisliste (Name, TL-Nr.); weitere TL-Nummern derselben UID gehören zum Unternehmen.
 * - Ein Unternehmen, das ein früherer Import in einem anderen Mandanten angelegt hat, wird in der Stufe „Neu“ nur ergänzt
 *   (TL-Nummer, Zahlungsziel, Ansprechpartner), wenn sonst nur Schreibweise/Auffüllen abweicht (gemeinsamer Kundenstamm).
 */
final class TranslogicaImportService
{
    private const LOCK = 'weconnect_translogica_import_worker';
    private const STALE_MINUTES = 60;
    private const MAX_ITEMS = 4000;
    public const STAGES = ['rule' => 'Unstrittig', 'new' => 'Neu', 'change' => 'Ändern', 'vies' => 'VIES abweichend'];
    public const MODES = ['dry' => 'Trockenlauf', 'import' => 'Import', 'undo' => 'Rücknahme'];
    public const DECISIONS = ['release' => 'Freigegeben', 'exclude' => 'Ausgeschlossen', 'assign' => 'Zugeordnet'];
    /**
     * Adresspool (Konzept _docs/adresspool-konzept.md, Entscheidung 18 vom 21.11.2026): Der Import schreibt nicht mehr in
     * Unternehmen, Adressen, Ansprechpartner oder Zahlungsbedingungen. Trockenlauf und Rücknahme früherer Läufe bleiben möglich.
     */
    public const IMPORT_DISABLED_MESSAGE = 'Der Translogica-Import ist abgeschaltet: Adressen und Ansprechpartner kommen täglich in den Adresspool (Systemadressen); WeConnect-Stammdaten werden nicht mehr überschrieben. Nur Trockenlauf und Rücknahme früherer Läufe sind möglich.';

    /**
     * @param bool $writesEnabled Schreibende Import-Läufe (Neu/Unstrittig/Ändern/Einzeln). Im Betrieb immer false
     *   (Entscheidung 18 vom 21.11.2026); nur Regressionstests des Schreibwegs (Rücknahme früherer Läufe) setzen true.
     */
    public function __construct(private readonly PDO $pdo, private readonly bool $writesEnabled = false) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, 'translogica_import_runs')
            && DatabaseSchema::tableExists($this->pdo, 'translogica_import_log')
            && DatabaseSchema::tableExists($this->pdo, 'translogica_row_decisions');
    }

    /**
     * Reiht einen Lauf ein. Warteschlange (Nutzerentscheidung 20.11.2026): beliebig viele Trockenläufe/Importe, auch je
     * Mandant mehrere; der Worker arbeitet sie nacheinander in Anlagereihenfolge ab, nie parallel. Eine Rücknahme wird nur
     * eingereiht, wenn für den Mandanten des zurückzunehmenden Laufs nichts wartet oder läuft.
     */
    public function enqueue(string $mode, string $stage, int $tenantId, ?int $limit, int $actor, string $tlNo = '', ?int $undoOf = null): array
    {
        if (!isset(self::MODES[$mode])) throw new RuntimeException('Unbekannte Laufart.');
        if ($mode === 'import' && !$this->writesEnabled) throw new RuntimeException(self::IMPORT_DISABLED_MESSAGE);
        if ($mode !== 'undo') {
            if ($tlNo === '' && !isset(self::STAGES[$stage])) throw new RuntimeException('Bitte eine Stufe wählen.');
            if ($tenantId <= 0) throw new RuntimeException('Bitte einen Mandanten wählen.');
            if ($limit !== null && ($limit < 1 || $limit > 10000)) throw new RuntimeException('Die Anzahl muss zwischen 1 und 10.000 liegen.');
        }
        if ($mode === 'undo') {
            $target = $this->run((int)$undoOf);
            if ($target['mode'] !== 'import' || $target['status'] !== 'completed') throw new RuntimeException('Zurücknehmen ist nur für abgeschlossene Import-Läufe möglich.');
            $s = $this->pdo->prepare("SELECT id FROM translogica_import_runs WHERE status IN ('queued','running') AND tenant_id = ? ORDER BY id LIMIT 1");
            $s->execute([(int)$target['tenant_id']]);
            $open = $s->fetchColumn();
            if ($open !== false) throw new RuntimeException('Für diesen Mandanten wartet oder läuft noch ein Lauf (#'.(int)$open.'). Zurücknehmen ist erst danach möglich.');
            $s = $this->pdo->prepare("SELECT COUNT(*) FROM translogica_import_runs WHERE mode='undo' AND undo_of_run_id=? AND status='completed'");
            $s->execute([(int)$undoOf]);
            if ((int)$s->fetchColumn() > 0 && !$this->hasOpenLog((int)$undoOf)) throw new RuntimeException('Dieser Lauf wurde bereits zurückgenommen.');
            $tenantId = (int)$target['tenant_id'];
            $stage = (string)$target['stage'];
        }
        $this->pdo->prepare('INSERT INTO translogica_import_runs (mode, stage, tenant_id, row_limit, tl_customer_no, undo_of_run_id, status, requested_by, created_at, message) VALUES (?,?,?,?,?,?,?,?,NOW(),?)')
            ->execute([$mode, $tlNo !== '' ? 'single' : $stage, $tenantId ?: null, $limit, $tlNo !== '' ? $tlNo : null, $undoOf, 'queued', $actor > 0 ? $actor : null, 'Wartet auf den Hintergrund-Worker (minütlicher Cron).']);
        $id = $this->pdo instanceof \App\Core\AuditedPDO ? $this->pdo->lastInsertIdForTable('translogica_import_runs') : $this->pdo->lastInsertId();
        return $this->run((int)$id);
    }

    public function run(int $id): array
    {
        $s = $this->pdo->prepare('SELECT * FROM translogica_import_runs WHERE id = ?');
        $s->execute([$id]);
        $run = $s->fetch(PDO::FETCH_ASSOC);
        if (!$run) throw new RuntimeException('Import-Lauf nicht gefunden.');
        $run['summary'] = json_decode((string)($run['summary_json'] ?? ''), true) ?: [];
        unset($run['summary_json']);
        return $run;
    }

    /** Letzte Läufe für die Liste (ohne Einzelergebnisse). @return list<array<string,mixed>> */
    public function runs(int $limit = 10, int $offset = 0): array
    {
        // Liste ohne Einzelergebnisse (JSON_REMOVE): auch große Läufe bleiben beim Blättern klein (Performance).
        $rows = $this->pdo->query('SELECT r.id, r.mode, r.stage, r.tenant_id, r.row_limit, r.tl_customer_no, r.undo_of_run_id, r.status, r.requested_by, r.created_at, r.started_at, r.finished_at, r.heartbeat_at, r.message, r.error_text, JSON_REMOVE(r.summary_json, \'$.items\') AS summary_json, u.id AS undo_id, u.status AS undo_status, (SELECT COUNT(*) FROM translogica_import_log l WHERE l.run_id = r.id AND l.undone_at IS NULL) AS open_log FROM translogica_import_runs r LEFT JOIN translogica_import_runs u ON u.undo_of_run_id = r.id AND u.mode = \'undo\' AND u.id = (SELECT MAX(x.id) FROM translogica_import_runs x WHERE x.undo_of_run_id = r.id) ORDER BY r.id DESC LIMIT '.max(1, min(250, $limit)).' OFFSET '.max(0, $offset))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $summary = json_decode((string)($row['summary_json'] ?? ''), true) ?: [];
            unset($summary['items'], $row['summary_json']);
            $row['summary'] = $summary;
        }
        unset($row);
        return $rows;
    }

    /** Offene Läufe (wartet/läuft) für die Anzeige: erster offener Lauf, Anzahl und betroffene Mandanten. */
    public function openRuns(): array
    {
        $rows = $this->pdo->query("SELECT id, tenant_id FROM translogica_import_runs WHERE status IN ('queued','running') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $tenants = [];
        foreach ($rows as $row) if ($row['tenant_id'] !== null) $tenants[(int)$row['tenant_id']] = true;
        return ['first_id' => $rows !== [] ? (int)$rows[0]['id'] : null, 'count' => count($rows), 'tenants' => $tenants];
    }

    /** Anzahl offener Läufe, die vor dem angegebenen Lauf abgearbeitet werden. */
    public function openBefore(int $id): int
    {
        $s = $this->pdo->prepare("SELECT COUNT(*) FROM translogica_import_runs WHERE status IN ('queued','running') AND id < ?");
        $s->execute([$id]);
        return (int)$s->fetchColumn();
    }

    public function countRuns(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM translogica_import_runs')->fetchColumn();
    }

    public function status(int $id): array
    {
        $run = $this->run($id);
        return array_intersect_key($run, array_flip(['id', 'status', 'message', 'error_text', 'created_at', 'started_at', 'finished_at']));
    }

    // ---------------------------------------------------------------- Entscheidungen je Datensatz

    public function decide(int $tenantId, string $tlNo, string $decision, ?int $customerId, int $actor, string $note = ''): void
    {
        if (!isset(self::DECISIONS[$decision])) throw new RuntimeException('Unbekannte Entscheidung.');
        $tlNo = trim($tlNo);
        if ($tenantId <= 0 || $tlNo === '' || mb_strlen($tlNo) > 40) throw new RuntimeException('Ungültiger Datensatz.');
        if ($decision === 'assign') {
            $s = $this->pdo->prepare('SELECT id FROM customers WHERE id = ?');
            $s->execute([(int)$customerId]);
            if ($s->fetchColumn() === false) throw new RuntimeException('Bitte ein vorhandenes Unternehmen auswählen.');
        } else {
            $customerId = null;
        }
        $this->pdo->prepare('INSERT INTO translogica_row_decisions (tenant_id, tl_customer_no, decision, customer_id, note, decided_by, decided_at) VALUES (?,?,?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE decision = VALUES(decision), customer_id = VALUES(customer_id), note = VALUES(note), decided_by = VALUES(decided_by), decided_at = VALUES(decided_at)')
            ->execute([$tenantId, $tlNo, $decision, $customerId, $note !== '' ? mb_substr($note, 0, 500) : null, $actor > 0 ? $actor : null]);
    }

    public function clearDecision(int $tenantId, string $tlNo): void
    {
        $this->pdo->prepare('DELETE FROM translogica_row_decisions WHERE tenant_id = ? AND tl_customer_no = ?')->execute([$tenantId, trim($tlNo)]);
    }

    /** @return array<string,array{decision:string,customer_id:?int,customer_name:string}> je TL-Nummer */
    public function decisions(int $tenantId, array $tlNumbers): array
    {
        $tlNumbers = array_values(array_unique(array_filter(array_map('strval', $tlNumbers), static fn(string $n): bool => $n !== '')));
        if ($tlNumbers === [] || !DatabaseSchema::tableExists($this->pdo, 'translogica_row_decisions')) return [];
        $s = $this->pdo->prepare('SELECT d.tl_customer_no, d.decision, d.customer_id, c.name FROM translogica_row_decisions d LEFT JOIN customers c ON c.id = d.customer_id WHERE d.tenant_id = ? AND d.tl_customer_no IN ('.implode(',', array_fill(0, count($tlNumbers), '?')).')');
        $s->execute([$tenantId, ...$tlNumbers]);
        $result = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(string)$row['tl_customer_no']] = ['decision' => (string)$row['decision'], 'customer_id' => $row['customer_id'] === null ? null : (int)$row['customer_id'], 'customer_name' => (string)($row['name'] ?? '')];
        }
        return $result;
    }

    // ---------------------------------------------------------------- Auswahl

    /**
     * Art und Stufe eines Datensatzes für den Import: kind new|new_vies|rule|change, stage rule|new|change|vies; null = nicht
     * importierbar. $decision überschreibt die im Ergebnis gespeicherte Entscheidung (aktueller Stand für die Anzeige).
     *
     * @param array<int,true> $importCreated Unternehmen, die ein früherer Import angelegt hat
     * @return array{kind:string,stage:string}|null
     */
    public static function classify(array $row, array $importCreated = [], ?array $decision = null, bool $useDecision = false): ?array
    {
        $payload = (array)($row['payload'] ?? []);
        $category = (string)($row['category'] ?? '');
        $base = (string)($payload['base_category'] ?? $category);
        $decisionType = (string)(($useDecision ? $decision : ($payload['decision'] ?? null))['decision'] ?? '');
        if ($decisionType === 'exclude') return null;
        $effective = $category === 'review' ? ($decisionType === 'release' ? $base : '') : $category;
        $customerId = (int)($row['customer_id'] ?? 0);
        if ($effective === 'new' && $customerId === 0) return ['kind' => 'new', 'stage' => 'new'];
        if ($effective === 'rule' && $customerId > 0) return ['kind' => 'rule', 'stage' => 'rule'];
        // Paket E (Nutzerauftrag 20.11.2026): „Ändern“ und „VIES abweichend“.
        if ($effective === 'change' && $customerId > 0) return ['kind' => 'change', 'stage' => 'change'];
        if ($effective === 'vies') return $customerId > 0 ? ['kind' => 'change', 'stage' => 'vies'] : ['kind' => 'new_vies', 'stage' => 'vies'];
        return null;
    }

    /**
     * Gruppen für einen Lauf (Reihenfolge der Ergebnisliste; neue Unternehmen mit ihren weiteren TL-Nummern derselben UID).
     *
     * @param list<array<string,mixed>> $rows frisch verglichene Ergebniszeilen
     * @return array{groups:list<array{kind:string,rows:list<array<string,mixed>>}>,skipped:list<array<string,string>>}
     */
    public static function select(array $rows, int $tenantId, string $stage, ?int $limit, string $tlNo, array $importCreated): array
    {
        $rows = array_values(array_filter($rows, static fn(array $r): bool => (int)$r['tenant_id'] === $tenantId));
        usort($rows, static fn(array $a, array $b): int => [(string)$a['sort_name'], (string)$a['tl_no']] <=> [(string)$b['sort_name'], (string)$b['tl_no']]);
        $members = [];
        foreach ($rows as $row) {
            $plan = (array)($row['payload']['plan'] ?? []);
            if (($plan['main_source'] ?? '') === 'cluster' && empty($row['customer_id'])) $members[(string)($plan['main_tl_no'] ?? '')][] = $row;
        }
        $groups = [];
        $skipped = [];
        $viesSeen = [];
        foreach ($rows as $row) {
            if ($tlNo !== '' && (string)$row['tl_no'] !== $tlNo) continue;
            $class = self::classify($row, $importCreated);
            $plan = (array)($row['payload']['plan'] ?? []);
            if ($class === null) {
                if ($tlNo !== '') $skipped[] = ['tl_no' => (string)$row['tl_no'], 'message' => (($row['payload']['decision']['decision'] ?? '') === 'exclude' ? 'Ausgeschlossen.' : 'Nicht importierbar (Kategorie „'.(TranslogicaSyncComparison::CATEGORIES[$row['category']] ?? $row['category']).'“).')];
                continue;
            }
            if ($tlNo === '' && $class['stage'] !== $stage) continue;
            if ($class['kind'] === 'new' && ($plan['main_source'] ?? '') === 'cluster') {
                if ($tlNo !== '') $skipped[] = ['tl_no' => (string)$row['tl_no'], 'message' => 'Wird mit TL-Nr. '.(string)($plan['main_tl_no'] ?? '').' (gleiche UID) importiert.'];
                continue;
            }
            if ($limit !== null && count($groups) >= $limit) break;
            $group = [$row];
            if ($class['kind'] === 'new') {
                foreach ($members[(string)$row['tl_no']] ?? [] as $member) {
                    if (self::classify($member, $importCreated) !== null) $group[] = $member;
                }
            }
            // Neue Unternehmen mit VIES-Hauptadresse: weitere TL-Nummern derselben UID werden Niederlassungen desselben Unternehmens.
            if ($class['kind'] === 'new_vies') {
                $uid = (string)($row['payload']['uid'] ?? '');
                if ($uid !== '' && isset($viesSeen[$uid])) continue;
                if ($uid !== '') {
                    $viesSeen[$uid] = true;
                    foreach ($rows as $other) {
                        if ((string)$other['tl_no'] !== (string)$row['tl_no'] && (string)($other['payload']['uid'] ?? '') === $uid && (self::classify($other, $importCreated)['kind'] ?? '') === 'new_vies') $group[] = $other;
                    }
                }
            }
            $groups[] = ['kind' => $class['kind'], 'rows' => $group];
        }
        if ($tlNo !== '' && $groups === [] && $skipped === []) $skipped[] = ['tl_no' => $tlNo, 'message' => 'TL-Nummer im aktuellen Translogica-Stand dieses Mandanten nicht gefunden.'];
        return ['groups' => $groups, 'skipped' => $skipped];
    }

    /** @return array<int,true> Unternehmen, die ein (nicht zurückgenommener) Import angelegt hat */
    public function importCreatedCustomers(): array
    {
        $ids = $this->pdo->query("SELECT DISTINCT row_id FROM translogica_import_log WHERE table_name = 'customers' AND action = 'insert' AND undone_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys(array_map('intval', $ids), true);
    }

    // ---------------------------------------------------------------- Worker

    /**
     * Verarbeitet den ältesten wartenden Import-Lauf (eine Ausführung gleichzeitig, MariaDB-Sperre).
     *
     * @param callable():array{addresses:list<array<string,mixed>>,contacts:list<array<string,mixed>>} $fetch
     * @param null|callable(string,int,string,string,array<string,mixed>):void $audit
     */
    public function processNext(callable $fetch, ?callable $audit = null): array
    {
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) {
            return ['ok' => true, 'status' => 'busy'];
        }
        try {
            $this->pdo->exec("UPDATE translogica_import_runs SET status = 'failed', finished_at = NOW(), message = 'Abgebrochen: keine Rückmeldung des Workers.' WHERE status = 'running' AND COALESCE(heartbeat_at, started_at) < (NOW() - INTERVAL ".self::STALE_MINUTES.' MINUTE)');
            $id = $this->pdo->query("SELECT id FROM translogica_import_runs WHERE status = 'queued' ORDER BY id LIMIT 1")->fetchColumn();
            if (!$id) return ['ok' => true, 'status' => 'idle'];
            $run = $this->run((int)$id);
            if ($run['mode'] === 'import' && !$this->writesEnabled) {
                // Vor der Abschaltung eingereihte Import-Läufe werden nicht mehr ausgeführt (Entscheidung 18, 21.11.2026).
                $this->update((int)$id, ['status' => 'failed', 'finished_at' => date('Y-m-d H:i:s'), 'message' => self::IMPORT_DISABLED_MESSAGE]);
                return ['ok' => false, 'status' => 'failed', 'run' => (int)$id, 'error' => self::IMPORT_DISABLED_MESSAGE];
            }
            $this->update((int)$id, ['status' => 'running', 'started_at' => date('Y-m-d H:i:s'), 'message' => $run['mode'] === 'undo' ? 'Rücknahme läuft …' : 'Translogica wird gelesen …']);
            $started = microtime(true);
            try {
                $actor = (int)$run['requested_by'];
                if (!\App\Auth\SysadminAccess::allows($this->pdo, $actor)) {
                    throw new RuntimeException('Der auslösende Benutzer ist kein aktiver Sysadmin mehr.');
                }
                $writer = new TranslogicaImportWriter($this->pdo, $audit);
                if ($run['mode'] === 'undo') {
                    $result = $writer->undo((int)$run['undo_of_run_id'], (int)$id, $actor);
                    $summary = ['mode' => 'undo', 'undone' => $result['undone'], 'kept' => $result['kept'], 'notes' => array_slice($result['notes'], 0, 500)];
                    $message = 'Rücknahme abgeschlossen: '.$result['undone'].' Zeilen zurückgenommen'.($result['kept'] > 0 ? ', '.$result['kept'].' bleiben (siehe Hinweise)' : '').'.';
                } else {
                    $data = $fetch();
                    $this->update((int)$id, ['message' => 'WeConnect wird verglichen …']);
                    $wc = new TranslogicaSyncWeConnectData($this->pdo);
                    $rows = TranslogicaSyncComparison::compare(TranslogicaSyncComparison::plan($data['addresses'], $data['contacts'], $wc->companyTenants()), $wc->load());
                    $selection = self::select($rows, (int)$run['tenant_id'], (string)$run['stage'], $run['row_limit'] === null ? null : (int)$run['row_limit'], (string)($run['tl_customer_no'] ?? ''), $this->importCreatedCustomers());
                    $summary = $this->execute($writer, $selection, (int)$id, $actor, $run['mode'] === 'dry');
                    $message = ($run['mode'] === 'dry' ? 'Trockenlauf abgeschlossen (nichts gespeichert): ' : 'Import abgeschlossen: ')
                        .$summary['counts']['written'].($run['mode'] === 'dry' ? ' geplant' : ' geschrieben').', '.$summary['counts']['skipped'].' übersprungen, '.$summary['counts']['error'].' Fehler.';
                }
                $summary['duration_seconds'] = round(microtime(true) - $started, 1);
                $this->update((int)$id, ['status' => 'completed', 'finished_at' => date('Y-m-d H:i:s'), 'message' => mb_substr($message, 0, 500),
                    'summary_json' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)]);
                return ['ok' => true, 'status' => 'completed', 'run_id' => (int)$id, 'message' => $message];
            } catch (Throwable $e) {
                $this->update((int)$id, ['status' => 'failed', 'finished_at' => date('Y-m-d H:i:s'), 'message' => 'Import-Lauf fehlgeschlagen.', 'error_text' => mb_substr($e->getMessage(), 0, 2000)]);
                throw $e;
            }
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /** @param array{groups:list<array{kind:string,rows:list<array<string,mixed>>}>,skipped:list<array<string,string>>} $selection */
    private function execute(TranslogicaImportWriter $writer, array $selection, int $runId, int $actor, bool $dry): array
    {
        $counts = ['written' => 0, 'unchanged' => 0, 'skipped' => 0, 'error' => 0, 'customers_created' => 0, 'customers_updated' => 0];
        $items = [];
        foreach ($selection['skipped'] as $skip) {
            $counts['skipped']++;
            $items[] = ['tl_no' => $skip['tl_no'], 'name' => '', 'status' => 'skipped', 'customer_id' => null, 'message' => $skip['message'], 'actions' => [], 'notes' => []];
        }
        $total = count($selection['groups']);
        foreach ($selection['groups'] as $index => $group) {
            $names = [];
            foreach ($group['rows'] as $row) $names[(string)$row['tl_no']] = (string)($row['payload']['name'] ?? '');
            foreach ($writer->import($group['rows'], $group['kind'], $runId, $actor, $dry) as $result) {
                $status = $result['status'] === 'planned' ? 'written' : $result['status'];
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                $types = array_column($result['actions'], 'type');
                if (in_array('customer_created', $types, true)) $counts['customers_created']++;
                elseif ($result['actions'] !== []) $counts['customers_updated']++;
                if (count($items) < self::MAX_ITEMS) {
                    $items[] = ['tl_no' => $result['tl_no'], 'name' => $names[$result['tl_no']] ?? '', 'kind' => $group['kind'], 'status' => $result['status'], 'customer_id' => $result['customer_id'],
                        'message' => $result['message'], 'actions' => array_slice($result['actions'], 0, 40), 'notes' => $result['notes']];
                }
            }
            if ($index % 10 === 9) $this->update($runId, ['message' => ($dry ? 'Trockenlauf' : 'Import').': '.($index + 1).' von '.$total.' …']);
        }
        return ['mode' => $dry ? 'dry' : 'import', 'groups' => $total, 'counts' => $counts, 'items' => $items];
    }

    private function hasOpenLog(int $runId): bool
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM translogica_import_log WHERE run_id = ? AND undone_at IS NULL');
        $s->execute([$runId]);
        return (int)$s->fetchColumn() > 0;
    }

    private function update(int $id, array $fields): void
    {
        $fields['heartbeat_at'] = date('Y-m-d H:i:s');
        $set = implode(', ', array_map(static fn(string $f): string => $f.' = ?', array_keys($fields)));
        $this->pdo->prepare('UPDATE translogica_import_runs SET '.$set.' WHERE id = ?')->execute([...array_values($fields), $id]);
    }
}
