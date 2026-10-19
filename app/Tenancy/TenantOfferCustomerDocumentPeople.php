<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\PersonNameQueryService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** New reviewers/internal recipients, never a filter for historical document actors. */
final class TenantOfferCustomerDocumentPeople
{
    public function __construct(private readonly PDO $pdo) {}

    /** Selection grants no review/send rights; a later write must revalidate its submitted users. */
    public function data(int $actor, int $tenant, int $offerId, int $documentId): array
    {
        if (!TenantCustomerDocumentMode::enabled() || (min($actor,$tenant,$documentId)<1 || $offerId<0)) {
            throw new DomainException('Dokumentauswahl ist nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Personenauswahl benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $data=$this->inSnapshot($actor,$tenant,$offerId,$documentId);
            $this->pdo->commit();
            return $data;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Caller owns a repeatable-read snapshot; this method never commits or rolls it back. */
    public function inSnapshot(int $actor,int $tenant,int $offerId,int $documentId): array
    {
        if (!TenantCustomerDocumentMode::enabled() || (min($actor,$tenant,$documentId)<1 || $offerId<0)) throw new DomainException('Dokument nicht verfügbar.');
        if (!$this->pdo->inTransaction()) throw new LogicException('Dokumentdaten benötigen eine bestehende Lesemomentaufnahme.');
        $access=new TenantCustomerDocumentAccess($this->pdo);
        $row=$access->document($actor,$tenant,$documentId);
        if ((int)($row['offer_id']??0)!==$offerId) throw new DomainException('Falscher Angebotsbezug.');
        $statement=$this->pdo->query('SELECT id,name,email,'.PersonNameQueryService::columns($this->pdo,'users').' FROM users WHERE status="active" ORDER BY name');
        $users=[];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $user) {
            try { $access->recipient((int)$user['id'],$tenant,$documentId); }
            catch (DomainException) { continue; }
            $users[]=$user;
        }
        return $users;
    }
}
