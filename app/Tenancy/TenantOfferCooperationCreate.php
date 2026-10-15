<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\CooperationAgreementService;
use App\Services\OfferCooperationPageService;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** One accepted, tenant-owned offer creates at most one cooperation agreement. */
final class TenantOfferCooperationCreate
{
    public function __construct(private readonly PDO $pdo) {}

    public function create(int $actor, int $tenant, int $offerId, array $input, ?string $ip = null, ?string $userAgent = null, ?string $expectedOfferVersion = null): string
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1) throw new InvalidArgumentException('Angebot fehlt.');
        if ($this->pdo->inTransaction()) throw new LogicException('Kooperationsanlage benötigt eine eigene Schreibtransaktion.');
        foreach (['intro_text','customer_contact_id','wenzel_contact_id','customer_signatory_manual','wenzel_signatory_manual'] as $field) {
            if (isset($input[$field]) && !is_scalar($input[$field])) throw new InvalidArgumentException('Ungültige Formulareingabe.');
        }
        if (!array_key_exists('intro_text', $input) || !is_scalar($input['intro_text'])) {
            throw new InvalidArgumentException('Einleitung fehlt.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $offer = $access->offer($actor, $tenant, $offerId, 'cooperation.create', true);
            if ($expectedOfferVersion !== null && !hash_equals(
                (new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant, $offerId),
                $expectedOfferVersion
            )) {
                throw new PermissionConflict('Das Angebot wurde inzwischen geändert. Bitte die Eingaben prüfen.');
            }
            $access->customer($tenant, (int)$offer['customer_id']);
            if (!CooperationAgreementService::isAccepted($offer)) {
                throw new DomainException('Dieses Angebot ist noch nicht angenommen.');
            }
            $existing = $this->pdo->prepare('SELECT agreement_number FROM cooperation_agreements WHERE offer_id=? LIMIT 1');
            $existing->execute([$offerId]);
            $oldNumber = (string)($existing->fetchColumn() ?: '');
            if ($oldNumber !== '') {
                $this->audit($actor, $tenant, $offerId, 'offer.cooperation.duplicate_blocked',
                    ['agreement_number'=>$oldNumber], $ip, $userAgent);
                $this->pdo->commit();
                return $oldNumber;
            }
            $customerContacts = CooperationAgreementService::customerContacts($this->pdo, (int)$offer['customer_id']);
            $internalContacts = CooperationAgreementService::wenzelContacts($this->pdo, $tenant);
            $customerId = (int)($input['customer_contact_id'] ?? $offer['customer_contact_id'] ?? 0);
            $internalId = (int)($input['wenzel_contact_id'] ?? 0);
            if ($customerId > 0 && CooperationAgreementService::selectedName($customerContacts, $customerId) === '') {
                throw new DomainException('Kundenkontakt nicht verfügbar.');
            }
            if ($internalId > 0 && CooperationAgreementService::selectedName($internalContacts, $internalId) === '') {
                throw new DomainException('Interner Ansprechpartner nicht verfügbar.');
            }
            $customer = $this->pdo->prepare('SELECT name FROM customers WHERE id=?');
            $customer->execute([(int)$offer['customer_id']]);
            $offer['customer_name'] = (string)($customer->fetchColumn() ?: '');
            $draft = OfferCooperationPageService::draft($this->pdo, $offer, [], $input,
                $customerContacts, $internalContacts, true);
            if ($draft['errors']) throw new DomainException(implode(' ', $draft['errors']));
            $number = TenantNumberService::reserve($this->pdo, $tenant, 'cooperations');
            $insert = $this->pdo->prepare('INSERT INTO cooperation_agreements
                (agreement_number,offer_id,original_offer_number,intro_text,customer_contact_id,
                 customer_signatory_name,wenzel_contact_id,wenzel_signatory_name,created_by,updated_by,created_at,updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())');
            $insert->execute([$number, $offerId, (string)$offer['offer_number'], $draft['introText'],
                $draft['customerContactId'] > 0 ? $draft['customerContactId'] : null, $draft['customerName'],
                $draft['wenzelContactId'] > 0 ? $draft['wenzelContactId'] : null, $draft['wenzelName'],
                $actor, $actor]);
            $id = (int)$this->pdo->lastInsertId();
            $this->audit($actor, $tenant, $offerId, 'offer.cooperation.created',
                ['agreement_id'=>$id,'agreement_number'=>$number], $ip, $userAgent);
            $this->pdo->commit();
            return $number;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function audit(int $actor, int $tenant, int $offerId, string $event, array $data,
        ?string $ip, ?string $userAgent): void
    {
        $data['tenant_id'] = $tenant;
        $audit = $this->pdo->prepare('INSERT INTO audit_logs
            (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at)
            VALUES (?,?,?,?,?,?,?,?,NOW())');
        $audit->execute([$actor,$event,'offer',(string)$offerId,$ip,$userAgent,null,
            json_encode($data, JSON_THROW_ON_ERROR)]);
    }
}
