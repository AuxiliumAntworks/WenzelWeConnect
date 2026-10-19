<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess};
use DomainException;
use PDO;

/** Live authorization shared by form, direct request and transactional dispatch. */
final class CooperationMailAccess
{
    public function __construct(private readonly PDO $pdo) {}

    public function load(int $actor, int $offerId, int $agreementId, bool $lock=false): array
    {
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Versand im Ansichtswechsel gesperrt.');
        $s=$this->pdo->prepare("SELECT * FROM users WHERE id=? AND status='active'".($lock?' FOR UPDATE':''));
        $s->execute([$actor]); $user=$s->fetch(PDO::FETCH_ASSOC);
        // Recheck and use global authority in the same transaction; no helper grants.
        $sysadmin=SysadminAccess::allows($this->pdo,$actor,$lock);
        if (!$user || (int)(Auth::user()['id']??0)!==$actor || (!$sysadmin && !Auth::can('offers.mail'))) throw new DomainException('Keine Versandberechtigung.');
        $s=$this->pdo->prepare('SELECT * FROM offers WHERE id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$offerId]); $offer=$s->fetch(PDO::FETCH_ASSOC);
        if (!$offer || !empty($offer['hidden_at'])) throw new DomainException('Angebot nicht verfügbar.');
        $tenant=TenantMailTemplateStore::forRecord($this->pdo,$offer) ?? TenantMailTemplateStore::legacyTenantId($this->pdo);
        if ($tenant<=0) throw new DomainException('Mandant der Kooperationsvereinbarung fehlt.');
        $workspace='legacy';
        if (OfferReadMode::enabled()) {
            $context=TenantCustomerRelation::context($this->pdo);
            if ($tenant!==(int)$context['tenant']) throw new DomainException('Kooperationsvereinbarung gehört zu einem anderen Arbeitsmandanten.');
            $workspace=$context['workspace'];
            $access=new TenantOfferAccess($this->pdo);
            $access->offer($actor,$tenant,$offerId,'cooperation.open',$lock);
            $access->offer($actor,$tenant,$offerId,'pdf.send',$lock);
        } elseif ($tenant!==TenantMailTemplateStore::legacyTenantId($this->pdo)) {
            throw new DomainException('Dieser Angebotsmandant ist noch nicht für den Versand freigegeben.');
        }
        if (!CooperationAgreementService::isAccepted($offer)) throw new DomainException('Das Angebot muss angenommen sein.');
        $s=$this->pdo->prepare('SELECT * FROM cooperation_agreements WHERE id=? AND offer_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$agreementId,$offerId]); $agreement=$s->fetch(PDO::FETCH_ASSOC);
        if (!$agreement) throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
        $fingerprint=hash('sha256',json_encode([$offer,$agreement],JSON_THROW_ON_ERROR));
        $s=$this->pdo->prepare('SELECT c.name AS customer_name,c.email AS customer_email,cc.email AS contact_email,cc.salutation AS contact_salutation,cc.title AS contact_title,cc.first_name AS contact_first_name,cc.last_name AS contact_last_name FROM customers c LEFT JOIN customer_contacts cc ON cc.id=? AND cc.customer_id=c.id WHERE c.id=?');
        $s->execute([$offer['customer_contact_id']??null,$offer['customer_id']]);
        $customer=$s->fetch(PDO::FETCH_ASSOC);
        if (!$customer) throw new DomainException('Kunde nicht verfügbar.');
        $offer=array_merge($offer,$customer);
        return compact('actor','tenant','workspace','user','offer','agreement','fingerprint');
    }
}
