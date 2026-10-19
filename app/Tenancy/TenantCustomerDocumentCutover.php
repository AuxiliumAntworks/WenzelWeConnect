<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/** Short decision mutex plus per-request leases. Activation never overtakes an existing legacy request. */
final class TenantCustomerDocumentCutover
{
    private ?string $request=null;
    private bool $gate=false;
    public function __construct(private readonly PDO $pdo) {}
    public function enter(): bool
    {
        if (!DatabaseSchema::cachedTableExists($this->pdo,'tenant_document_request_leases')) return TenantCustomerDocumentMode::selected();
        $this->lock();
        try {
            if (TenantCustomerDocumentMode::selected()) return true;
            $this->request=bin2hex(random_bytes(16));$name=$this->requestLock($this->request);
            $q=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$name]);
            if ((int)$q->fetchColumn()!==1) throw new \RuntimeException('Dokumentanfrage konnte nicht gebunden werden.',503);
            $this->pdo->prepare('INSERT INTO tenant_document_request_leases(request_key) VALUES(?)')->execute([$this->request]);
            register_shutdown_function($this->leave(...));
            return false;
        } finally {$this->unlock();}
    }
    public function leave(): void
    {
        if ($this->request===null) return;
        $key=$this->request;$this->request=null;
        try {
            // Old handlers may exit directly. A failed transaction cannot retain a request lease.
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $this->pdo->prepare('DELETE FROM tenant_document_request_leases WHERE request_key=?')->execute([$key]);
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$this->requestLock($key)]);
        } catch(Throwable) {error_log('Document request lease cleanup deferred.');}
    }
    /** Caller holds this short mutex across the activation transaction only. */
    public function requireIdle(): void
    {
        $this->lock();
        try {
            $keys=$this->pdo->query('SELECT request_key FROM tenant_document_request_leases')->fetchAll(PDO::FETCH_COLUMN);
            foreach($keys as $key) {
                $q=$this->pdo->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$this->requestLock($key)]);
                if ($q->fetchColumn()!==null) throw new PermissionConflict('Dokumentanfragen laufen noch. Aktivierung erneut versuchen; der laufende Betrieb bleibt unverändert.');
                $this->pdo->prepare('DELETE FROM tenant_document_request_leases WHERE request_key=?')->execute([$key]);
            }
        } catch(Throwable $error) {$this->unlock();throw $error;}
    }
    public function unlock(): void
    {
        if (!$this->gate) return;$this->gate=false;
        $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$this->prefix().'-gate']);
    }
    private function lock(): void
    {
        if ($this->gate) throw new \LogicException('Dokumentumschaltung bereits gesperrt.');
        $q=$this->pdo->prepare('SELECT GET_LOCK(?,10)');$q->execute([$this->prefix().'-gate']);
        if ((int)$q->fetchColumn()!==1) throw new \RuntimeException('Dokumentumschaltung wird gerade abgeschlossen. Bitte erneut versuchen.',503);
        $this->gate=true;
    }
    private function prefix(): string {return 'wc-doc-'.substr(hash('sha256',(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn()),0,16);}
    private function requestLock(string $key): string {return $this->prefix().'-'.$key;}
}
