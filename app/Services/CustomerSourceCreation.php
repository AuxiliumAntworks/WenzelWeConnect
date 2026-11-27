<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantCustomerPaymentTerms;
use App\Tenancy\TenantLegacyCustomerMirror;
use PDO;
use Throwable;

/**
 * Neuanlage von Unternehmen aus dem Adresspool (Paket 4a; Konzept _docs/adresspool-konzept.md).
 *
 * Entscheidungen: 2 (Hauptadresse ohne VIES-Adresse), 3/13/14 (unbekannte UID → anlegen, VIES = Hauptadresse, alle
 * anderen bleiben Systemadressen), 8 (Name: VIES-Registername bei gültiger UID, sonst Quelle), 19/P4-5 (ohne bzw. ungültige
 * UID → „Prüfung erforderlich“), 20 (Zahlungsziel/Skonto aus TL bei der Neuanlage), 22 (wartet auf VIES), 24 (keine
 * Ansprechpartner), P4-3 (Schalter, Startwert aus), P4-4 (ohne UID: ein Unternehmen je Quell-Kundennummer und Mandant).
 *
 * Gruppen: Pooladressen ohne Unternehmen mit assignment_source „new“ je UID; „no_uid“ je Quelle, Mandant und Kundennummer.
 * Je Unternehmen eine kurze Transaktion; je Aufruf höchstens LIMIT Unternehmen (Worker im Minutentakt).
 */
final class CustomerSourceCreation
{
    public const SETTING = 'customer_source_create_enabled';
    public const LIMIT = 25;
    public const SOURCE_LABEL = 'Adresspool';
    private const LOCK = 'wc_customer_source_creation';
    private const SOURCE_NAMES = ['translogica' => 'Translogica', 'shippingnet' => 'Shipping.net'];

    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::hasColumn($this->pdo, 'customers', 'source_review_reason')
            && DatabaseSchema::tableExists($this->pdo, 'customer_source_addresses');
    }

    public function enabled(): bool
    {
        if (!$this->ready()) return false;
        $s = $this->pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key = ? AND is_active = 1 LIMIT 1');
        $s->execute([self::SETTING]);
        return trim((string)$s->fetchColumn()) === '1';
    }

    /**
     * Worker: legt höchstens $limit Unternehmen an, wenn eingeschaltet. Ausgeschaltet werden nur fehlende UIDs in die
     * vorhandene, gedrosselte VIES-Warteschlange eingereiht (P4-3: Vorschau braucht die VIES-Ergebnisse); keine Anlage.
     */
    public function runIfEnabled(int $limit = self::LIMIT): array
    {
        if (!$this->ready()) return ['status' => 'idle', 'reason' => 'not_ready'];
        $enabled = $this->enabled();
        if ((int)$this->pdo->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) return ['status' => 'busy'];
        try {
            if (!$enabled) {
                $result = $this->process(0, false);
                return ['status' => 'idle', 'reason' => 'disabled', 'enqueued' => $result['enqueued'], 'waiting_vies' => $result['waiting_vies']];
            }
            return $this->process($limit, false);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
    }

    /**
     * Plan ohne Schreiben (Vorschau P4-3) bzw. Ausführung.
     *
     * @return array{status:string,created:int,waiting_vies:int,enqueued:int,skipped:int,failed:int,planned:list<array<string,mixed>>,errors:list<string>}
     */
    public function process(int $limit, bool $preview): array
    {
        $result = ['status' => 'idle', 'created' => 0, 'waiting_vies' => 0, 'enqueued' => 0, 'skipped' => 0, 'failed' => 0, 'planned' => [], 'errors' => []];
        if (!$this->ready()) return ['status' => 'not_ready'] + $result;
        $groups = $this->groups();
        if ($groups === []) return $result;
        $uids = array_values(array_filter(array_map(static fn(array $g): string => $g['uid'], $groups)));
        $vies = $this->vies($uids);
        $existing = $this->existingUids($uids);
        $missing = [];
        $done = 0;
        foreach ($groups as $group) {
            if ($group['uid'] !== '') {
                if (isset($existing[$group['uid']])) { $result['skipped']++; continue; } // Zuordnung beim nächsten Pool-Lauf
                if (!isset($vies[$group['uid']])) { $missing[] = $group['uid']; $result['waiting_vies']++; continue; }
            }
            if ($done >= $limit) continue;
            $plan = $this->plan($group, $group['uid'] !== '' ? $vies[$group['uid']] : null);
            $done++;
            if ($preview) { $result['planned'][] = $plan; continue; }
            try {
                $this->create($plan);
                $result['created']++;
            } catch (Throwable $e) {
                $result['failed']++;
                $result['errors'][] = mb_substr(($group['uid'] !== '' ? $group['uid'] : $group['key']).': '.$e->getMessage(), 0, 300);
            }
        }
        if (!$preview && $missing !== []) $result['enqueued'] = $this->enqueue($missing);
        $result['status'] = $preview ? 'preview' : ($result['created'] + $result['failed'] > 0 ? 'processed' : 'idle');
        return $result;
    }

    /** @return list<array{key:string,uid:string,rows:list<array<string,mixed>>}> */
    private function groups(): array
    {
        $rows = $this->pdo->query("SELECT * FROM customer_source_addresses
            WHERE customer_id IS NULL AND missing_since IS NULL AND assignment_source IN ('new', 'no_uid') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $groups = [];
        foreach ($rows as $row) {
            $uid = (string)$row['assignment_source'] === 'new' ? (string)$row['uid_key'] : '';
            if ($uid !== '') {
                $key = 'uid:'.$uid;
            } else {
                $number = trim((string)($row['source_customer_number'] ?? ''));
                $key = 'no:'.$row['source'].'|'.(int)$row['tenant_id'].'|'.($number !== '' ? $number : 'addr:'.$row['source_address_id']);
            }
            $groups[$key] ??= ['key' => $key, 'uid' => $uid, 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }
        return array_values($groups);
    }

    /**
     * Letzte erfolgreiche VIES-Prüfung je UID.
     *
     * @param list<string> $uids
     * @return array<string,array{valid:bool,name:string,address:string}>
     */
    private function vies(array $uids): array
    {
        $result = [];
        if ($uids === [] || !DatabaseSchema::tableExists($this->pdo, 'customer_vat_checks')) return $result;
        foreach (array_chunk(array_values(array_unique($uids)), 500) as $chunk) {
            $s = $this->pdo->prepare('SELECT v.uid_checked, v.is_valid, v.vies_name, v.vies_address FROM customer_vat_checks v
                JOIN (SELECT uid_checked, MAX(id) AS id FROM customer_vat_checks WHERE check_ok = 1 AND uid_checked IN ('.implode(',', array_fill(0, count($chunk), '?')).') GROUP BY uid_checked) m ON m.id = v.id');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[TranslogicaSyncComparison::uid((string)$row['uid_checked'])] = ['valid' => (int)$row['is_valid'] === 1,
                    'name' => self::text($row['vies_name'] ?? ''), 'address' => trim((string)($row['vies_address'] ?? ''))];
            }
        }
        return $result;
    }

    /** @param list<string> $uids @return array<string,true> */
    private function existingUids(array $uids): array
    {
        if ($uids === []) return [];
        $wanted = array_fill_keys($uids, true);
        $found = [];
        foreach ($this->pdo->query("SELECT uid_number FROM customers WHERE uid_number IS NOT NULL AND uid_number <> ''")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $key = TranslogicaSyncComparison::uid((string)$uid);
            if (isset($wanted[$key])) $found[$key] = true;
        }
        return $found;
    }

    /** UIDs ohne Ergebnis und noch nicht in der Warteschlange einreihen (vorhandene gedrosselte VIES-Warteschlange). */
    private function enqueue(array $uids): int
    {
        $queue = new TranslogicaViesQueue($this->pdo);
        if (!$queue->available()) return 0;
        $known = [];
        foreach (array_chunk(array_values(array_unique($uids)), 500) as $chunk) {
            $s = $this->pdo->prepare('SELECT uid FROM translogica_vies_queue WHERE uid IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
            $s->execute($chunk);
            foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $uid) $known[(string)$uid] = true;
        }
        $new = array_values(array_filter(array_unique($uids), static fn(string $u): bool => !isset($known[$u])));
        return $new === [] ? 0 : $queue->enqueue($new);
    }

    /**
     * @param array{key:string,uid:string,rows:list<array<string,mixed>>} $group
     * @param array{valid:bool,name:string,address:string}|null $vies
     * @return array<string,mixed>
     */
    public function plan(array $group, ?array $vies): array
    {
        $rows = $group['rows'];
        // Bezugsadresse (Entscheidung 2): meiste Rechnungen, dann FiBu-Adresse, dann Aufträge, dann TL vor SN.
        usort($rows, static fn(array $a, array $b): int => [-(int)$a['invoice_count'], -(int)$a['is_fibu_address'], -(int)$a['order_count'], $a['source'] === 'translogica' ? 0 : 1, (int)$a['id']]
            <=> [-(int)$b['invoice_count'], -(int)$b['is_fibu_address'], -(int)$b['order_count'], $b['source'] === 'translogica' ? 0 : 1, (int)$b['id']]);
        $best = $rows[0];
        $sourceAddress = ['street' => (string)($best['street'] ?? ''), 'zip' => (string)($best['zip'] ?? ''), 'city' => (string)($best['city'] ?? ''), 'country_code' => (string)($best['country_code'] ?? '')];
        $sourceName = self::text($best['name1'] ?? '');
        $main = $sourceAddress;
        $mainFrom = 'source';
        $review = '';
        $matchOpen = false;
        $name = $sourceName;
        if ($group['uid'] === '') {
            $review = 'Ohne UID angelegt';
        } elseif ($vies !== null && !$vies['valid']) {
            $review = 'UID laut VIES ungültig';
        } else {
            if ($vies !== null && $vies['name'] !== '' && $vies['name'] !== '---' && mb_strtolower($vies['name'], 'UTF-8') !== mb_strtolower($sourceName, 'UTF-8')) $name = $vies['name'];
            $parsed = $vies !== null && $vies['address'] !== '' ? TranslogicaViesMatch::parse($vies['address'], $group['uid']) : ['ok' => false];
            if ($parsed['ok']) {
                // Schreibweise: nur Groß-/Kleinschreibung anders → Quellwert bleibt (Regel 19.11.2026).
                $main = TranslogicaViesMatch::target($sourceAddress, $parsed['fields']);
                $mainFrom = 'vies';
            } else {
                $clear = (int)$best['invoice_count'] > 0 || (int)$best['is_fibu_address'] === 1 || count($rows) === 1;
                $matchOpen = !$clear;
            }
        }
        $allocation = (int)($best['allocation_type'] ?? 0);
        $payment = null;
        $paymentByTenant = [];
        foreach ($rows as $row) {
            if ($row['source'] !== 'translogica' || $row['payment_json'] === null || isset($paymentByTenant[(int)$row['tenant_id']])) continue;
            $p = TranslogicaSyncComparison::payment((array)json_decode((string)$row['payment_json'], true) + ['pay_title' => '', 'pay_immediately' => 0, 'pay_net_days' => 0,
                'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_end_of_month' => 0, 'pay_net_months' => 0, 'pay_days_after_month' => 0]);
            if ($p['review'] === '' && $p['title'] !== '') $paymentByTenant[(int)$row['tenant_id']] = $p;
        }
        $tenants = array_values(array_unique(array_map(static fn(array $r): int => (int)$r['tenant_id'], $rows)));
        sort($tenants);
        return [
            'key' => $group['key'], 'uid' => $group['uid'], 'uid_display' => $group['uid'] !== '' ? (string)($best['uid_number'] ?? $group['uid']) : '',
            'name' => $name !== '' ? $name : $sourceName, 'name_addition' => self::text($best['name2'] ?? ''), 'main' => $main, 'main_from' => $mainFrom,
            'review_reason' => $review, 'match_open' => $matchOpen, 'customer_type' => $allocation === 2 ? 'private_person' : ($allocation === 1 ? 'intercompany' : 'company'),
            'match_code' => (string)($best['match_code'] ?? ''), 'tenants' => $tenants, 'payment' => $paymentByTenant,
            'pool_ids' => array_map(static fn(array $r): int => (int)$r['id'], $rows), 'main_pool_id' => (int)$best['id'],
            'sources' => array_values(array_unique(array_map(static fn(array $r): string => self::SOURCE_NAMES[$r['source']] ?? (string)$r['source'], $rows))),
            'numbers' => array_values(array_unique(array_filter(array_map(static fn(array $r): string => trim((string)($r['source_customer_number'] ?? '')), $rows)))),
            'invoice_count' => array_sum(array_map(static fn(array $r): int => (int)$r['invoice_count'], $rows)),
        ];
    }

    /** Legt das Unternehmen in einer Transaktion an und ordnet die Pooladressen zu. */
    private function create(array $plan): int
    {
        $this->pdo->beginTransaction();
        try {
            // Frisch prüfen: Pooladressen weiterhin offen, UID inzwischen nicht angelegt.
            $in = implode(',', array_fill(0, count($plan['pool_ids']), '?'));
            $s = $this->pdo->prepare("SELECT id FROM customer_source_addresses WHERE id IN ($in) AND customer_id IS NULL AND missing_since IS NULL FOR UPDATE");
            $s->execute($plan['pool_ids']);
            $open = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
            if ($open === []) throw new \RuntimeException('Pooladressen inzwischen zugeordnet.');
            if ($plan['uid'] !== '' && isset($this->existingUids([$plan['uid']])[$plan['uid']])) throw new \RuntimeException('UID inzwischen in WeConnect vorhanden.');

            $cols = DatabaseSchema::columns($this->pdo, 'customers');
            $now = date('Y-m-d H:i:s');
            $number = CustomerNumberService::reserveUnique($this->pdo);
            $data = array_intersect_key([
                'main_customer_number' => $number,
                'name' => $plan['name'],
                'legal_name' => $plan['name'],
                'name_addition' => $plan['name_addition'] !== '' ? $plan['name_addition'] : null,
                'street' => self::nullable($plan['main']['street']),
                'zip' => self::nullable($plan['main']['zip']),
                'city' => self::nullable($plan['main']['city']),
                'country_code' => strtoupper((string)$plan['main']['country_code']) ?: 'AT',
                'uid_number' => $plan['uid_display'] !== '' ? $plan['uid_display'] : null,
                'uid_absence_reason' => $plan['uid'] === '' && $plan['customer_type'] === 'private_person' ? 'private_person' : null,
                'customer_type_code' => $plan['customer_type'],
                'status' => 'active',
                'source' => 'import',
                'tl_match_code' => self::nullable($plan['match_code']),
                'source_review_reason' => $plan['review_reason'] !== '' ? $plan['review_reason'] : null,
                'source_match_open' => $plan['match_open'] ? 1 : 0,
                'source_created_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], $cols);
            if (trim((string)$data['name']) === '') throw new \RuntimeException('Name fehlt.');
            $this->pdo->prepare('INSERT INTO customers ('.implode(', ', array_keys($data)).') VALUES ('.implode(', ', array_fill(0, count($data), '?')).')')->execute(array_values($data));
            $id = (int)(method_exists($this->pdo, 'lastInsertIdForTable') ? $this->pdo->lastInsertIdForTable('customers') : $this->pdo->lastInsertId());
            $id = CustomerNumberService::resolveCreated($this->pdo, $id, $number, (string)$data['name']);
            if ($id <= 0) throw new \RuntimeException('Neue Unternehmens-ID nicht ermittelbar.');
            CustomerMasterAudit::created($this->pdo, 'customer', $id, $id, null);

            // Mandantenbeziehungen: Bestandsmandant wie beim Anlegen im Formular, dazu jeder Quellmandant; Zahlung aus TL (Nr. 20).
            TenantLegacyCustomerMirror::sync($this->pdo, [$id]);
            foreach ($plan['tenants'] as $tenant) {
                $this->pdo->prepare('INSERT IGNORE INTO customer_tenant_relations (tenant_id, customer_id, revision, created_at, updated_at) VALUES (?, ?, 0, NOW(), NOW())')->execute([$tenant, $id]);
                $payment = $plan['payment'][$tenant] ?? null;
                if ($payment !== null) $this->payment($tenant, $id, $payment);
            }

            $note = 'Unternehmen aus dem Adresspool angelegt ('.date('d.m.Y').')';
            $this->pdo->prepare("UPDATE customer_source_addresses SET customer_id = ?, assignment_source = 'created', assignment_note = ?, updated_at = ? WHERE id IN ($in) AND customer_id IS NULL")
                ->execute([$id, $note, $now, ...$plan['pool_ids']]);
            // Bezugsadresse ohne VIES-Adresse ist die Hauptadresse: direkt verknüpfen (UID-Abgleich verknüpft VIES-Fälle im Pool-Lauf).
            if ($plan['main_from'] === 'source' && DatabaseSchema::hasColumn($this->pdo, 'customer_source_addresses', 'link_target')) {
                $this->pdo->prepare("UPDATE customer_source_addresses SET link_target = 'main', customer_address_id = NULL, link_source = 'auto', linked_hash = content_hash, linked_at = ? WHERE id = ? AND link_target IS NULL")
                    ->execute([$now, $plan['main_pool_id']]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        \App\Core\Audit::log('customer.created', null, 'customer', (string)$id, ['name' => $plan['name'], 'main_customer_number' => $number, 'source' => self::SOURCE_LABEL,
            'uid' => $plan['uid_display'], 'review' => $plan['review_reason'], 'pool_ids' => $plan['pool_ids']]);
        return $id;
    }

    /** Zahlungsziel/Skonto je Mandant ohne Benutzerkontext (Systemanlage), Protokoll in customer_tenant_audit mit Akteur 0. */
    private function payment(int $tenant, int $customerId, array $payment): void
    {
        $terms = new TenantCustomerPaymentTerms($this->pdo);
        if (!$terms->enabled()) return;
        $before = $terms->read($tenant, $customerId);
        $tiers = CustomerPaymentTermsService::tiersFromInput(array_column($payment['tiers'], 'days'), array_map(static fn(array $t): float => (float)str_replace(',', '.', (string)$t['percent']), $payment['tiers']), (int)$payment['days']);
        $this->pdo->prepare('UPDATE customer_tenant_relations SET payment_terms_days = ?, revision = revision + 1, updated_at = NOW() WHERE tenant_id = ? AND customer_id = ?')
            ->execute([(int)$payment['days'], $tenant, $customerId]);
        $terms->replaceTiers($tenant, $customerId, $tiers);
        $this->pdo->prepare('INSERT INTO customer_tenant_audit (tenant_id, customer_id, actor_id, before_values, after_values) VALUES (?, ?, 0, ?, ?)')
            ->execute([$tenant, $customerId, json_encode(['payment_terms' => $before, 'source' => self::SOURCE_LABEL], JSON_THROW_ON_ERROR),
                json_encode(['payment_terms' => $terms->read($tenant, $customerId), 'source' => self::SOURCE_LABEL], JSON_THROW_ON_ERROR)]);
    }

    private static function text(mixed $value): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', (string)$value));
    }

    private static function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}
