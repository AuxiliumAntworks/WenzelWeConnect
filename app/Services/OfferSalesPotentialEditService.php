<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Core\DatabaseSchema;
use App\Tenancy\OfferReadMode;
use DomainException;
use OutOfBoundsException;
use PDO;

/** Internal planning is independent of document/status locks. */
final class OfferSalesPotentialEditService
{
    public static function allowed(): bool
    {
        return !OfferReadMode::enabled() && OfferSalesPotentialAccess::allowed()
            && Auth::can('offers.view') && Auth::can('offers.edit');
    }

    public function offer(PDO $pdo, int $id): array
    {
        if (!self::allowed()) throw new DomainException('Keine Berechtigung für die Angebots-Umsatzplanung.');
        if (!OfferSalesPotentialService::ready($pdo)) throw new OfferFormValidationException('sales_potential_unavailable');
        $statement = $pdo->prepare('SELECT id,offer_number,title,expected_revenue,expected_revenue_period,closing_probability FROM offers WHERE id=:id'.$this->visible($pdo));
        $statement->execute([':id'=>$id]);
        $offer = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$offer) throw new OutOfBoundsException('Angebot nicht gefunden.');
        return $offer;
    }

    public function save(PDO $pdo, int $id, array $post): void
    {
        $this->offer($pdo, $id);
        $values = OfferSalesPotentialService::fromPost($pdo, $post);
        if ($values === null) throw new OfferFormValidationException('sales_potential_invalid');
        // Deliberately no general offer-save path: status, prices, content and locks stay intact.
        $statement = $pdo->prepare('UPDATE offers SET expected_revenue=:amount,expected_revenue_period=:period,closing_probability=:probability WHERE id=:id'.$this->visible($pdo));
        $statement->execute([':amount'=>$values['expected_revenue'], ':period'=>$values['expected_revenue_period'], ':probability'=>$values['closing_probability'], ':id'=>$id]);
    }

    private function visible(PDO $pdo): string
    {
        return DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at') ? ' AND hidden_at IS NULL' : '';
    }
}
