<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferPaymentTermsService
{
    public static function blockCode(): string {
        return 'logistics.payment_terms';
    }

    public static function isPaymentTermsBlock(array $block): bool {
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        return $code === self::blockCode();
    }

    public static function isOfferTermsBlock(array $block, ?OfferStructureLayout $layout = null): bool {
        if (self::isPaymentTermsBlock($block) || OfferBlockEditorRegistry::kind($block) === 'acceptance_signature') { return false; }
        $code = mb_strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')), 'UTF-8');
        if ($code === 'terms.conditions') { return true; }
        if (\App\Services\OfferValidationService::isDailyTermsBlock($block, $layout)) { return true; }
        if (($layout !== null ? $layout->area($block) : \App\Services\OfferStructureService::area($block)) === 'terms') { return true; }
        $name = mb_strtolower(trim((string)(($block['library_name'] ?? $block['name'] ?? '').' '.($block['title'] ?? ''))), 'UTF-8');
        return (str_contains($name, 'offert') || str_contains($name, 'übernahmebeding') || str_contains($name, 'uebernahmebeding'))
            && str_contains($name, 'beding');
    }

    public static function usesTermsPdfTypography(array $block, ?OfferStructureLayout $layout = null): bool {
        return self::isOfferTermsBlock($block, $layout);
    }

    /** Kanonischer Inhalt des Systembausteins; die Werte werden erst bei der Ausgabe aufgelöst. */
    public static function contentTemplate(): string {
        return '{offer.payment_terms_content}';
    }

    public static function customerPaymentTermsVariable(): string {
        return '{offer.customer_payment_terms}';
    }

    /**
     * Zahlungsbedingungen werden innerhalb des jeweils verwendeten
     * Offert-/Übernahmebedingungen-Bausteins ausgegeben. Ist die Variable in einem
     * zentral gepflegten Bedingungstext noch nicht enthalten, wird sie für die
     * PDF-Ausgabe automatisch als letzter Absatz ergänzt.
     */
    public static function contentWithCustomerPaymentTerms(string $content, array $block, ?OfferStructureLayout $layout = null): string {
        if (!self::isOfferTermsBlock($block, $layout)) { return $content; }

        foreach ([self::customerPaymentTermsVariable(), self::contentTemplate()] as $variable) {
            $key = trim($variable, '{}');
            if ($key !== '' && str_contains($content, $key)) { return $content; }
        }

        $variable = self::customerPaymentTermsVariable();
        if (function_exists('editorjs_is_json') && editorjs_is_json($content)) {
            $data = json_decode($content, true);
            if (is_array($data) && isset($data['blocks']) && is_array($data['blocks'])) {
                $data['blocks'][] = ['type'=>'paragraph', 'data'=>['text'=>$variable]];
                $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if (is_string($encoded) && $encoded !== '') { return $encoded; }
            }
        }

        return trim($content).($content !== '' ? "\n\n" : '').$variable;
    }

    /**
     * Ermittelt die aktuell gültigen Zahlungsbedingungen eines Angebots.
     * Kundenwerte haben Vorrang; nur vollständig fehlende Werte fallen auf die
     * zentral wartbaren Standardtage zurück.
     */
    public static function snapshot(PDO $pdo, int $offerId): array {
        $paymentStore=new \App\Tenancy\TenantCustomerPaymentTerms($pdo);
        if ($paymentStore->enabled()) {
            $q=$pdo->prepare('SELECT tenant_id,customer_id FROM offers WHERE id=?'); $q->execute([$offerId]);
            $offer=$q->fetch(PDO::FETCH_ASSOC);
            if (!$offer || (int)$offer['tenant_id']<1 || (int)$offer['customer_id']<1) throw new \DomainException('Ungültiger Angebotsbezug für Zahlungsbedingungen.');
            $profile=$paymentStore->read((int)$offer['tenant_id'],(int)$offer['customer_id']);
            $defaults=(new \App\Tenancy\TenantCustomerDefaults($pdo))->load((int)$offer['tenant_id']);
            return self::formatSnapshot($profile['payment_terms_days'],trim($profile['invoice_cycle']),$profile['tiers'],$defaults['customer_default_payment_terms_days'],$defaults['customer_default_invoice_cycle_days'],OfferContactRoleService::isPureDailyPriceOffer($pdo,$offerId));
        }
        // Prepared canonical tables must not be mistaken for an adopted customer stand.
        if (\App\Core\DatabaseSchema::tableExists($pdo,'tenant_customer_payment_rollout')) throw new \DomainException('Mandantenzahlungsbedingungen sind noch nicht aktiviert.');
        $tenant = null;
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'tenant_customer_defaults') && $offerId > 0 && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offers', 'tenant_id')) {
            $s = $pdo->prepare('SELECT tenant_id FROM offers WHERE id=?');
            $s->execute([$offerId]);
            $tenant = (int)$s->fetchColumn();
            if ($tenant < 1) throw new \DomainException('Angebot hat keinen gültigen Mandanten für Zahlungsbedingungen.');
        }
        $defaultNetDays = \App\Services\CustomerPaymentTermsService::defaultDays('customer_default_payment_terms_days', 30, $tenant);
        $defaultInvoiceCycleDays = \App\Services\CustomerPaymentTermsService::defaultDays('customer_default_invoice_cycle_days', 30, $tenant);
        $customerId = 0;
        $customerNetDays = null;
        $customerInvoiceCycle = '';
        $tiers = [];

        if ($offerId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) {
            $paymentSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'payment_terms_days') ? 'c.payment_terms_days' : 'NULL';
            $invoiceSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'invoice_cycle') ? 'c.invoice_cycle' : 'NULL';
            $stmt = $pdo->prepare('SELECT o.customer_id, '.$paymentSelect.' AS payment_terms_days, '.$invoiceSelect.' AS invoice_cycle FROM offers o LEFT JOIN customers c ON c.id=o.customer_id WHERE o.id=:offer_id LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId]);
            $row = $stmt->fetch() ?: [];
            $customerId = (int)($row['customer_id'] ?? 0);
            if ($tenant !== null) {
                $row = (new \App\Tenancy\TenantCustomerRelation($pdo))->row($tenant, $customerId) ?? [];
            }
            if (($row['payment_terms_days'] ?? null) !== null && trim((string)$row['payment_terms_days']) !== '') {
                $customerNetDays = max(0, min(3650, (int)$row['payment_terms_days']));
            }
            $customerInvoiceCycle = trim((string)($row['invoice_cycle'] ?? ''));
        }

        if ($customerId > 0) {
            try { $tiers = $tenant !== null
                ? (new \App\Tenancy\TenantCustomerRelation($pdo))->tiers($tenant, $customerId)
                : \App\Services\CustomerPaymentTermsService::discountTiers($pdo, $customerId); }
            catch (Throwable $e) { error_log('Offer payment discount tiers snapshot failed: '.$e->getMessage()); }
        }

        $isDailyPrice = $offerId > 0 && method_exists(\App\Services\OfferContactRoleService::class, 'isPureDailyPriceOffer')
            ? \App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)
            : false;

        return self::formatSnapshot($customerNetDays, $customerInvoiceCycle, $tiers, $defaultNetDays, $defaultInvoiceCycleDays, $isDailyPrice);
    }

    /** Pure presentation shared by the existing resolver and an authorized captured tenant stand. */
    public static function formatSnapshot(?int $customerNetDays, string $customerInvoiceCycle, array $tiers, int $defaultNetDays, int $defaultInvoiceCycleDays, bool $isDailyPrice): array {
        $hasCustomerPaymentTerms = $customerNetDays !== null || $tiers !== [];
        $netDays = $hasCustomerPaymentTerms ? $customerNetDays : $defaultNetDays;
        $paymentTermsText = \App\Services\CustomerPaymentTermsService::display($netDays, $tiers);
        $invoiceCycleRaw = $customerInvoiceCycle !== '' ? $customerInvoiceCycle : (string)$defaultInvoiceCycleDays;
        $invoiceCycleText = preg_match('/^\d+$/', $invoiceCycleRaw)
            ? 'alle '.(int)$invoiceCycleRaw.' Tage'
            : $invoiceCycleRaw;
        $lines = ['Kundenspezifische Zahlungsbedingungen: '.$paymentTermsText];
        if (!$isDailyPrice) { $lines[] = 'Fakturenlauf: '.$invoiceCycleText; }

        return [
            'content'=>implode("\n", $lines),
            'payment_terms_text'=>$paymentTermsText,
            'invoice_cycle_text'=>$isDailyPrice ? '' : $invoiceCycleText,
            // Keep the resolved value for annual introductions without changing daily terms/variables.
            'invoice_cycle_resolved_text'=>$invoiceCycleText,
            'payment_terms_source'=>$hasCustomerPaymentTerms ? 'customer' : 'settings',
            'invoice_cycle_source'=>$customerInvoiceCycle !== '' ? 'customer' : 'settings',
            'daily_price'=>$isDailyPrice,
        ];
    }

    /** Variablen für den dynamischen Zahlungsbedingungen-Baustein. */
    public static function placeholderMap(PDO $pdo, int $offerId): array {
        $values = self::snapshot($pdo, $offerId);
        $content = (string)($values['content'] ?? '');
        $paymentTerms = (string)($values['payment_terms_text'] ?? '');
        $invoiceCycle = (string)($values['invoice_cycle_text'] ?? '');

        return [
            '{offer.payment_terms_content}' => $content,
            '{{offer.payment_terms_content}}' => $content,
            '{offer.customer_payment_terms}' => $content,
            '{{offer.customer_payment_terms}}' => $content,
            '{customer.payment_terms}' => $paymentTerms,
            '{{customer.payment_terms}}' => $paymentTerms,
            '{customer.invoice_cycle}' => $invoiceCycle,
            '{{customer.invoice_cycle}}' => $invoiceCycle,
        ];
    }
}
