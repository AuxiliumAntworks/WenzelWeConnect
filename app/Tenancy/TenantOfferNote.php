<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferCommentService;
use DomainException;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Append an existing offer note with live tenant/object rights and atomic event logging. */
final class TenantOfferNote
{
    public function __construct(private readonly PDO $pdo) {}

    public function create(int $actor, int $tenant, int $offer, string $text, ?string $ip = null, ?string $userAgent = null): int
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offer < 1 || !mb_check_encoding($text, 'UTF-8')
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $text)) {
            throw new InvalidArgumentException('Ungültige Angebotsnotiz.');
        }
        $text = OfferCommentService::normalizeForStorage($text);
        if ($text === '') { throw new InvalidArgumentException('Notiz fehlt.'); }
        if ($this->pdo->inTransaction()) { throw new \LogicException('Notiz benötigt eine eigene Schreibtransaktion.'); }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offer, 'view');
            $access->offer($actor, $tenant, $offer, 'notes.create', true);
            $insert = $this->pdo->prepare('INSERT INTO offer_notes (offer_id,user_id,note_text,created_at,updated_at) VALUES (?,?,?,NOW(),NOW())');
            $insert->execute([$offer, $actor, $text]);
            $id = (int)(method_exists($this->pdo, 'lastInsertIdForTable')
                ? $this->pdo->lastInsertIdForTable('offer_notes') : $this->pdo->lastInsertId());
            if ($id < 1) { throw new RuntimeException('Notiz konnte nicht verifiziert werden.'); }
            $audit = $this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,"offer.note.created","offer",?,?,?,?,?,NOW())');
            $audit->execute([$actor, (string)$offer, $ip, $userAgent, null, json_encode(['note_id'=>$id,'note_length'=>mb_strlen($text),'tenant_id'=>$tenant], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }
}
