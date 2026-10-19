<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use App\Services\CustomerDocumentService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Same renderer and file snapshots for internal and public document routes, with separate authority. */
final class TenantCustomerDocumentOutput
{
    public function __construct(private readonly PDO $pdo) {}
    public function internal(int $actor,int $tenant,int $document,bool $attachments=true): array
    {
        $this->begin(false);
        try {
            $row=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'documents.download');
            $this->relations($row);
            $output=CustomerDocumentService::tenantBinaryInSnapshot($this->pdo,$tenant,$row,$this->attachments($row),$attachments);
            $this->pdo->commit();return $output;
        } catch (Throwable $error) {$this->rollback();throw $error;}
    }

    public function portal(string $token,string $host): array
    {
        $this->begin(false);
        try {
            $row=$this->token($token,$host,false);$this->relations($row);
            $document=CustomerDocumentService::document($this->pdo,(int)$row['id']);
            $this->pdo->commit();return $document;
        } catch (Throwable $error) {$this->rollback();throw $error;}
    }

    public function publicDownload(string $token,string $host,array $request): array
    {
        // Keep the release/token row locked through generation and audit. A concurrent revocation waits.
        $this->begin(true);
        try {
            $row=$this->token($token,$host,true);$this->relations($row);
            $output=CustomerDocumentService::tenantBinaryInSnapshot($this->pdo,(int)$row['tenant_id'],$row,$this->attachments($row));
            [$filename,$binary]=$output;
            if (($request['REQUEST_METHOD']??'GET')!=='HEAD') {
                $referrer=$this->referrer((string)($request['HTTP_REFERER']??''));
                $this->pdo->prepare('INSERT INTO customer_document_access_log(document_id,customer_id,customer_contact_id,client_ip,proxy_ip,user_agent,accept_language,referrer,filename,file_size,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW())')->execute([
                    (int)$row['id'],(int)$row['customer_id'],$row['customer_contact_id'],substr((string)($request['HTTP_CF_CONNECTING_IP']??$request['REMOTE_ADDR']??''),0,64)?:null,substr((string)($request['REMOTE_ADDR']??''),0,64)?:null,substr((string)($request['HTTP_USER_AGENT']??''),0,1000)?:null,substr((string)($request['HTTP_ACCEPT_LANGUAGE']??''),0,255)?:null,$referrer,$filename,strlen($binary)]);
                CustomerDocumentService::event($this->pdo,(int)$row['id'],'downloaded_public',null,'','',['filename'=>$filename,'tenant_id'=>(int)$row['tenant_id']]);
            }
            $this->pdo->commit();return $output;
        } catch (Throwable $error) {$this->rollback();throw $error;}
    }

    private function token(string $token,string $host,bool $lock): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new DomainException('Dokumentlink nicht gültig.');
        $q=$this->pdo->prepare('SELECT d.* FROM customer_documents d JOIN app_tenants t ON t.id=d.tenant_id AND t.access_enabled=1 JOIN tenant_workspace_releases wr ON wr.tenant_id=t.id AND wr.is_ready=1 WHERE d.public_token=? AND d.public_enabled=1 AND d.status="released"'.($lock?' FOR UPDATE':''));$q->execute([$token]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new DomainException('Dokumentlink nicht gültig oder widerrufen.');
        $row=$rows[0];$q=$this->pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$q->execute([(int)$row['tenant_id']]);$code=$q->fetchColumn();
        if (Env::get('APP_ENV')==='local' && in_array($host,['127.0.0.1:8088','localhost:8088'],true)) return $row;
        if (!in_array($code,TenantDomain::tenants($host,false,$this->pdo),true)) throw new DomainException('Dokumentdomain stimmt nicht überein.');
        return $row;
    }

    private function relations(array $row): void
    {
        $tenant=(int)$row['tenant_id'];$customer=(int)$row['customer_id'];$offer=(int)($row['offer_id']??0);
        $q=$this->pdo->prepare('SELECT id FROM customers WHERE id=?');$q->execute([$customer]);if (!$q->fetchColumn()) throw new DomainException('Dokumentkunde fehlt.');
        if ($offer) {$q=$this->pdo->prepare('SELECT id FROM offers WHERE id=? AND tenant_id=? AND customer_id=?');$q->execute([$offer,$tenant,$customer]);if (!$q->fetchColumn()) throw new DomainException('Ungültiger Angebotsbezug.');}
        if (!empty($row['customer_contact_id'])) {$q=$this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');$q->execute([(int)$row['customer_contact_id'],$customer]);if (!$q->fetchColumn()) throw new DomainException('Ungültiger Ansprechpartnerbezug.');}
        if ($row['document_type']==='letter') (new TenantOfferResources($this->pdo))->require($tenant,'company',(int)$row['offer_company_id']);
    }
    private function attachments(array $row): array
    {
        $q=$this->pdo->prepare('SELECT d.* FROM customer_document_attachments a LEFT JOIN customer_documents d ON d.id=a.attachment_document_id WHERE a.document_id=? ORDER BY a.sort_order,a.attachment_document_id');$q->execute([(int)$row['id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $attachment) if ((int)($attachment['id']??0)<1 || (int)($attachment['tenant_id']??0)!==(int)$row['tenant_id'] || $attachment['document_type']!=='upload') throw new DomainException('Dokumentanlage überschreitet die Mandantengrenze.');
        return $rows;
    }
    private function begin(bool $write): void
    {
        if (!TenantCustomerDocumentMode::enabled()) throw new DomainException('Mandanten-Dokumentabruf nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentabruf benötigt eine eigene Transaktion.');
        $this->pdo->exec($write?'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE':'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
    }
    private function rollback(): void {if ($this->pdo->inTransaction()) $this->pdo->rollBack();}
    private function referrer(string $value): ?string
    {
        $parts=parse_url(trim($value));if (!is_array($parts)) return null;
        return substr((!empty($parts['scheme'])&&!empty($parts['host'])?$parts['scheme'].'://'.$parts['host']:'').($parts['path']??''),0,1000)?:null;
    }
}
