<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferRejectionService;
use App\Services\OfferStatusService;
use Closure;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Bestehender Statuswechsel der Angebotsdetailseite (alle Status, Ablehnungsgrund, Freigabe-Reset,
 * PDF-Archiv bei „Gesendet“) innerhalb des aktuellen Arbeitsmandanten.
 * Fachlich identisch mit App\Services\OfferStatusTransitionService; zusätzlich Mandanten-, Objekt- und
 * Aktionsrecht (inkl. Sysadmin-Regel) in der Schreibtransaktion sowie mandantengebundenes Statusaudit.
 * Keine Laufzeit-DDL: die benötigten Spalten müssen vorhanden sein.
 */
final class TenantOfferStatusTransition
{
    private const REJECTION_COLUMNS = ['rejection_reason_id','rejection_reason_label','rejection_note','rejected_at','rejected_by'];
    private const APPROVAL_RESET = ['approval_status'=>"'not_requested'",'approval_mode'=>"'all'",'approval_responsible_contact_id'=>'NULL',
        'approval_requested_by'=>'NULL','approval_requested_at'=>'NULL','approval_decided_by'=>'NULL','approval_decided_at'=>'NULL','approval_note'=>'NULL'];

    private Closure $audit;

    /** $pdf: optionaler PDF-Erzeuger (Tests), Standard ist TenantOfferPdfOutput. */
    public function __construct(private readonly PDO $pdo, private readonly string $root, private readonly ?Closure $pdf = null, ?Closure $audit = null)
    {
        $this->audit = $audit ?? static fn(string $event, int $actor, string $offer, array $data) => \App\Core\Audit::log($event, $actor, 'offer', $offer, $data);
    }

    /** @return array{error:string,archive_error:string,archived:bool,approval_reset:bool} */
    public function update(int $actor, int $tenant, int $offerId, array $input): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1) throw new InvalidArgumentException('Angebot fehlt.');
        if ($this->pdo->inTransaction()) throw new LogicException('Statuswechsel benötigt eine eigene Schreibtransaktion.');
        foreach (['status','rejection_reason_id','rejection_note'] as $key) {
            if (array_key_exists($key, $input) && !is_string($input[$key])) throw new InvalidArgumentException('Ungültiges Statusformular.');
        }
        $newStatus = OfferStatusService::key((string)($input['status'] ?? ''));
        // Gemeinsamer Statuskatalog wie in der Detailansicht; ohne Initialisierungsschreibvorgang.
        $options = OfferStatusService::options($this->pdo, false);
        if (!isset($options[$newStatus])) return ['error'=>'invalid','archive_error'=>'','archived'=>false,'approval_reset'=>false];
        // Spaltensatz einmal lesen (Schlüssel = Spaltenname).
        $columns = DatabaseSchema::columns($this->pdo, 'offers');
        if (!isset($columns['tenant_status_revision'], $columns['updated_by'])) throw new RuntimeException('Migration 014 (Mandanten-Statusrevision) fehlt.');
        if ($newStatus === 'rejected' && array_diff(self::REJECTION_COLUMNS, array_keys($columns))) throw new RuntimeException('Spalten für Ablehnungsgründe fehlen.');

        // Sperrwerte aus den Einstellungen vor der serialisierten Schreibtransaktion lesen.
        OfferStatusService::editLocks($this->pdo);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $offer = $access->offer($actor, $tenant, $offerId, 'status.change', true);
            $oldStatus = OfferStatusService::key((string)($offer['status'] ?? 'draft'));
            $reasonId = 0; $reasonLabel = ''; $note = '';
            if ($newStatus === 'rejected') {
                $reasonId = (int)($input['rejection_reason_id'] ?? 0);
                $note = trim((string)($input['rejection_note'] ?? ''));
                $reason = $reasonId > 0 ? OfferRejectionService::activeReason($this->pdo, $reasonId) : [];
                if (!$reason) { $this->pdo->rollBack(); return ['error'=>'rejection_reason','archive_error'=>'','archived'=>false,'approval_reset'=>false]; }
                $reasonLabel = trim((string)$reason['label']);
                if (mb_strlen($note, 'UTF-8') > 4000) $note = mb_substr($note, 0, 4000, 'UTF-8');
            }
            $unlocking = OfferStatusService::isEditLocked($oldStatus, $this->pdo) && !OfferStatusService::isEditLocked($newStatus, $this->pdo);
            $sets = ['status=?','updated_by=?','updated_at=NOW()','tenant_status_revision=tenant_status_revision+1'];
            $values = [$newStatus, $actor];
            if ($newStatus === 'rejected') {
                $sets[] = 'rejection_reason_id=?'; $sets[] = 'rejection_reason_label=?'; $sets[] = 'rejection_note=?'; $sets[] = 'rejected_at=NOW()'; $sets[] = 'rejected_by=?';
                array_push($values, $reasonId, $reasonLabel, $note !== '' ? $note : null, $actor);
            } elseif ($oldStatus === 'rejected' && !array_diff(self::REJECTION_COLUMNS, array_keys($columns))) {
                foreach (self::REJECTION_COLUMNS as $column) $sets[] = $column.'=NULL';
            }
            // Wie im bisherigen Ablauf: Wird ein gesperrter Stand wieder geöffnet, verliert eine frühere Freigabe ihre Gültigkeit.
            if ($unlocking) {
                foreach (self::APPROVAL_RESET as $column => $sql) if (isset($columns[$column])) $sets[] = '`'.$column.'`='.$sql;
            }
            array_push($values, $tenant, $offerId, (int)$offer['tenant_status_revision']);
            $s = $this->pdo->prepare('UPDATE offers SET '.implode(', ', $sets).' WHERE tenant_id=? AND id=? AND hidden_at IS NULL AND tenant_status_revision=?');
            $s->execute($values);
            if ($s->rowCount() !== 1) throw new PermissionConflict('Das Angebot wurde inzwischen geändert. Bitte neu laden.');
            if ($unlocking && DatabaseSchema::tableExists($this->pdo, 'offer_approvals')) {
                $this->pdo->prepare('DELETE FROM offer_approvals WHERE offer_id=?')->execute([$offerId]);
            }
            $this->pdo->prepare('INSERT INTO tenant_offer_status_audit(tenant_id,offer_id,actor_id,old_status,new_status,revision) VALUES(?,?,?,?,?,?)')
                ->execute([$tenant, $offerId, $actor, $oldStatus, $newStatus, (int)$offer['tenant_status_revision'] + 1]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
        $archiveError = '';
        $archived = $newStatus === 'sent' && $oldStatus !== 'sent';
        if ($archived) {
            try { $this->archiveSent($actor, $tenant, $offerId); }
            catch (Throwable $e) { $archiveError = $e->getMessage() !== '' ? $e->getMessage() : get_class($e); error_log('Tenant manual sent status PDF archive failed: '.get_class($e)); }
        }
        ($this->audit)('offer.status.changed', $actor, (string)$offerId, ['tenant_id'=>$tenant,'from'=>$oldStatus,'to'=>$newStatus,
            'edit_locked'=>OfferStatusService::isEditLocked($newStatus, $this->pdo),'approval_reset'=>$unlocking,'rejection_reason_id'=>$reasonId ?: null,
            'rejection_reason'=>$reasonLabel ?: null,'rejection_note'=>$note ?: null,'pdf_archive_error'=>$archiveError]);
        return ['error'=>'','archive_error'=>$archiveError,'archived'=>$archived,'approval_reset'=>$unlocking];
    }

    /** Originalstand nach manuellem „Gesendet“, mit dem Mandanten-PDF-Renderer und Archivschreiber. */
    private function archiveSent(int $actor, int $tenant, int $offer): int
    {
        $prepared = $this->pdf ? ($this->pdf)($actor, $tenant, $offer, 'pdf.open') : (new TenantOfferPdfOutput($this->pdo, $this->root))->create($actor, $tenant, $offer, 'pdf.open');
        $writer = new TenantOfferArchiveWriter($this->pdo, $this->root);
        $this->pdo->beginTransaction();
        try {
            (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offer, 'status.change', true);
            $document = $writer->append($actor, $tenant, $offer, 'sent', $prepared['binary']);
            $this->pdo->commit(); $writer->committed();
            return $document;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $writer->rollback(); throw $error;
        }
    }
}
