<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailLogService,M365ScopeService};
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Narrow Wenzel release after verified internal/external tenant mail tests. No mail is sent here. */
final class TenantTenderMailActivation
{
    public const SCOPES = ['tenders.delivery','tenders.delivery.reconcile'];
    public function __construct(private readonly PDO $pdo, private readonly MailLogService $logs) {}

    public function inspect(int $internalLog, int $externalLog, int $mailRevision): array
    {
        $tenant=$this->pdo->query("SELECT id,access_enabled,entry_domain FROM app_tenants WHERE code='wenzel'")->fetch(PDO::FETCH_ASSOC);
        if (!$tenant) throw new DomainException('Mandant Wenzel fehlt.');
        $id=(int)$tenant['id'];
        $primary=(int)$this->pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn();
        $s=$this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');$s->execute([$id]);
        if ((int)$tenant['access_enabled']!==1 || $primary!==$id || $tenant['entry_domain']!=='weconnect.wenzel-logistics.com' || (int)$s->fetchColumn()!==1) throw new DomainException('Wenzel-Grundfreigabe ist nicht vollständig.');
        $s=$this->pdo->prepare("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%') ORDER BY scope_code");$s->execute([$id]);
        $scopes=array_map('intval',$s->fetchAll(PDO::FETCH_KEY_PAIR));
        $expected=array_keys(TenantTenderPermissionCatalog::LABELS);
        if (array_diff($expected,array_keys($scopes)) || array_diff(array_keys($scopes),$expected)) throw new DomainException('Ausschreibungsbereiche sind unvollständig oder abweichend.');
        foreach (array_diff($expected,self::SCOPES) as $scope) if ($scopes[$scope]!==1) throw new DomainException('Fachablaufbereich ist nicht freigegeben.');
        if ($scopes[self::SCOPES[0]]!==$scopes[self::SCOPES[1]]) throw new DomainException('Teilfreigabe der Mailbereiche muss zuerst geklärt werden.');
        $s=$this->pdo->prepare('SELECT m.values_json,m.revision,c.client_secret_encrypted,c.access_token_encrypted,c.refresh_token_encrypted,c.connected_email,c.granted_scopes FROM tenant_mail_settings m JOIN tenant_mail_m365_connections c ON c.tenant_id=m.tenant_id WHERE m.tenant_id=?');$s->execute([$id]);$profile=$s->fetch(PDO::FETCH_ASSOC);
        if (!$profile || (int)$profile['revision']!==$mailRevision) throw new DomainException('Mailprofil fehlt oder Revision wurde geändert.');
        $values=TenantMailCatalog::validate(json_decode($profile['values_json'],true,512,JSON_THROW_ON_ERROR));
        if ($values['transport']!=='microsoft_graph_system' || $values['m365_tenant_id']==='' || $values['m365_client_id']==='' || strcasecmp($values['from_email'],(string)$profile['connected_email'])!==0 || !M365ScopeService::has((string)$profile['granted_scopes'],'Mail.Send')) throw new DomainException('Mandanteneigene Graph-Verbindung ist nicht vollständig.');
        foreach (['client_secret','access_token','refresh_token'] as $purpose) {
            if (TenantMailOAuthSecret::decrypt($id,$purpose,(string)$profile[$purpose.'_encrypted'])==='') throw new DomainException('Microsoft-Verbindungsgeheimnis fehlt.');
        }
        if ($internalLog<=0 || $externalLog<=0 || $internalLog===$externalLog) throw new DomainException('Zwei getrennte Mailtestnachweise erforderlich.');
        $proofs=[];$subject=null;
        foreach ([$internalLog,$externalLog] as $index=>$logId) {
            $s=$this->pdo->prepare('SELECT * FROM mail_logs WHERE id=?');$s->execute([$logId]);$log=$s->fetch(PDO::FETCH_ASSOC);
            if (!$log || (int)$log['tenant_id']!==$id || $log['status']!=='accepted' || $log['transport']!=='microsoft_graph' || strcasecmp($log['from_email'],$values['from_email'])!==0) throw new DomainException('Mailtestindex ist nicht passend oder nicht angenommen.');
            $archive=$this->logs->read($log['log_key']);$message=$archive['message'];$recipient=trim((string)$message['to']);
            if ((int)$archive['tenant_id']!==$id || $archive['status']!=='accepted' || $archive['transport']!=='microsoft_graph' || $archive['finished_at']!==$log['finished_at'] || $message['subject']!==$log['subject'] || strcasecmp($message['from_email'],$values['from_email'])!==0 || $message['bcc']!==$values['archive_bcc'] || $message['cc']!=='' || !filter_var($recipient,FILTER_VALIDATE_EMAIL)) throw new DomainException('Privates Mailarchiv stimmt nicht mit dem Testprofil überein.');
            if (!str_contains($message['subject'],'[WZ-MAIL-20260930-01]') || ($subject!==null && $subject!==$message['subject'])) throw new DomainException('Mailtestkennung stimmt nicht überein.');
            $subject=$message['subject'];
            if (($index===0 && strcasecmp($recipient,$values['from_email'])!==0) || ($index===1 && strcasecmp(substr(strrchr($recipient,'@'),1),substr(strrchr($values['from_email'],'@'),1))===0)) throw new DomainException('Interner/externer Empfängernachweis fehlt.');
            $proofs[]=['id'=>$logId,'key'=>$log['log_key'],'archive_sha256'=>hash('sha256',json_encode($archive,JSON_THROW_ON_ERROR))];
        }
        return ['tenant_id'=>$id,'state'=>$scopes[self::SCOPES[0]]===1?'active':'ready','scopes'=>$scopes,'mail_revision'=>$mailRevision,'profile_sha256'=>hash('sha256',$profile['values_json']),'test_proofs'=>$proofs];
    }

    public function apply(int $actor, int $internalLog, int $externalLog, int $mailRevision, bool $receiptConfirmed, string $evidenceDirectory): array
    {
        if (!$receiptConfirmed) throw new DomainException('Bestätigter Eingang beider Testmails ist erforderlich.');
        if ($this->pdo->inTransaction()) throw new RuntimeException('Aktivierung benötigt eine eigene Transaktion.');
        if (!is_dir($evidenceDirectory) || is_link($evidenceDirectory)) throw new RuntimeException('Privates Nachweisverzeichnis fehlt.');
        $lock=$this->pdo->query("SELECT GET_LOCK('weconnect_tender_mail_activation_v1',10)")->fetchColumn();
        if ((int)$lock!==1) throw new RuntimeException('Aktivierung ist bereits in Bearbeitung.');
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,true)) throw new DomainException('Aktiver Sysadmin als Audit-Akteur erforderlich.');
            $this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel' FOR UPDATE")->fetchAll();
            $before=$this->inspect($internalLog,$externalLog,$mailRevision);
            // SERIALIZABLE reads also lock all tested scope/profile/log rows until commit.
            $this->writeEvidence($evidenceDirectory.'/before.json',$before);
            $changed=$before['state']==='ready';
            if ($changed) {
                $s=$this->pdo->prepare('UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=? AND scope_code=? AND is_enabled=0');
                foreach (self::SCOPES as $scope) { $s->execute([$before['tenant_id'],$scope]);if ($s->rowCount()!==1) throw new RuntimeException('Mailbereich wurde zwischenzeitlich geändert.'); }
            }
            $after=$this->inspect($internalLog,$externalLog,$mailRevision);
            if ($after['state']!=='active') throw new RuntimeException('Freischaltung nicht nachgewiesen.');
            if ($changed) $this->pdo->prepare('INSERT INTO tenant_registry_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([
                $before['tenant_id'],$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after+['operation'=>'tenant_tender_mail_activation_v1','test_receipt_confirmed'=>true],JSON_THROW_ON_ERROR),
            ]);
            $this->writeEvidence($evidenceDirectory.'/after-before-commit.json',$after);
            $this->pdo->commit();
            $result=['changed'=>$changed,'actor_id'=>$actor,'test_receipt_confirmed'=>true,'after'=>$after];
            $this->writeEvidence($evidenceDirectory.'/committed.json',$result);
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        } finally { $this->pdo->query("SELECT RELEASE_LOCK('weconnect_tender_mail_activation_v1')"); }
    }

    private function writeEvidence(string $file,array $data): void
    {
        $handle=fopen($file,'x');
        if (!$handle) throw new RuntimeException('Nachweisdatei existiert bereits oder ist nicht schreibbar.');
        try {
            $json=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
            if (!chmod($file,0600) || fwrite($handle,$json)!==strlen($json) || !fflush($handle) || !fsync($handle)) throw new RuntimeException('Nachweisdatei konnte nicht gesichert werden.');
        } finally { fclose($handle); }
    }
}
