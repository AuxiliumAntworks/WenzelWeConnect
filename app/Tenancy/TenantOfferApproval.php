<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;

/** Decision persistence only. HTTP release also requires tenant PDF/archive and notification workflows. */
final class TenantOfferApproval
{
    private bool $sysadminDecision = false;

    public function __construct(private readonly PDO $pdo,private readonly ?\Closure $effect=null) {}

    public function version(int $actor, int $tenant, int $offerId, string $action): string
    {
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, 'approval.'.$action);
        return $this->fingerprint($offer);
    }

    public function execute(int $actor, int $tenant, int $offerId, string $action, string $expected, string $request, array $input): string
    {
        if (!in_array($action, ['request', 'approve', 'reject'], true)
            || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
            throw new \InvalidArgumentException('Ungültiger Freigabeauftrag.');
        }
        if ($this->pdo->inTransaction()) { throw new \LogicException('Approval owns transaction'); }
        $this->sysadminDecision = false;
        $note = $input['approval_note'] ?? '';
        if (!is_string($note) || strlen($note) > 16000) { throw new \InvalidArgumentException('Ungültige Freigabenotiz.'); }
        // Preserve the existing form's Editor.js-to-plain-text contract for history and mail.
        $note = \App\Services\OfferApprovalService::notePlain($note);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $offer = $access->offer($actor, $tenant, $offerId, 'approval.'.$action, true);
            $access->customer($tenant, (int)$offer['customer_id']);
            if (!hash_equals($this->fingerprint($offer), $expected)) {
                throw new PermissionConflict('Freigabestand wurde geändert. Bitte neu öffnen.');
            }
            $query = $this->pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');
            $query->execute([$tenant, $request]);
            if ($query->fetchColumn()) { throw new PermissionConflict('Freigabeauftrag wurde bereits verarbeitet.'); }
            $before = ['offer'=>$offer, 'approvals'=>$this->rows($offerId)];
            if ($action === 'request') {
                $outcome = $this->request($access, $actor, $tenant, $offer, $input, trim($note));
            } else {
                $outcome = $this->decide($access, $actor, $tenant, $offer, $action, trim($note));
            }
            $query = $this->pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=?');
            $query->execute([$tenant, $offerId]);
            $after = ['offer'=>$query->fetch(PDO::FETCH_ASSOC), 'approvals'=>$this->rows($offerId), 'outcome'=>$outcome];
            if ($action !== 'request') { $after['decision_authority'] = $this->sysadminDecision ? 'global_sysadmin' : 'assigned_approver'; }
            if($this->effect!==null){
                $transition=($this->effect)($before,$after,$action,$outcome);
                if(is_array($transition))$after['legacy_transition']=$transition;
            }
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit (tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES (?,?,?,?,?,?,?)')
                ->execute([$tenant, $offerId, $actor, 'approval.'.$action, $request, json_encode($before, JSON_THROW_ON_ERROR), json_encode($after, JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $outcome;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    private function request(TenantOfferAccess $access, int $actor, int $tenant, array $offer, array $input, string $note): string
    {
        // Retain the existing re-request workflow, including approved/delivered offers.
        // Delivery timestamps and immutable archives are never cleared by this action.
        $mode = $input['approval_mode'] ?? 'all';
        $values = $input['approver_contact_ids'] ?? [];
        if (!in_array($mode, ['all', 'any'], true) || !is_array($values) || !$values || count($values) > 100) {
            throw new \InvalidArgumentException('Freigabemodus und zuständige Personen prüfen.');
        }
        $contacts = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id === false) { throw new \InvalidArgumentException('Ungültige Freigabeperson.'); }
            $access->contact($tenant, $id);
            // User decision 02.10.2026: retain every active tenant contact, including
            // shared mailboxes and contacts without a user account or decision grant.
            // The actual deciding actor is still authorized independently in decide().
            $contacts[$id] = $id;
        }
        sort($contacts);
        $this->pdo->prepare('DELETE FROM offer_approvals WHERE offer_id=?')->execute([$offer['id']]);
        $insert = $this->pdo->prepare("INSERT INTO offer_approvals (offer_id,approver_contact_id,status,created_at,updated_at) VALUES (?,?,'pending',NOW(),NOW())");
        foreach ($contacts as $contact) { $insert->execute([$offer['id'], $contact]); }
        $this->pdo->prepare("UPDATE offers SET status=IF(status IN ('accepted','rejected','expired','cancelled','archived'),status,'approval_pending'),approval_status='requested',approval_mode=?,approval_responsible_contact_id=?,approval_requested_by=?,approval_requested_at=NOW(),approval_decided_by=NULL,approval_decided_at=NULL,approval_note=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")
            ->execute([$mode, $contacts[0], $actor, $note, $actor, $tenant, $offer['id']]);
        return 'requested';
    }

    private function decide(TenantOfferAccess $access, int $actor, int $tenant, array $offer, string $action, string $note): string
    {
        if ($offer['approval_status'] !== 'requested') {
            throw new DomainException('Es liegt keine entscheidbare Freigabe vor.');
        }
        // Recheck and lock live global authority inside the decision transaction.
        $this->sysadminDecision = \App\Auth\SysadminAccess::allows($this->pdo, $actor, true);
        $query = $this->pdo->prepare("SELECT wenzel_contact_id FROM users WHERE id=? AND status='active'");
        $query->execute([$actor]);
        $contact = (int)$query->fetchColumn();
        if (!$this->sysadminDecision) { $access->contact($tenant, $contact); }
        $query = $this->pdo->prepare("SELECT id FROM offer_approvals WHERE offer_id=? AND approver_contact_id=? AND status='pending' FOR UPDATE");
        $query->execute([$offer['id'], $contact]);
        $rowId = $query->fetchColumn();
        if (!$rowId && !$this->sysadminDecision) { throw new DomainException('Benutzer ist dieser offenen Freigabe nicht ausdrücklich zugeordnet.'); }
        $mode = $offer['approval_mode'];
        if (!in_array($mode, ['all', 'any'], true)) { throw new DomainException('Ungültiger gespeicherter Freigabemodus.'); }
        $decision = $action === 'approve' ? 'approved' : 'rejected';
        // Record an existing own decision, but never fabricate a reviewer or decide for another person.
        if ($rowId) {
            $this->pdo->prepare('UPDATE offer_approvals SET status=?,decided_by_user_id=?,comment=?,decided_at=NOW(),updated_at=NOW() WHERE id=? AND offer_id=?')
                ->execute([$decision, $actor, $note, $rowId, $offer['id']]);
        }
        $query = $this->pdo->prepare("SELECT COUNT(*) FROM offer_approvals WHERE offer_id=? AND status='pending'");
        $query->execute([$offer['id']]);
        $pending = (int)$query->fetchColumn();
        $final = $this->sysadminDecision || ($mode === 'all' && $action === 'reject') || ($mode === 'any' && $action === 'approve') || $pending === 0;
        if ($final) {
            $this->pdo->prepare('UPDATE offers SET status=?,approval_status=?,approval_decided_by=?,approval_decided_at=NOW(),approval_note=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?')
                ->execute([$decision === 'approved' ? 'approved' : ($offer['status'] === 'approval_pending' ? 'review' : $offer['status']), $decision, $actor, $note, $actor, $tenant, $offer['id']]);
            $this->pdo->prepare("UPDATE offer_approvals SET status='not_required',updated_at=NOW() WHERE offer_id=? AND status='pending'")->execute([$offer['id']]);
            return $decision;
        }
        $this->pdo->prepare('UPDATE offers SET approval_note=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?')->execute([$note, $actor, $tenant, $offer['id']]);
        return 'partial';
    }

    private function rows(int $offerId): array
    {
        $query = $this->pdo->prepare('SELECT * FROM offer_approvals WHERE offer_id=? ORDER BY id');
        $query->execute([$offerId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fingerprint(array $offer): string
    {
        return (new TenantOfferContentSnapshot($this->pdo))->fingerprint((int)$offer['tenant_id'], (int)$offer['id']);
    }
}
