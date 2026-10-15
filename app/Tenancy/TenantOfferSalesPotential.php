<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use App\Core\CompactChangeLog;
use App\Services\OfferFormValidationException;
use App\Services\OfferSalesPotentialService;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** The existing internal sales estimate, bound to the current offer workspace. */
final class TenantOfferSalesPotential
{
    public function __construct(private readonly PDO $pdo) {}

    public static function globallyAllowed(int $actor): bool
    {
        return $actor > 0 && (int)(Auth::user()['id'] ?? 0) === $actor
            && !Auth::isViewAsActive() && !Auth::isImpersonating()
            && Auth::can('offers.view') && Auth::can('offers.edit')
            && Auth::can('offers.sales_potential');
    }

    public function offer(int $actor, int $tenant, int $offerId): array
    {
        $this->requireContext($actor, $tenant, $offerId);
        if (!OfferSalesPotentialService::ready($this->pdo)) {
            throw new OfferFormValidationException('sales_potential_unavailable');
        }
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($actor, $tenant, $offerId, 'view');
        return $access->offer($actor, $tenant, $offerId, 'edit');
    }

    public function save(int $actor, int $tenant, int $offerId, array $post,
        ?string $ip = null, ?string $userAgent = null): void
    {
        $this->requireContext($actor, $tenant, $offerId);
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Umsatzplanung benötigt eine eigene Schreibtransaktion.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            if (!OfferSalesPotentialService::ready($this->pdo)) {
                throw new OfferFormValidationException('sales_potential_unavailable');
            }
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            // This planning field remains editable independently of document/status locks.
            $offer = $access->offer($actor, $tenant, $offerId, 'edit', true);
            // Global legacy add-on permission is rechecked in the same write transaction.
            if (!self::globallyAllowed($actor)) {
                throw new DomainException('Keine Berechtigung für die Angebots-Umsatzplanung.');
            }
            if (!isset($post['offer_sales_potential_present'])) {
                throw new OfferFormValidationException('sales_potential_invalid');
            }
            try {
                $values = OfferSalesPotentialService::normalize($post);
            } catch (DomainException) {
                throw new OfferFormValidationException('sales_potential_invalid');
            }
            $statement = $this->pdo->prepare('UPDATE offers SET expected_revenue=:amount,
                expected_revenue_period=:period,closing_probability=:probability
                WHERE id=:id AND tenant_id=:tenant AND hidden_at IS NULL');
            $statement->execute([
                ':amount'=>$values['expected_revenue'], ':period'=>$values['expected_revenue_period'],
                ':probability'=>$values['closing_probability'], ':id'=>$offerId, ':tenant'=>$tenant,
            ]);
            $changed = [];
            foreach (['expected_revenue','expected_revenue_period','closing_probability'] as $field) {
                if ((string)($offer[$field] ?? '') !== (string)($values[$field] ?? '')) $changed[] = $field;
            }
            CompactChangeLog::write($this->pdo, 'offer', (string)$offerId, $actor,
                'offer.sales_potential.saved', ['table_name'=>'offers','record_id'=>$offerId], $changed);
            $audit = $this->pdo->prepare('INSERT INTO audit_logs
                (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at)
                VALUES (? ,"offer.sales_potential.saved","offer",?,?,?,?,?,NOW())');
            $audit->execute([$actor, (string)$offerId, $ip, $userAgent, null,
                json_encode(['tenant_id'=>$tenant], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public static function formData(array $offer): array
    {
        return [
            'ready'=>true,
            'amount'=>(string)($offer['expected_revenue'] ?? ''),
            'period'=>$offer['expected_revenue_period'] ?? 'year',
            'closing_probability'=>$offer['closing_probability'] ?? null,
        ];
    }

    private function requireContext(int $actor, int $tenant, int $offerId): void
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1) {
            throw new InvalidArgumentException('Angebot fehlt.');
        }
        if (!self::globallyAllowed($actor)) {
            throw new DomainException('Keine Berechtigung für die Angebots-Umsatzplanung.');
        }
    }
}
