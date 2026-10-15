<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Delete one existing cooperation agreement through its tenant-owned offer. */
final class TenantOfferCooperationDelete
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> Deleted agreement and its original offer number. */
    public function delete(int $actor, int $tenant, int $agreementId, string $number = '', ?string $ip = null, ?string $userAgent = null): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || ($agreementId < 1 && trim($number) === '')) {
            throw new InvalidArgumentException('Keine Kooperationsvereinbarung übergeben.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Kooperationslöschung benötigt eine eigene Schreibtransaktion.');
        $number = trim($number);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            // The old handler gives a positive ID precedence over a supplied number.
            $filter = $agreementId > 0 ? 'ca.id=?' : 'ca.agreement_number=?';
            $value = $agreementId > 0 ? $agreementId : $number;
            $find = $this->pdo->prepare('SELECT ca.id,ca.offer_id FROM cooperation_agreements ca
                JOIN offers o ON o.id=ca.offer_id AND o.tenant_id=? WHERE '.$filter.' LIMIT 1');
            $find->execute([$tenant, $value]);
            $owner = $find->fetch(PDO::FETCH_ASSOC);
            if (!$owner) throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
            $offerId = (int)$owner['offer_id'];
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            // Deletion has its own established action grant; acceptance is not a direct-route condition.
            $access->offer($actor, $tenant, $offerId, 'cooperation.delete', true);
            $select = $this->pdo->prepare('SELECT ca.*,o.offer_number FROM cooperation_agreements ca
                JOIN offers o ON o.id=ca.offer_id AND o.tenant_id=? AND o.hidden_at IS NULL
                WHERE ca.id=? AND ca.offer_id=? FOR UPDATE');
            $select->execute([$tenant, (int)$owner['id'], $offerId]);
            $agreement = $select->fetch(PDO::FETCH_ASSOC);
            if (!$agreement) throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
            $delete = $this->pdo->prepare('DELETE FROM cooperation_agreements WHERE id=? AND offer_id=?');
            $delete->execute([(int)$agreement['id'], $offerId]);
            if ($delete->rowCount() !== 1) throw new RuntimeException('Kooperationsvereinbarung konnte nicht gelöscht werden.');
            $audit = $this->pdo->prepare('INSERT INTO audit_logs
                (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at)
                VALUES (? ,"offer.cooperation.deleted","offer",?,?,?,?,?,NOW())');
            $audit->execute([$actor, (string)$offerId, $ip, $userAgent, null,
                json_encode(['agreement_id'=>(int)$agreement['id'], 'agreement_number'=>(string)$agreement['agreement_number'],
                    'offer_number'=>(string)($agreement['offer_number'] ?? ''), 'tenant_id'=>$tenant], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $agreement;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
