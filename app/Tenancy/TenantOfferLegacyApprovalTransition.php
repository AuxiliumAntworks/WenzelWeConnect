<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Records today's transition baseline, never a retrospective approval of a PDF. */
final class TenantOfferLegacyApprovalTransition
{
    private const ACTION = 'legacy.approval.capture';

    public function __construct(private readonly PDO $pdo) {}

    /** Read-only proposal; registration must compare this exact saved offer/decision state. */
    public function preview(int $actor, int $tenant, int $offer): array
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Transition preview owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $snapshot = $this->candidate($actor, $tenant, $offer, false);
            return ['tenant_id'=>$tenant, 'offer_id'=>$offer, 'expected'=>self::fingerprint($snapshot),
                'baseline'=>$this->baseline($snapshot), 'mode'=>'preview'];
        } finally {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
        }
    }

    /** Explicit administrative transition, not an approval action or a runtime fallback. */
    public function register(int $actor, int $tenant, int $offer, string $expected, string $request): int
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected) || !preg_match('/^[a-f0-9]{32}$/D', $request)) {
            throw new \InvalidArgumentException('Ungültiger Bestandsübergang.');
        }
        if ($this->pdo->inTransaction()) throw new \LogicException('Transition registration owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $snapshot = $this->candidate($actor, $tenant, $offer, true);
            if (!hash_equals($expected, self::fingerprint($snapshot))) {
                throw new PermissionConflict('Angebots- oder Freigabestand seit der Vorschau geändert.');
            }
            $s = $this->pdo->prepare('SELECT id,offer_id,action_code,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');
            $s->execute([$tenant, $request]);
            $replay = $s->fetch(PDO::FETCH_ASSOC);
            $baseline = $this->baseline($snapshot);
            if ($replay) {
                if ((int)$replay['offer_id'] !== $offer || $replay['action_code'] !== self::ACTION
                    || json_decode($replay['after_values'], true, flags: JSON_THROW_ON_ERROR) !== $baseline) {
                    throw new PermissionConflict('Übergangsauftrag wurde bereits anders verwendet.');
                }
                $this->pdo->commit();
                return (int)$replay['id'];
            }
            $existing = $this->record($tenant, $offer);
            if ($existing !== null) {
                if ($existing['baseline'] !== $baseline) throw new PermissionConflict('Vorhandener Bestandsübergang passt nicht zum aktuellen Stand.');
                $this->pdo->commit();
                return $existing['id'];
            }
            $s = $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit (tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES (?,?,?,?,?,NULL,?)');
            $s->execute([$tenant, $offer, $actor, self::ACTION, $request, json_encode($baseline, JSON_THROW_ON_ERROR)]);
            $s = $this->pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');
            $s->execute([$tenant, $request]);
            $id = (int)$s->fetchColumn();
            if ($id < 1) throw new \RuntimeException('Übergangsnachweis fehlt.');
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Caller must already have authorized the offer; validates evidence in its transaction. */
    public function matches(int $tenant, int $offer, array $snapshot): bool
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transition validation requires transaction.');
        if ((int)($snapshot['offer']['tenant_id'] ?? 0) !== $tenant
            || (int)($snapshot['offer']['id'] ?? 0) !== $offer || !self::eligible($snapshot['offer'])) return false;
        $record = $this->activeRecord($tenant, $offer);
        return $record !== null && $record['baseline'] === $this->baseline($snapshot);
    }

    public function current(int $tenant, int $offer, array $snapshot): bool
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transition validation requires transaction.');
        if ((int)($snapshot['offer']['tenant_id'] ?? 0) !== $tenant || (int)($snapshot['offer']['id'] ?? 0) !== $offer) throw new DomainException('Fremder Angebotsstand.');
        if (!self::eligible($snapshot['offer'])) return false;
        $record = $this->activeRecord($tenant, $offer);
        if ($record === null) return false;
        if ($record['baseline'] !== $this->baseline($snapshot)) throw new PermissionConflict('Angebots- oder Freigabestand weicht vom erfassten Bestandsübergang ab.');
        return true;
    }

    /** Called within the decision transaction. Existing reviewer rows are not rewritten here. */
    public function continuation(int $tenant, int $offer, array $before, array $after): ?array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Continuation requires transaction.');
        if (($before['offer']['approval_status'] ?? '') !== 'requested') return null;
        $record = $this->activeRecord($tenant, $offer);
        if ($record === null || empty($record['baseline']['pending_round'])) return null;
        foreach ([$before,$after] as $snapshot) {
            if ((int)$snapshot['offer']['id'] !== $offer || (int)$snapshot['offer']['tenant_id'] !== $tenant) throw new DomainException('Fremder Freigabestand.');
        }
        if ($record['baseline'] !== $this->baseline($before)) throw new PermissionConflict('Historischer Freigabestand wurde seit der Erfassung geändert.');
        $s=$this->pdo->prepare('SELECT 1 FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=? FOR UPDATE');
        $s->execute([$tenant,$offer]);
        if ($s->fetchColumn()) throw new PermissionConflict('Historische Runde besitzt eine widersprüchliche neue Dokumentbindung.');
        $next=$this->baseline($after);
        if ($next['content_hash'] !== $record['baseline']['content_hash']) throw new PermissionConflict('Angebotsinhalt während der Entscheidung geändert.');
        return ['capture_id'=>$record['id'],'before'=>$record['baseline'],'after'=>$next];
    }

    /** An audit capture grants no permissions: always check the current caller separately. */
    public function allowsCurrentPdf(int $actor, int $tenant, int $offer, string $action): bool
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Transition read owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offer, $action);
            return $this->current($tenant, $offer, (new TenantOfferContentSnapshot($this->pdo))->capture($tenant, $offer));
        } finally {
            $this->pdo->rollBack();
        }
    }

    /** A transition may replace its own prepared package, never hide a damaged/new approval binding. */
    public function verifyPreparedBinding(int $actor, int $tenant, int $offer, string $action, array $snapshot, string $root): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Binding verification requires transaction.');
        $s = $this->pdo->prepare('SELECT b.document_id,b.business_hash,d.archive_event FROM tenant_offer_approval_documents b LEFT JOIN offer_documents d ON d.id=b.document_id AND d.offer_id=b.offer_id WHERE b.tenant_id=? AND b.offer_id=? FOR UPDATE');
        $s->execute([$tenant, $offer]);
        $binding = $s->fetch(PDO::FETCH_ASSOC);
        if (!$binding) return;
        if ($binding['archive_event'] !== 'prepared' || !TenantOfferDeliveredState::matches($this->pdo, $tenant, $offer, $snapshot, $binding['business_hash'])) {
            throw new PermissionConflict('Vorhandene Dokumentbindung passt nicht zum Bestandsübergang.');
        }
        (new TenantOfferArchive($this->pdo, $root))->forWorkflow($actor, $tenant, $offer, (int)$binding['document_id'], $action);
    }

    private function candidate(int $actor, int $tenant, int $offer, bool $lock): array
    {
        if (!SysadminAccess::allows($this->pdo, $actor, $lock)) throw new DomainException('Bestandsübergang erfordert einen aktiven globalen Sysadmin.');
        if ($tenant <= 0 || $offer <= 0) throw new DomainException('Ungültiger Mandanten-/Angebotsbezug.');
        $s = $this->pdo->prepare('SELECT o.* FROM offers o JOIN app_tenants t ON t.id=o.tenant_id WHERE o.tenant_id=? AND o.id=?'.($lock ? ' FOR UPDATE' : ''));
        $s->execute([$tenant, $offer]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row || !empty($row['hidden_at']) || !self::eligible($row)) throw new DomainException('Kein geeigneter historischer Freigabestand.');
        $s = $this->pdo->prepare('SELECT 1 FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=?');
        $s->execute([$tenant, $offer]);
        if ($s->fetchColumn() || $this->hasNewApproval($tenant, $offer)) throw new PermissionConflict('Angebot besitzt bereits einen neuen Freigabe- oder Dokumentstand.');
        $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant, $offer);
        if (($row['approval_status'] ?? '') === 'requested') {
            if (in_array($row['status']??'', ['approved','sent'],true)) throw new DomainException('Widersprüchlicher historischer Angebots-/Freigabestatus.');
            if (!in_array($row['approval_mode'] ?? '',['all','any'],true) || !array_filter($snapshot['offer_approvals'] ?? [],static fn(array $r):bool=>$r['status']==='pending')) throw new DomainException('Offene historische Runde ist nicht eindeutig entscheidbar.');
            $allowed=$row['approval_mode']==='all'?['pending','approved']:['pending','rejected'];
            foreach($snapshot['offer_approvals'] as $reviewer)if(!in_array($reviewer['status'],$allowed,true))throw new DomainException('Gespeicherte Teilentscheidungen widersprechen der offenen Freigaberegel.');
        }
        return $snapshot;
    }

    private function hasNewApproval(int $tenant, int $offer): bool
    {
        $s = $this->pdo->prepare("SELECT 1 FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code IN ('approval.request','approval.approve','approval.reject') LIMIT 1");
        $s->execute([$tenant, $offer]);
        return (bool)$s->fetchColumn();
    }

    private function record(int $tenant, int $offer): ?array
    {
        $s = $this->pdo->prepare('SELECT id,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? ORDER BY id LIMIT 2');
        $s->execute([$tenant, $offer, self::ACTION]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return null;
        if (count($rows) !== 1) throw new PermissionConflict('Mehrdeutiger Bestandsübergang.');
        try { $baseline = json_decode($rows[0]['after_values'], true, flags: JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new PermissionConflict('Ungültiger Übergangsnachweis.'); }
        if (!is_array($baseline)) throw new PermissionConflict('Ungültiger Übergangsnachweis.');
        return ['id'=>(int)$rows[0]['id'], 'baseline'=>$baseline];
    }

    /** Only an uninterrupted, explicitly marked continuation can advance a pending capture. */
    private function activeRecord(int $tenant, int $offer): ?array
    {
        $record=$this->record($tenant,$offer);
        if ($record===null) return null;
        $s=$this->pdo->prepare("SELECT id,action_code,after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code IN ('approval.request','approval.approve','approval.reject') ORDER BY id");
        $s->execute([$tenant,$offer]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((int)$row['id'] <= $record['id'] || $row['action_code']==='approval.request' || empty($record['baseline']['pending_round'])) return null;
            try { $after=json_decode($row['after_values'],true,flags:JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new PermissionConflict('Ungültiger Fortsetzungsnachweis.'); }
            $step=$after['legacy_transition']??null;
            if (!is_array($step)) return null; // An ordinary new decision never becomes a legacy fallback.
            if (($step['capture_id']??null)!==$record['id'] || ($step['before']??null)!==$record['baseline'] || !is_array($step['after']??null)
                || ($step['after']['content_hash']??null)!==$record['baseline']['content_hash'] || ($step['after']['historical_pdf_content_verified']??null)!==false) throw new PermissionConflict('Unterbrochener historischer Freigabenachweis.');
            $record['baseline']=$step['after'];
        }
        return $record;
    }

    private static function eligible(array $offer): bool
    {
        // Pending captures support decisions/PDF reading; delivery still checks customerSendAllowed.
        return in_array($offer['approval_status'] ?? '', ['requested','approved'], true) || in_array($offer['status'] ?? '', ['approved','sent'], true);
    }

    private function baseline(array $snapshot): array
    {
        $approval = array_filter($snapshot['offer'], static fn(string $key): bool => str_starts_with($key, 'approval_'), ARRAY_FILTER_USE_KEY);
        $baseline=['version'=>1, 'evidence'=>'existing_status_at_transition',
            'content_hash'=>TenantOfferApprovalWorkflow::businessHash($snapshot),
            'approval_hash'=>self::fingerprint([$approval, $snapshot['offer_approvals'] ?? null]),
            'historical_pdf_content_verified'=>false];
        if (($snapshot['offer']['approval_status']??'')==='requested') $baseline['pending_round']=true;
        return $baseline;
    }

    private static function fingerprint(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }
}
