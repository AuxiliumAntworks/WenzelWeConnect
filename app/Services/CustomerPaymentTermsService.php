<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class CustomerPaymentTermsService
{
    /** Keep legacy day values/free text and old open forms compatible with the existing storage. */
    public static function invoiceCycleFromInput(array $input): string
    {
        $mode = $input['invoice_cycle_mode'] ?? 'period';
        if (!in_array($mode, ['order', 'period'], true)) {
            throw new RuntimeException('Bitte einen gültigen Fakturenlauf auswählen.');
        }
        if ($mode === 'order') { return 'pro Auftrag'; }
        if (!is_string($input['invoice_cycle'] ?? '')) {
            throw new RuntimeException('Bitte einen gültigen Zeitraum eingeben.');
        }
        $value = trim($input['invoice_cycle'] ?? '');
        if (mb_strlen($value) > 120) {
            throw new RuntimeException('Fakturenlauf darf höchstens 120 Zeichen enthalten.');
        }
        return $value;
    }

    /** Stellt die frei staffelbaren Skontostufen je Unternehmen bereit. */
    public static function ensureSchema(PDO $pdo): void {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) { return; }
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_payment_discount_tiers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        customer_id INT UNSIGNED NOT NULL,
        sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 10,
        days INT UNSIGNED NOT NULL,
        discount_percent DECIMAL(5,2) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_customer_payment_discount_sort (customer_id, sort_order),
        INDEX idx_customer_payment_discount_customer (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** @return list<array{days:int,discount_percent:float}> */
    public static function discountTiers(PDO $pdo, int $customerId): array {
        $paymentStore=new \App\Tenancy\TenantCustomerPaymentTerms($pdo);
        if ($paymentStore->enabled()) {
            $tenant=\App\Tenancy\TenantCustomerRelation::context($pdo)['tenant']??$paymentStore->legacyTenant();
            return $paymentStore->read($tenant,$customerId)['tiers'];
        }
        $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
        if($context!==null)return (new \App\Tenancy\TenantCustomerRelation($pdo))->tiers($context['tenant'],$customerId);
        if ($customerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_payment_discount_tiers')) { return []; }
        $stmt = $pdo->prepare('SELECT days, discount_percent FROM customer_payment_discount_tiers WHERE customer_id=:customer_id ORDER BY sort_order, days, id');
        $stmt->execute([':customer_id'=>$customerId]);
        return array_map(static fn(array $row): array => [
            'days'=>(int)$row['days'],
            'discount_percent'=>(float)$row['discount_percent'],
        ], $stmt->fetchAll() ?: []);
    }

    /**
     * @return list<array{days:int,discount_percent:float}>
     */
    public static function tiersFromInput(array $daysInput, array $percentInput, ?int $netDays): array {
        $tiers = [];
        $rowCount = max(count($daysInput), count($percentInput));
        if ($rowCount > 10) { throw new RuntimeException('Skonto: Es sind maximal 10 Stufen zulässig.'); }
        for ($i=0; $i<$rowCount; $i++) {
            $daysRaw = trim((string)($daysInput[$i] ?? ''));
            $percentRaw = trim((string)($percentInput[$i] ?? ''));
            if ($daysRaw === '' && $percentRaw === '') { continue; }
            if ($daysRaw === '' || $percentRaw === '') { throw new RuntimeException('Skonto: Jede Stufe benötigt Tage und Prozentsatz.'); }
            if (!preg_match('/^\d+$/', $daysRaw)) { throw new RuntimeException('Skonto: Die Frist muss eine ganze Anzahl von Tagen sein.'); }
            $days = (int)$daysRaw;
            $normalizedPercent = str_replace(',', '.', $percentRaw);
            if (!is_numeric($normalizedPercent)) { throw new RuntimeException('Skonto: Der Prozentsatz ist ungültig.'); }
            $percent = round((float)$normalizedPercent, 2);
            if ($days < 0 || $days > 3650) { throw new RuntimeException('Skonto: Die Frist muss zwischen 0 und 3650 Tagen liegen.'); }
            if ($percent <= 0 || $percent > 100) { throw new RuntimeException('Skonto: Der Prozentsatz muss größer als 0 und höchstens 100 sein.'); }
            if ($netDays !== null && $days >= $netDays) { throw new RuntimeException('Skonto: Jede Skontofrist muss vor dem Netto-Zahlungsziel liegen.'); }
            $tiers[] = ['days'=>$days, 'discount_percent'=>$percent];
        }
        usort($tiers, static fn(array $a, array $b): int => $a['days'] <=> $b['days']);
        $previousDays = null;
        $previousPercent = null;
        foreach ($tiers as $tier) {
            if ($previousDays !== null && $tier['days'] <= $previousDays) { throw new RuntimeException('Skonto: Jede Stufe benötigt eine eigene, aufsteigende Frist.'); }
            if ($previousPercent !== null && $tier['discount_percent'] >= $previousPercent) { throw new RuntimeException('Skonto: Der Prozentsatz muss mit jeder späteren Stufe sinken.'); }
            $previousDays = $tier['days'];
            $previousPercent = $tier['discount_percent'];
        }
        return $tiers;
    }

    /** @param list<array{days:int,discount_percent:float}> $tiers */
    public static function saveDiscountTiers(PDO $pdo, int $customerId, array $tiers): void {
        if ((new \App\Tenancy\TenantCustomerPaymentTerms($pdo))->enabled()) throw new RuntimeException('Globales Speichern von Skontostufen ist nach der Mandantenumstellung gesperrt.');
        $pdo->prepare('DELETE FROM customer_payment_discount_tiers WHERE customer_id=:customer_id')->execute([':customer_id'=>$customerId]);
        if (!$tiers) { return; }
        $stmt = $pdo->prepare('INSERT INTO customer_payment_discount_tiers (customer_id, sort_order, days, discount_percent, created_at, updated_at) VALUES (:customer_id,:sort_order,:days,:discount_percent,NOW(),NOW())');
        foreach ($tiers as $index=>$tier) {
            $stmt->execute([
                ':customer_id'=>$customerId,
                ':sort_order'=>($index + 1) * 10,
                ':days'=>(int)$tier['days'],
                ':discount_percent'=>number_format((float)$tier['discount_percent'], 2, '.', ''),
            ]);
        }
    }

    public static function percentDisplay(float $percent): string {
        return rtrim(rtrim(number_format($percent, 2, ',', ''), '0'), ',');
    }

    /** @param list<array{days:int,discount_percent:float}> $tiers */
    public static function display(?int $netDays, array $tiers): string {
        $parts = [];
        foreach ($tiers as $tier) {
            $parts[] = self::percentDisplay((float)$tier['discount_percent']).' % Skonto in '.(int)$tier['days'].' Tagen';
        }
        if ($netDays !== null) { $parts[] = 'netto '.$netDays.' Tage'; }
        return $parts ? implode(', ', $parts) : '—';
    }

    /** Legt die zentral wartbaren Vorbelegungen für neue Unternehmen an. */
    public static function ensureDefaults(PDO $pdo): void {
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'tenant_customer_defaults')) { return; }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_settings')) { return; }
        foreach ([
            ['customer_default_payment_terms_days', '30', 'Standard-Zahlungsziel in Tagen', 'Vorbelegung des Netto-Zahlungsziels bei neuen Unternehmen.'],
            ['customer_default_invoice_cycle_days', '30', 'Standard-Fakturenlauf in Tagen', 'Vorbelegung des Fakturenlaufs bei neuen Unternehmen.'],
        ] as [$key, $value, $label, $description]) {
            \App\Services\OfferSettingStore::ensure($pdo, $key, $value, 'number', $label, $description);
        }
    }

    public static function defaultDays(string $key, int $fallback = 30, ?int $tenant = null): int {
        $pdo = \App\Core\Database::pdo();
        if ($tenant !== null || \App\Core\DatabaseSchema::cachedTableExists($pdo, 'tenant_customer_defaults')) {
            $tenant ??= (new \App\Tenancy\TenantCustomerDefaults($pdo))->currentTenant();
            $values = (new \App\Tenancy\TenantCustomerDefaults($pdo))->load($tenant);
            return $values[$key] ?? $fallback;
        }
        $value = \App\Services\OfferSettingStore::get(\App\Core\Database::pdo(), $key, (string)$fallback);
        if (!preg_match('/^\d+$/', $value)) { return $fallback; }
        return max(0, min(3650, (int)$value));
    }
}
