<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use DomainException;
use OutOfBoundsException;
use PDO;

final class TenderSalesPotentialService
{
    public const PERMISSION = 'tenders.sales_potential';
    public const PERIODS = SalesPotentialValues::PERIODS;
    public const PROBABILITIES = SalesPotentialValues::PROBABILITIES;

    public static function canView(): bool
    {
        return !\App\Tenancy\OfferReadMode::enabled() && Auth::can('tenders.view') && Auth::can(self::PERMISSION);
    }

    public static function canEdit(): bool { return self::canView() && Auth::can('tenders.edit'); }

    public static function ready(PDO $pdo): bool
    {
        $columns = DatabaseSchema::columns($pdo, 'tenders');
        return isset($columns['expected_revenue'], $columns['expected_revenue_period'], $columns['closing_probability']);
    }

    public static function fromPost(PDO $pdo, array $post): ?array
    {
        if (!isset($post['tender_sales_potential_present'])) { return null; }
        if (!self::canEdit()) { throw new DomainException('Keine Berechtigung für die Ausschreibungs-Umsatzplanung.'); }
        if (!self::ready($pdo)) { throw new DomainException('Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.'); }
        return SalesPotentialValues::normalize($post);
    }

    public static function formData(PDO $pdo, array $tender): array
    {
        if (!self::canEdit() || !self::ready($pdo)) { return ['ready'=>false]; }
        return ['ready'=>true, 'amount'=>(string)($tender['expected_revenue'] ?? ''), 'raw'=>isset($tender['tender_sales_potential_present']), 'period'=>$tender['expected_revenue_period'] ?? 'year', 'closing_probability'=>$tender['closing_probability'] ?? null];
    }

    public function tender(PDO $pdo, int $id): array
    {
        if (!self::canEdit()) { throw new DomainException('Keine Berechtigung für die Ausschreibungs-Umsatzplanung.'); }
        if (!self::ready($pdo)) { throw new \RuntimeException('Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.'); }
        $stmt = $pdo->prepare('SELECT id,title,status_code,expected_revenue,expected_revenue_period,closing_probability FROM tenders WHERE id=?');
        $stmt->execute([$id]);
        $tender = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tender) { throw new OutOfBoundsException('Ausschreibung nicht gefunden.'); }
        return $tender;
    }

    /** Narrow update; does not modify status, deadlines, credentials or documents. */
    public function save(PDO $pdo, int $id, array $post): void
    {
        $this->tender($pdo, $id);
        $values = self::fromPost($pdo, $post);
        if ($values === null) { throw new DomainException('Bitte die Umsatzplanung vollständig übermitteln.'); }
        self::write($pdo, $id, $values);
    }

    /** Called with already validated values inside the tender master-data transaction. */
    public static function write(PDO $pdo, int $id, ?array $values): void
    {
        if ($values === null) { return; }
        $stmt = $pdo->prepare('UPDATE tenders SET expected_revenue=?,expected_revenue_period=?,closing_probability=? WHERE id=?');
        $stmt->execute([$values['expected_revenue'], $values['expected_revenue_period'], $values['closing_probability'], $id]);
    }
}
