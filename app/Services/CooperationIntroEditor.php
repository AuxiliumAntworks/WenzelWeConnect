<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\{Auth, SysadminAccess};
use App\Tenancy\{OfferReadMode, PermissionConflict, TenantCustomerRelation, TenantOfferAccess};
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Edit the saved introduction only; never recreate an agreement or modify its source offer. */
final class CooperationIntroEditor
{
    public function __construct(private readonly PDO $pdo) {}

    public function load(int $actor, int $offerId, int $agreementId, bool $lock = false): array
    {
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Bearbeitung im Ansichtswechsel gesperrt.');
        $s = $this->pdo->prepare("SELECT id FROM users WHERE id=? AND status='active'".($lock ? ' FOR UPDATE' : ''));
        $s->execute([$actor]);
        $active = (bool)$s->fetchColumn();
        $sysadmin = SysadminAccess::allows($this->pdo, $actor, $lock);
        if (!$active || (int)(Auth::user()['id'] ?? 0) !== $actor || (!$sysadmin && !Auth::can('offers.edit'))) {
            throw new DomainException('Keine Berechtigung zur Bearbeitung der Kooperationsvereinbarung.');
        }
        $s = $this->pdo->prepare('SELECT * FROM offers WHERE id=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$offerId]);
        $offer = $s->fetch(PDO::FETCH_ASSOC);
        if (!$offer || !empty($offer['hidden_at'])) throw new DomainException('Angebot nicht verfügbar.');
        $tenant = TenantMailTemplateStore::forRecord($this->pdo, $offer) ?? TenantMailTemplateStore::legacyTenantId($this->pdo);
        if ($tenant <= 0) throw new DomainException('Mandant der Kooperationsvereinbarung fehlt.');
        $workspace = 'legacy';
        if (OfferReadMode::enabled()) {
            $context = TenantCustomerRelation::context($this->pdo);
            if ($tenant !== (int)$context['tenant']) throw new DomainException('Kooperationsvereinbarung gehört zu einem anderen Arbeitsmandanten.');
            $workspace = $context['workspace'];
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'cooperation.open', $lock);
            $access->offer($actor, $tenant, $offerId, 'cooperation.create', $lock);
        } elseif ($tenant !== TenantMailTemplateStore::legacyTenantId($this->pdo)) {
            throw new DomainException('Dieser Angebotsmandant ist noch nicht für die Bearbeitung freigegeben.');
        }
        if (!CooperationAgreementService::isAccepted($offer)) throw new DomainException('Das Angebot muss angenommen sein.');
        $s = $this->pdo->prepare('SELECT * FROM cooperation_agreements WHERE id=? AND offer_id=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$agreementId, $offerId]);
        $agreement = $s->fetch(PDO::FETCH_ASSOC);
        if (!$agreement) throw new DomainException('Kooperationsvereinbarung nicht verfügbar.');
        $fingerprint = hash('sha256', json_encode([$offer, $agreement], JSON_THROW_ON_ERROR));
        return compact('actor', 'tenant', 'workspace', 'offer', 'agreement', 'fingerprint');
    }

    public function save(int $actor, int $offerId, int $agreementId, array $binding, mixed $intro): void
    {
        if (!is_string($intro) || trim(strip_tags(MailEditorService::plain($intro))) === '' || !mb_check_encoding($intro, 'UTF-8') || strlen($intro) > 1000000) {
            throw new InvalidArgumentException('Bitte einen gültigen Einleitungstext angeben (höchstens 1 MB).');
        }
        if ($this->pdo->inTransaction()) throw new \LogicException('Own transaction required.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $current = $this->load($actor, $offerId, $agreementId, true);
            if (($binding['tenant'] ?? null) !== $current['tenant']
                || ($binding['workspace'] ?? null) !== $current['workspace']
                || !is_string($binding['expected'] ?? null)
                || !hash_equals($current['fingerprint'], $binding['expected'])) {
                throw new PermissionConflict('Die Kooperationsvereinbarung oder das Angebot wurde inzwischen geändert. Ihr Text bleibt im Formular erhalten. Bitte den aktuellen Stand neu öffnen.');
            }
            $old = (string)($current['agreement']['intro_text'] ?? '');
            if ($old !== $intro) {
                $s = $this->pdo->prepare('UPDATE cooperation_agreements SET intro_text=?,updated_by=?,updated_at=NOW() WHERE id=? AND offer_id=?');
                $s->execute([$intro, $actor, $agreementId, $offerId]);
                $s = $this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,"offer.cooperation.intro.updated","offer",?,?,NOW())');
                $s->execute([$actor, (string)$offerId, json_encode([
                    'tenant_id'=>$current['tenant'], 'agreement_id'=>$agreementId,
                    'agreement_number'=>$current['agreement']['agreement_number'],
                    'before_sha256'=>hash('sha256', $old), 'after_sha256'=>hash('sha256', $intro),
                ], JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
