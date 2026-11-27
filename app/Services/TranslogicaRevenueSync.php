<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Core\Env;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Translogica-Umsatzimport (Konzept _docs/translogica-umsatz-konzept.md, Nutzerfreigabe 20.11.2026).
 *
 * Läufe (Tabelle translogica_revenue_runs), ausgeführt ausschließlich im Translogica-Worker:
 * - initial: Erstbefüllung aller Aufträge ab 01.01.2022, startet automatisch, sobald TRANSLOGICA_REVENUE_ENABLED=1.
 * - daily: täglich ab 1:00 Uhr geänderte Aufträge, danach Neuberechnung aller Buchungen aus den Rohdaten
 *   (übernimmt geänderte Kundenzuordnungen ohne Translogica-Zugriff).
 * - full: sonntags ab 1:00 Uhr statt daily; liest alle Aufträge neu und entfernt in Translogica gelöschte.
 * - customer: „Umsätze einlesen“ für ein Unternehmen (alle TL-Adressen, alle Mandanten).
 * - recompute: nur Neuberechnung aus den Rohdaten.
 * Rohdaten bleiben unverändert gespeichert; Buchungen in revenue_facts (source = translogica) werden daraus abgeleitet.
 */
final class TranslogicaRevenueSync
{
    public const TYPES = ['initial' => 'Erstbefüllung', 'daily' => 'Täglicher Abgleich', 'full' => 'Vollabgleich', 'customer' => 'Umsätze einlesen', 'recompute' => 'Neuberechnung'];
    private const LOCK = 'weconnect_translogica_revenue_worker';
    private const PAGE = 1000;
    private const DERIVE_PAGE = 2000;
    private const TZ = 'Europe/Vienna';

    /** @var array<string,int>|null */
    private ?array $tenants = null;
    /** Zeitpunkt des laufenden Worker-Durchgangs (alle Zeitstempel eines Durchgangs gleich, im Test steuerbar). */
    private ?DateTimeImmutable $clock = null;
    private ?bool $poolReady = null;

    public function __construct(private readonly PDO $pdo) {}

    public static function enabled(): bool
    {
        return (string)Env::get('TRANSLOGICA_REVENUE_ENABLED', '0') === '1';
    }

    public function ready(): bool
    {
        foreach (['translogica_revenue_runs', 'translogica_orders', 'translogica_order_sendings', 'translogica_order_tours', 'translogica_order_prices',
            'translogica_order_documents', 'translogica_company_tenants', 'revenue_facts', 'revenue_import_files', 'customer_external_ids'] as $table) {
            if (!DatabaseSchema::tableExists($this->pdo, $table)) {
                return false;
            }
        }
        return DatabaseSchema::hasColumn($this->pdo, 'revenue_facts', 'tenant_id') && DatabaseSchema::hasColumn($this->pdo, 'customer_external_ids', 'tenant_id');
    }

    /** Legt einen Lauf an; ein gleichartiger offener Lauf wird wiederverwendet. */
    public function enqueue(string $type, ?int $customerId, ?int $actorId): array
    {
        if (!isset(self::TYPES[$type])) {
            throw new \InvalidArgumentException('Unbekannte Laufart.');
        }
        $customerId = $type === 'customer' ? (int)$customerId : null;
        if ($type === 'customer' && $customerId <= 0) {
            throw new \InvalidArgumentException('Unternehmen fehlt.');
        }
        $stmt = $this->pdo->prepare("SELECT * FROM translogica_revenue_runs WHERE run_type = ? AND status IN ('queued','running') AND (customer_id <=> ?) ORDER BY id LIMIT 1");
        $stmt->execute([$type, $customerId]);
        $open = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($open) {
            return $open + ['reused' => true];
        }
        $this->pdo->prepare("INSERT INTO translogica_revenue_runs (run_type, status, customer_id, requested_by, created_at) VALUES (?, 'queued', ?, ?, ?)")
            ->execute([$type, $customerId, $actorId, $this->now()]);
        $id = $this->insertId('translogica_revenue_runs');
        return $this->run($id) + ['reused' => false];
    }

    public function run(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM translogica_revenue_runs WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Stand für die Kundenseite: letzter abgeschlossener Lauf, der dieses Unternehmen umfasst, und offener Einzellauf.
     * @return array{last:?string,pending:bool,failed:?string}
     */
    public function customerStatus(int $customerId): array
    {
        $stmt = $this->pdo->prepare("SELECT MAX(finished_at) FROM translogica_revenue_runs WHERE status = 'done' AND (run_type IN ('initial','daily','full') OR (run_type = 'customer' AND customer_id = ?))");
        $stmt->execute([$customerId]);
        $last = $stmt->fetchColumn();
        $stmt = $this->pdo->prepare("SELECT status, error_message FROM translogica_revenue_runs WHERE run_type = 'customer' AND customer_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$customerId]);
        $latest = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'last' => $last !== false && $last !== null ? (string)$last : null,
            'pending' => in_array((string)($latest['status'] ?? ''), ['queued', 'running'], true),
            'failed' => (string)($latest['status'] ?? '') === 'failed' ? (string)($latest['error_message'] ?? '') : null,
        ];
    }

    /**
     * Ein Worker-Durchgang: fällige Läufe anlegen, dann den nächsten Lauf bis zum Zeitbudget bearbeiten.
     * @param callable():TranslogicaRevenueSource $source
     */
    public function processNext(callable $source, ?DateTimeImmutable $now = null, int $budgetSeconds = 40): array
    {
        if (!self::enabled() || !$this->ready()) {
            return ['status' => 'idle', 'reason' => 'disabled'];
        }
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) {
            return ['status' => 'busy'];
        }
        $runId = 0;
        $this->clock = $now ?? new DateTimeImmutable('now', new DateTimeZone(self::TZ));
        try {
            $this->schedule($this->clock);
            $run = $this->pdo->query("SELECT * FROM translogica_revenue_runs WHERE status IN ('queued','running')
                ORDER BY CASE WHEN run_type = 'customer' THEN 0 ELSE 1 END, id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$run) {
                return ['status' => 'idle'];
            }
            $runId = (int)$run['id'];
            if ($run['status'] === 'queued') {
                $this->update($runId, ['status' => 'running', 'started_at' => $this->now()]);
            }
            $deadline = microtime(true) + max(5, $budgetSeconds);
            // Massendaten wie revenue_facts nicht einzeln ins Änderungsprotokoll; Nachweis über translogica_revenue_runs.
            $done = $this->withoutAudit(fn(): bool => $this->execute($this->run($runId), $source, $deadline));
            if ($done) {
                $this->finish($runId);
                return ['status' => 'done', 'run' => $runId, 'type' => $run['run_type']];
            }
            $this->update($runId, ['heartbeat_at' => $this->now()]);
            return ['status' => 'running', 'run' => $runId, 'type' => $run['run_type']];
        } catch (Throwable $e) {
            if ($runId > 0) {
                $this->update($runId, ['status' => 'failed', 'finished_at' => $this->now(), 'error_message' => mb_substr($e->getMessage(), 0, 500)]);
            }
            return ['status' => 'failed', 'run' => $runId, 'error' => mb_substr($e->getMessage(), 0, 300)];
        } finally {
            $this->clock = null;
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /** Erstbefüllung sofort, danach täglich ab 1:00 Uhr (sonntags Vollabgleich). */
    public function schedule(DateTimeImmutable $now): void
    {
        $initial = $this->pdo->query("SELECT status FROM translogica_revenue_runs WHERE run_type = 'initial' ORDER BY id DESC LIMIT 1")->fetchColumn();
        if ($initial === false) {
            $this->enqueue('initial', null, null);
            return;
        }
        if ($initial !== 'done' || (int)$now->format('G') < 1) {
            return;
        }
        $today = $now->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM translogica_revenue_runs WHERE run_type IN ('daily','full') AND created_at >= ?");
        $stmt->execute([$today.' 00:00:00']);
        if ((int)$stmt->fetchColumn() === 0) {
            $this->enqueue($now->format('N') === '7' ? 'full' : 'daily', null, null);
        }
    }

    /** @param callable():TranslogicaRevenueSource $sourceFactory */
    private function execute(array $run, callable $sourceFactory, float $deadline): bool
    {
        $id = (int)$run['id'];
        $type = (string)$run['run_type'];
        $phase = (string)($run['phase'] ?? '');
        if ($type === 'recompute' || $phase === 'recompute') {
            return $this->recomputeStep($run, $deadline);
        }
        $source = $sourceFactory();
        if ($run['watermark_at'] === null) {
            $this->update($id, ['watermark_at' => $source->now()]);
            $run = $this->run($id);
        }
        if ($type === 'initial' || $type === 'full') {
            $cursor = (string)($run['cursor_order_no'] ?? '');
            while (microtime(true) < $deadline) {
                $page = $source->orderPage($cursor, self::PAGE);
                if ($page === []) {
                    $this->markRemoved($id);
                    return $type === 'full' ? $this->startRecompute($id, $deadline) : true;
                }
                $this->processOrders($run, $source, array_values($page));
                $keys = array_keys($page);
                $cursor = (string)end($keys);
                $this->update($id, ['cursor_order_no' => $cursor]);
            }
            return false;
        }
        if ($type === 'daily') {
            $since = $this->lastWatermark($id);
            $ids = $since === null ? [] : $source->changedOrderIds($since);
            foreach (array_chunk($ids, self::PAGE) as $chunk) {
                $this->processOrders($run, $source, $chunk);
            }
            return $this->startRecompute($id, $deadline);
        }
        if ($type === 'customer') {
            $sql = "SELECT DISTINCT UPPER(external_address_id) FROM customer_external_ids WHERE source = 'translogica' AND customer_id = ? AND is_active = 1 AND external_address_id IS NOT NULL AND external_address_id <> ''";
            $params = [(int)$run['customer_id']];
            if ($this->poolReady()) {
                // Auch die zugeordneten Systemadressen des Unternehmens (Adresspool, 21.11.2026).
                $sql .= " UNION SELECT DISTINCT UPPER(source_address_id) FROM customer_source_addresses WHERE source = 'translogica' AND customer_id = ?";
                $params[] = (int)$run['customer_id'];
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $addresses = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $ids = $source->orderIdsForCustomers($addresses);
            foreach (array_chunk($ids, self::PAGE) as $chunk) {
                $this->processOrders($run, $source, $chunk);
            }
            // Bereits gespeicherte Aufträge dieser Adressen neu zuordnen (z. B. nach geänderter Zuordnung).
            if ($addresses !== []) {
                $stmt = $this->pdo->prepare('SELECT order_id FROM translogica_orders WHERE customer_address_id IN ('.implode(',', array_fill(0, count($addresses), '?')).')');
                $stmt->execute($addresses);
                $this->derive(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)), $id);
            }
            return true;
        }
        throw new \RuntimeException('Unbekannte Laufart '.$type);
    }

    private function startRecompute(int $id, float $deadline): bool
    {
        $this->update($id, ['phase' => 'recompute', 'cursor_order_no' => '']);
        return $this->recomputeStep($this->run($id), $deadline);
    }

    private function recomputeStep(array $run, float $deadline): bool
    {
        $id = (int)$run['id'];
        $cursor = (string)($run['cursor_order_no'] ?? '');
        if (($run['phase'] ?? null) === null) {
            $this->update($id, ['phase' => 'recompute']);
        }
        while (microtime(true) < $deadline) {
            $stmt = $this->pdo->prepare('SELECT order_id, order_no FROM translogica_orders WHERE order_no > ? ORDER BY order_no LIMIT '.self::DERIVE_PAGE);
            $stmt->execute([$cursor]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === []) {
                return true;
            }
            $this->derive(array_map(static fn(array $r): string => (string)$r['order_id'], $rows), $id);
            $cursor = (string)$rows[count($rows) - 1]['order_no'];
            $this->update($id, ['cursor_order_no' => $cursor]);
        }
        return false;
    }

    private function lastWatermark(int $exceptId): ?string
    {
        $stmt = $this->pdo->prepare("SELECT MAX(watermark_at) FROM translogica_revenue_runs WHERE status = 'done' AND run_type IN ('initial','daily','full') AND id <> ?");
        $stmt->execute([$exceptId]);
        $value = $stmt->fetchColumn();
        if ($value === false || $value === null) {
            return null;
        }
        // Ein Tag Überlappung gegen Uhr- und Transaktionsversatz.
        return (new DateTimeImmutable((string)$value))->modify('-1 day')->format('Y-m-d H:i:s');
    }

    /**
     * Rohdaten zu den Aufträgen laden, unverändert speichern, geänderte Aufträge ableiten.
     * @param list<string> $orderIds
     */
    private function processOrders(array $run, TranslogicaRevenueSource $source, array $orderIds): void
    {
        $runId = (int)$run['id'];
        $data = $source->load($orderIds);
        $byOrder = [];
        foreach (['sendings', 'prices', 'documents'] as $part) {
            foreach ($data[$part] as $row) {
                $byOrder[strtoupper((string)$row['order_id'])][$part][] = $row;
            }
        }
        $orders = [];
        foreach ($data['orders'] as $order) {
            $oid = strtoupper((string)$order['order_id']);
            $parts = $byOrder[$oid] ?? [];
            foreach (['sendings', 'prices', 'documents'] as $part) {
                $parts[$part] = $parts[$part] ?? [];
                usort($parts[$part], static fn(array $a, array $b): int => strcmp(json_encode($a) ?: '', json_encode($b) ?: ''));
            }
            $hashOrder = $order;
            unset($hashOrder['tl_updated_at']);
            $orders[$oid] = ['row' => $order, 'parts' => $parts, 'hash' => hash('sha256', json_encode([$hashOrder, $parts], JSON_UNESCAPED_UNICODE) ?: '')];
        }
        if ($orders === []) {
            return;
        }
        $ids = array_keys($orders);
        $existing = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $stmt = $this->pdo->prepare('SELECT order_id, content_hash, removed_at FROM translogica_orders WHERE order_id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existing[(string)$row['order_id']] = $row;
            }
        }
        $changed = [];
        foreach ($orders as $oid => $o) {
            $old = $existing[$oid] ?? null;
            if ($old === null || $old['content_hash'] !== $o['hash'] || $old['removed_at'] !== null) {
                $changed[] = $oid;
            }
        }
        $tenants = $this->tenants();
        $now = $this->now();
        $this->pdo->beginTransaction();
        try {
            if ($changed !== []) {
                $in = implode(',', array_fill(0, count($changed), '?'));
                foreach (['translogica_order_sendings', 'translogica_order_prices', 'translogica_order_documents'] as $table) {
                    $this->pdo->prepare("DELETE FROM $table WHERE order_id IN ($in)")->execute($changed);
                }
                $sendings = []; $prices = []; $documents = [];
                foreach ($changed as $oid) {
                    foreach ($orders[$oid]['parts']['sendings'] as $s) {
                        $sendings[] = [strtoupper((string)$s['sending_id']), $oid, (int)$s['sending_type'], self::guid($s['parent_sending_id'] ?? null), self::guid($s['tour_id'] ?? null),
                            (float)$s['cost_eur'], (float)$s['price_eur'], (int)$s['km_toll'], (int)$s['km_free'], (float)$s['weight_kg'], (float)$s['quantity'], self::str($s['unit'] ?? null, 200),
                            (float)$s['loading_meter'], self::str($s['loading_country'] ?? null, 3), self::str($s['loading_zip'] ?? null, 20), self::str($s['loading_city'] ?? null, 120),
                            self::str($s['unloading_country'] ?? null, 3), self::str($s['unloading_zip'] ?? null, 20), self::str($s['unloading_city'] ?? null, 120),
                            self::int($s['seq_order'] ?? null), self::int($s['seq_loading'] ?? null), self::int($s['seq_unloading'] ?? null)];
                    }
                    foreach ($orders[$oid]['parts']['prices'] as $p) {
                        $prices[] = [$oid, strtoupper((string)$p['category_id']), self::str($p['category_title'] ?? null, 190), (float)$p['amount_eur'], (int)$p['position_count']];
                    }
                    foreach ($orders[$oid]['parts']['documents'] as $d) {
                        $documents[] = [$oid, strtoupper((string)$d['document_id']), (string)$d['document_no'], (int)$d['document_type'], self::date($d['document_date'] ?? null), (float)$d['amount_eur']];
                    }
                }
                $this->insertRows('translogica_order_sendings', ['sending_id', 'order_id', 'sending_type', 'parent_sending_id', 'tour_id', 'cost_eur', 'price_eur', 'km_toll', 'km_free', 'weight_kg',
                    'quantity', 'unit', 'loading_meter', 'loading_country', 'loading_zip', 'loading_city', 'unloading_country', 'unloading_zip', 'unloading_city', 'seq_order', 'seq_loading', 'seq_unloading'], $sendings);
                $this->insertRows('translogica_order_prices', ['order_id', 'category_id', 'category_title', 'amount_eur', 'position_count'], $prices);
                $this->insertRows('translogica_order_documents', ['order_id', 'document_id', 'document_no', 'document_type', 'document_date', 'amount_eur'], $documents);
            }
            $orderRows = [];
            foreach ($orders as $oid => $o) {
                $r = $o['row'];
                $company = strtoupper((string)$r['cfg_company_id']);
                $orderRows[] = [$oid, (string)$r['order_no'], $company, $tenants[$company] ?? null, self::guid($r['customer_address_id'] ?? null), self::str($r['customer_no'] ?? null, 40),
                    self::str($r['customer_name'] ?? null, 255), self::guid($r['billing_address_id'] ?? null), self::str($r['billing_customer_no'] ?? null, 40), self::dt($r['order_date'] ?? null),
                    self::dt($r['first_loading_at'] ?? null), (int)$r['is_canceled'], (int)$r['is_cleared'], (float)$r['order_value_eur'], self::str($r['team'] ?? null, 190),
                    self::str($r['dispatcher'] ?? null, 190), self::dt($r['tl_updated_at'] ?? null), $o['hash'], $runId, $now];
            }
            $this->insertRows('translogica_orders', ['order_id', 'order_no', 'cfg_company_id', 'tenant_id', 'customer_address_id', 'customer_no', 'customer_name', 'billing_address_id',
                'billing_customer_no', 'order_date', 'first_loading_at', 'is_canceled', 'is_cleared', 'order_value_eur', 'team', 'dispatcher', 'tl_updated_at', 'content_hash', 'seen_run_id', 'synced_at'],
                $orderRows, ['order_no', 'cfg_company_id', 'tenant_id', 'customer_address_id', 'customer_no', 'customer_name', 'billing_address_id', 'billing_customer_no', 'order_date',
                'first_loading_at', 'is_canceled', 'is_cleared', 'order_value_eur', 'team', 'dispatcher', 'tl_updated_at', 'content_hash', 'seen_run_id', 'synced_at'], ['removed_at']);
            $tourRows = [];
            foreach ($data['tours'] as $t) {
                $tourRows[strtoupper((string)$t['tour_id'])] = [strtoupper((string)$t['tour_id']), self::str($t['tour_no'] ?? null, 30), self::guid($t['cfg_company_id'] ?? null),
                    (int)$t['km_full'], (int)$t['km_empty'], (int)$t['km_total'], (int)$t['sending_count'], (int)$t['sending_km'], $now];
            }
            $this->insertRows('translogica_order_tours', ['tour_id', 'tour_no', 'cfg_company_id', 'km_full', 'km_empty', 'km_total', 'sending_count', 'sending_km', 'synced_at'],
                array_values($tourRows), ['tour_no', 'cfg_company_id', 'km_full', 'km_empty', 'km_total', 'sending_count', 'sending_km', 'synced_at']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        $this->bump($runId, ['read_count' => count($orders), 'changed_count' => count($changed), 'unchanged_count' => count($orders) - count($changed)]);

        // Ableiten: geänderte Aufträge und Aufträge, die eine der gelesenen Touren teilen (Tour-km anteilig).
        $derive = array_flip($changed);
        $tourIds = array_keys($tourRows);
        foreach (array_chunk($tourIds, 500) as $chunk) {
            $stmt = $this->pdo->prepare('SELECT DISTINCT order_id FROM translogica_order_sendings WHERE tour_id IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $derive[(string)$oid] = true;
            }
        }
        $this->derive(array_keys($derive), $runId);
    }

    /**
     * Umsatzbuchungen aus den gespeicherten Rohdaten (neu) berechnen.
     * @param list<string> $orderIds
     */
    public function derive(array $orderIds, int $runId): void
    {
        foreach (array_chunk(array_values(array_unique($orderIds)), self::DERIVE_PAGE) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->pdo->prepare("SELECT * FROM translogica_orders WHERE order_id IN ($in)");
            $stmt->execute($chunk);
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $parts = [];
            foreach (['translogica_order_sendings' => 'sendings', 'translogica_order_prices' => 'prices', 'translogica_order_documents' => 'documents'] as $table => $key) {
                $stmt = $this->pdo->prepare("SELECT * FROM $table WHERE order_id IN ($in)");
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $parts[(string)$row['order_id']][$key][] = $row;
                }
            }
            $tourIds = [];
            foreach ($parts as $p) {
                foreach ($p['sendings'] ?? [] as $s) {
                    if (!empty($s['tour_id'])) {
                        $tourIds[(string)$s['tour_id']] = true;
                    }
                }
            }
            $tours = [];
            foreach (array_chunk(array_keys($tourIds), 1000) as $tchunk) {
                $stmt = $this->pdo->prepare('SELECT * FROM translogica_order_tours WHERE tour_id IN ('.implode(',', array_fill(0, count($tchunk), '?')).')');
                $stmt->execute($tchunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                    $tours[(string)$t['tour_id']] = $t;
                }
            }
            $mappings = $this->mappings(array_values(array_unique(array_filter(array_map(static fn(array $o): string => (string)($o['customer_address_id'] ?? ''), $orders)))));

            $facts = []; $remove = []; $unmatched = 0;
            $importFileId = null;
            foreach ($orders as $o) {
                $oid = (string)$o['order_id'];
                $p = $parts[$oid] ?? [];
                $r = TranslogicaRevenueRules::derive($o, $p['sendings'] ?? [], $tours, $p['prices'] ?? [], $p['documents'] ?? []);
                if (!$r['counts'] || $o['removed_at'] !== null || $o['tenant_id'] === null) {
                    $remove[] = (string)$o['order_no'];
                    continue;
                }
                $map = $this->pickMapping($mappings[strtoupper((string)$o['customer_address_id'])] ?? [], (int)$o['tenant_id']);
                if ($map === null) {
                    $unmatched++;
                }
                $importFileId ??= $this->importFile($runId);
                $raw = json_encode($r['raw'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                $week = $r['service_date'] !== null ? (int)(new DateTimeImmutable((string)$r['service_date']))->format('W') : null;
                $values = [(int)$o['tenant_id'], 'translogica', (string)$o['order_no'], (string)($o['customer_address_id'] ?? ''), $o['customer_no'], $o['customer_name'], $o['team'], $o['dispatcher'],
                    $r['period_month'], $r['service_date'], $week, 'EUR', $r['revenue'], $r['costs'], $r['contribution_margin'], null, $r['contribution_margin'],
                    $map['id'] ?? null, $map['customer_id'] ?? null, $map['customer_address_id'] ?? null, $importFileId, $o['tl_updated_at']];
                $hash = hash('sha256', json_encode([$values, $raw]) ?: '');
                $facts[] = array_merge($values, [$hash, null, $raw, $this->now(), $this->now()]);
            }
            if ($remove !== []) {
                $this->pdo->prepare("DELETE FROM revenue_facts WHERE source = 'translogica' AND external_revenue_id IN (".implode(',', array_fill(0, count($remove), '?')).')')->execute($remove);
            }
            $this->insertRows('revenue_facts', ['tenant_id', 'source', 'external_revenue_id', 'external_address_id', 'source_customer_number', 'source_customer_name', 'source_team',
                'source_dispatcher', 'period_month', 'service_date', 'calendar_week', 'currency_code', 'revenue', 'costs', 'contribution_margin', 'contribution_margin_percent_imported',
                'contribution_margin_calculated', 'customer_external_id', 'customer_id', 'customer_address_id', 'import_file_id', 'source_updated_at', 'row_hash', 'quality_flags_json',
                'raw_json', 'created_at', 'updated_at'], $facts, ['tenant_id', 'external_address_id', 'source_customer_number', 'source_customer_name', 'source_team', 'source_dispatcher',
                'period_month', 'service_date', 'calendar_week', 'currency_code', 'revenue', 'costs', 'contribution_margin', 'contribution_margin_percent_imported',
                'contribution_margin_calculated', 'customer_external_id', 'customer_id', 'customer_address_id', 'import_file_id', 'source_updated_at', 'row_hash', 'quality_flags_json',
                'raw_json', 'updated_at']);
            $this->pdo->prepare("UPDATE translogica_orders SET derived_at = ? WHERE order_id IN ($in)")->execute(array_merge([$this->now()], $chunk));
            $this->bump($runId, ['derived_count' => count($facts), 'unmatched_count' => $unmatched, 'removed_count' => 0]);
        }
    }

    /**
     * Aufträge, die ein Voll- oder Erstlauf nicht mehr gelesen hat, als entfernt markieren und ihre Buchungen löschen.
     * Maßgeblich ist synced_at vor Laufbeginn (auch zwischendurch ausgeführte Einzelläufe setzen synced_at).
     */
    private function markRemoved(int $runId): void
    {
        $started = (string)($this->run($runId)['started_at'] ?? '');
        if ($started === '') {
            return;
        }
        $stmt = $this->pdo->prepare('SELECT order_id, order_no FROM translogica_orders WHERE removed_at IS NULL AND synced_at < ?');
        $stmt->execute([$started]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map(static fn(array $r): string => (string)$r['order_id'], $rows);
        foreach (array_chunk($rows, 1000) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $this->pdo->prepare("UPDATE translogica_orders SET removed_at = ? WHERE order_id IN ($in)")->execute(array_merge([$this->now()], array_column($chunk, 'order_id')));
            $this->pdo->prepare("DELETE FROM revenue_facts WHERE source = 'translogica' AND external_revenue_id IN ($in)")->execute(array_column($chunk, 'order_no'));
        }
        if ($ids !== []) {
            $this->bump($runId, ['removed_count' => count($ids)]);
        }
    }

    /** @param list<string> $addressIds @return array<string,list<array<string,mixed>>> */
    private function mappings(array $addressIds): array
    {
        $result = [];
        foreach (array_chunk($addressIds, 1000) as $chunk) {
            $stmt = $this->pdo->prepare("SELECT id, tenant_id, customer_id, customer_address_id, UPPER(external_address_id) AS address_id FROM customer_external_ids
                WHERE source = 'translogica' AND is_active = 1 AND external_address_id IN (".implode(',', array_fill(0, count($chunk), '?')).') ORDER BY id');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[(string)$row['address_id']][] = $row;
            }
            // Adresspool (Konzept _docs/adresspool-konzept.md, 21.11.2026): zugeordnete Systemadressen gelten, wenn keine
            // TL-Verknüpfung des Mandanten besteht (pickMapping prüft die Verknüpfungen zuerst).
            if ($this->poolReady()) {
                $stmt = $this->pdo->prepare("SELECT NULL AS id, tenant_id, customer_id, customer_address_id, UPPER(source_address_id) AS address_id, 1 AS pool FROM customer_source_addresses
                    WHERE source = 'translogica' AND customer_id IS NOT NULL AND source_address_id IN (".implode(',', array_fill(0, count($chunk), '?')).') ORDER BY id');
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $result[(string)$row['address_id']][] = $row;
                }
            }
        }
        return $result;
    }

    private function poolReady(): bool
    {
        return $this->poolReady ??= DatabaseSchema::tableExists($this->pdo, 'customer_source_addresses');
    }

    /** Zuordnung desselben Mandanten bevorzugt, sonst eine Zuordnung ohne Mandant. */
    private function pickMapping(array $rows, int $tenantId): ?array
    {
        $links = array_values(array_filter($rows, static fn(array $row): bool => empty($row['pool'])));
        foreach ($links as $row) {
            if ($row['tenant_id'] !== null && (int)$row['tenant_id'] === $tenantId) {
                return $row;
            }
        }
        foreach ($links as $row) {
            if ($row['tenant_id'] === null) {
                return $row;
            }
        }
        // Danach die Systemadresse desselben Mandanten aus dem Adresspool.
        foreach ($rows as $row) {
            if (!empty($row['pool']) && (int)$row['tenant_id'] === $tenantId) {
                unset($row['pool']);
                return $row;
            }
        }
        return null;
    }

    /** @return array<string,int> cfg_company_id => tenant_id */
    private function tenants(): array
    {
        if ($this->tenants === null) {
            $this->tenants = [];
            foreach ($this->pdo->query('SELECT UPPER(cfg_company_id) AS c, tenant_id FROM translogica_company_tenants')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $this->tenants[(string)$row['c']] = (int)$row['tenant_id'];
            }
        }
        return $this->tenants;
    }

    /** Je Lauf ein Eintrag in revenue_import_files (Herkunft jeder Buchung, Pflichtfeld import_file_id). */
    private function importFile(int $runId): int
    {
        $run = $this->run($runId);
        if (!empty($run['import_file_id'])) {
            return (int)$run['import_file_id'];
        }
        $now = $this->now();
        $this->pdo->prepare("INSERT INTO revenue_import_files (profile_id, profile_version, detected_source, original_filename, file_size, sha256, status, started_at, created_at, updated_at)
            VALUES (NULL, NULL, 'translogica', ?, 0, ?, 'imported', ?, ?, ?)")
            ->execute(['Translogica-Abgleich #'.$runId.' ('.(self::TYPES[(string)$run['run_type']] ?? $run['run_type']).')', $sha = hash('sha256', 'translogica-revenue-run-'.$runId), $now, $now, $now]);
        // revenue_import_files ist vom Änderungsprotokoll ausgenommen; Kennung eindeutig über den Hash lesen.
        $stmt = $this->pdo->prepare('SELECT id FROM revenue_import_files WHERE sha256 = ?');
        $stmt->execute([$sha]);
        $fileId = (int)$stmt->fetchColumn();
        $this->update($runId, ['import_file_id' => $fileId]);
        return $fileId;
    }

    private function finish(int $runId): void
    {
        $now = $this->now();
        $this->update($runId, ['status' => 'done', 'finished_at' => $now, 'phase' => null]);
        $run = $this->run($runId);
        if (!empty($run['import_file_id'])) {
            $this->pdo->prepare('UPDATE revenue_import_files SET total_rows = ?, updated_rows = ?, unchanged_rows = ?, unmatched_rows = ?, finished_at = ?, updated_at = ? WHERE id = ?')
                ->execute([(int)$run['derived_count'], (int)$run['changed_count'], (int)$run['unchanged_count'], (int)$run['unmatched_count'], $now, $now, (int)$run['import_file_id']]);
        }
    }

    /**
     * Mehrzeiliges INSERT, optional mit Aktualisierung bei vorhandenem Schlüssel.
     * @param list<string> $columns
     * @param list<list<mixed>> $rows
     * @param list<string> $update Spalten, die bei vorhandenem Schlüssel übernommen werden
     * @param list<string> $setNull Spalten, die bei vorhandenem Schlüssel geleert werden
     */
    private function insertRows(string $table, array $columns, array $rows, array $update = [], array $setNull = []): void
    {
        if ($rows === []) {
            return;
        }
        $width = count($columns);
        foreach (array_chunk($rows, max(1, intdiv(5000, $width))) as $chunk) {
            $sql = 'INSERT INTO '.$table.' ('.implode(',', $columns).') VALUES '.implode(',', array_fill(0, count($chunk), '('.implode(',', array_fill(0, $width, '?')).')'));
            $set = array_map(static fn(string $col): string => "$col = VALUES($col)", $update);
            foreach ($setNull as $col) {
                $set[] = "$col = NULL";
            }
            if ($set !== []) {
                $sql .= ' ON DUPLICATE KEY UPDATE '.implode(', ', $set);
            }
            $params = [];
            foreach ($chunk as $row) {
                foreach ($row as $value) {
                    $params[] = $value;
                }
            }
            $this->pdo->prepare($sql)->execute($params);
        }
    }

    /** @param array<string,int> $counts */
    private function bump(int $runId, array $counts): void
    {
        $set = [];
        $params = [];
        foreach ($counts as $col => $value) {
            $set[] = "$col = $col + ?";
            $params[] = $value;
        }
        $params[] = $runId;
        $this->pdo->prepare('UPDATE translogica_revenue_runs SET '.implode(', ', $set).' WHERE id = ?')->execute($params);
    }

    /** @param array<string,mixed> $fields */
    private function update(int $id, array $fields): void
    {
        $set = [];
        $params = [];
        foreach ($fields as $col => $value) {
            $set[] = "$col = ?";
            $params[] = $value;
        }
        $params[] = $id;
        $this->pdo->prepare('UPDATE translogica_revenue_runs SET '.implode(', ', $set).' WHERE id = ?')->execute($params);
    }

    private function withoutAudit(callable $callback): mixed
    {
        return method_exists($this->pdo, 'withoutAudit') ? $this->pdo->withoutAudit(static fn() => $callback()) : $callback();
    }

    private function insertId(string $table): int
    {
        $id = method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable($table) : false;
        return (int)($id !== false ? $id : $this->pdo->lastInsertId());
    }

    private function now(): string
    {
        return ($this->clock ?? new DateTimeImmutable('now', new DateTimeZone(self::TZ)))->format('Y-m-d H:i:s');
    }

    private static function guid(mixed $value): ?string
    {
        $value = strtoupper(trim((string)$value));
        return $value === '' ? null : substr($value, 0, 36);
    }

    private static function str(mixed $value, int $max): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function int(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int)$value;
    }

    private static function dt(mixed $value): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : substr($value, 0, 19);
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : substr($value, 0, 10);
    }
}
