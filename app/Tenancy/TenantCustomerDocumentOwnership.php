<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Explicit, bounded operator plan. Never infer owners or include subsequently created rows. */
final class TenantCustomerDocumentOwnership
{
    public function __construct(private readonly PDO $pdo) {}

    /** Matches the reviewed native-PDO row snapshot; tenant_id is the sole allowed change. */
    public static function fingerprint(array $row): string
    {
        unset($row['tenant_id']);
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }

    public function execute(int $actor,array $plan,bool $apply=false): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Transaktion erforderlich.');
        $documents=$plan['documents']??null;$tenantCode=$plan['tenant_code']??null;
        if (($plan['format']??null)!=='customer-document-ownership-v1' || !is_string($tenantCode) || !preg_match('/^[a-z0-9_-]{1,60}$/D',$tenantCode)
            || !is_array($documents) || !array_is_list($documents) || count($documents)<1 || count($documents)>100) {
            throw new InvalidArgumentException('Ungültiger oder nicht begrenzter Zuordnungsplan.');
        }
        $expected=[];
        foreach ($documents as $entry) {
            if (!is_array($entry) || !is_int($entry['id']??null) || $entry['id']<1 || isset($expected[$entry['id']])
                || !is_string($entry['sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$entry['sha256'])) {
                throw new InvalidArgumentException('Ungültige oder doppelte Dokumentkennung im Plan.');
            }
            $expected[$entry['id']]=$entry['sha256'];
        }
        ksort($expected,SORT_NUMERIC);
        $planHash=hash('sha256',json_encode([$tenantCode,$expected],JSON_THROW_ON_ERROR));
        $this->pdo->exec($apply?'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE':'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($this->pdo,$actor,$apply)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $lock=$apply?' FOR UPDATE':'';
            $q=$this->pdo->prepare('SELECT id,access_enabled FROM app_tenants WHERE code=?'.$lock);$q->execute([$tenantCode]);$tenants=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($tenants)!==1 || !(int)$tenants[0]['access_enabled']) throw new DomainException('Zielmandant fehlt oder ist nicht freigegeben.');
            $tenant=(int)$tenants[0]['id'];
            $binding=$this->pdo->query('SELECT activated_at FROM tenant_document_legacy_binding WHERE id=1'.$lock)->fetch(PDO::FETCH_ASSOC);
            if ($binding && $binding['activated_at']!==null) throw new DomainException('Bestandszuordnung nach erster Dokumentaktivierung gesperrt.');
            $rows=[];$pending=0;
            foreach ($expected as $id=>$hash) {
                $q=$this->pdo->prepare('SELECT * FROM customer_documents WHERE id=?'.$lock);$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
                if (!$row || !array_key_exists('tenant_id',$row)) throw new DomainException('Dokument oder Mandantenschema fehlt. Migration 456 prüfen.');
                if (!hash_equals($hash,self::fingerprint($row))) throw new DomainException('Dokumentstand seit Bestätigung geändert; keine Zuordnung ausgeführt.');
                if ($row['tenant_id']!==null && (int)$row['tenant_id']!==$tenant) throw new DomainException('Bestehende fremde Mandantenzuordnung bleibt unverändert.');
                $rows[$id]=$row;if ($row['tenant_id']===null) $pending++;
            }
            foreach ($rows as $row) $this->requireRelations($row,$tenant,$rows,$lock);
            if ($apply) foreach ($rows as $id=>$row) {
                if ($row['tenant_id']!==null) continue;
                // Explicit timestamp assignment also prevents an ON UPDATE timestamp from changing.
                $q=$this->pdo->prepare('UPDATE customer_documents SET tenant_id=?,updated_at=updated_at WHERE id=? AND tenant_id IS NULL');$q->execute([$tenant,$id]);
                if ($q->rowCount()!==1) throw new DomainException('Parallele Zuordnung; Vorgang abgebrochen.');
                $q=$this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,old_data,new_data,created_at) VALUES(?,\'customer_document.ownership_assigned\',\'customer_document\',?,?,?,NOW())');
                $q->execute([$actor,(string)$id,json_encode(['tenant_id'=>null],JSON_THROW_ON_ERROR),json_encode(['tenant_id'=>$tenant,'reviewed_sha256'=>$expected[$id],'plan_sha256'=>$planHash],JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
            return ['mode'=>$apply?'apply':'check','tenant_id'=>$tenant,'reviewed'=>count($rows),'pending_before'=>$pending,'assigned'=>$apply?$pending:0,'already_assigned'=>count($rows)-$pending,'plan_sha256'=>$planHash,'activated'=>false];
        } catch (Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
    }

    private function requireRelations(array $row,int $tenant,array $planned,string $lock): void
    {
        $q=$this->pdo->prepare('SELECT id FROM customers WHERE id=?'.$lock);$q->execute([(int)$row['customer_id']]);
        if (!$q->fetchColumn()) throw new DomainException('Kundenbezug fehlt.');
        if ($row['offer_id']!==null) {
            $q=$this->pdo->prepare('SELECT tenant_id,customer_id FROM offers WHERE id=?'.$lock);$q->execute([(int)$row['offer_id']]);$offer=$q->fetch(PDO::FETCH_ASSOC);
            if (!$offer || (int)$offer['tenant_id']!==$tenant || (int)$offer['customer_id']!==(int)$row['customer_id']) throw new DomainException('Angebotsbezug widerspricht der bestätigten Zuordnung.');
        }
        if ($row['customer_contact_id']!==null) {
            $q=$this->pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=?'.$lock);$q->execute([(int)$row['customer_contact_id']]);
            if ((int)$q->fetchColumn()!==(int)$row['customer_id']) throw new DomainException('Ansprechpartnerbezug ungültig.');
        }
        if ($row['document_type']==='letter') {
            $q=$this->pdo->prepare('SELECT c.id FROM offer_companies c JOIN tenant_offer_resources r ON r.resource_kind=\'company\' AND r.resource_id=c.id WHERE c.id=? AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?))'.$lock);
            $q->execute([(int)$row['offer_company_id'],$tenant,$tenant]);if (!$q->fetchColumn()) throw new DomainException('Brieffirma nicht für Zielmandant freigegeben.');
        }
        $q=$this->pdo->prepare('SELECT document_id,attachment_document_id FROM customer_document_attachments WHERE document_id=? OR attachment_document_id=?'.$lock);$q->execute([(int)$row['id'],(int)$row['id']]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $relation) {
            foreach (['document_id','attachment_document_id'] as $key) {
                $id=(int)$relation[$key];$related=$planned[$id]??null;
                if (!$related) {$s=$this->pdo->prepare('SELECT * FROM customer_documents WHERE id=?'.$lock);$s->execute([$id]);$related=$s->fetch(PDO::FETCH_ASSOC);}
                $effective=$related && isset($planned[$id])?$tenant:(int)($related['tenant_id']??0);
                if (!$related || $effective!==$tenant || ($key==='attachment_document_id' && $related['document_type']!=='upload')) throw new DomainException('Anlagenbezug widerspricht der bestätigten Zuordnung.');
            }
        }
    }
}
