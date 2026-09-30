<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Services\{M365SystemConnectionService, M365TokenCipher, OfferSettingStore};
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** One-time adoption of the existing primary Wenzel Graph connection. */
final class TenantPrimaryMailImport
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        $tenant = $this->tenant($tenantCode);
        $tenantId = (int)$tenant['id'];
        $source = $this->source(false);
        $target = $this->target($tenantId);
        $mailScopes = $this->mailScopes($tenantId);
        $empty = $target['values']['transport'] === 'disabled'
            && $target['values']['from_email'] === ''
            && !$target['has_smtp_secret'] && !$target['has_client_secret']
            && !$target['has_access_token'] && !$target['has_refresh_token'];
        $imported = $target['values']['transport'] === 'microsoft_graph_system'
            && strcasecmp($target['values']['from_email'], $source['from_email']) === 0
            && strcasecmp($target['connected_email'], $source['connected_email']) === 0
            && $target['has_client_secret'] && $target['has_access_token'] && $target['has_refresh_token'];
        $safe = $tenant['primary'] && (int)$tenant['access_enabled'] === 1
            && $tenant['entry_domain'] === 'weconnect.wenzel-logistics.com'
            && $source['complete'] && $mailScopes === ['tenders.delivery'=>0,'tenders.delivery.reconcile'=>0]
            && ($empty || $imported);
        return [
            'tenant'=>$tenant,
            'source'=>$source,
            'target'=>[
                'transport'=>$target['values']['transport'],
                'from_email'=>$target['values']['from_email'],
                'connected_email'=>$target['connected_email'],
                'has_client_secret'=>$target['has_client_secret'],
                'has_access_token'=>$target['has_access_token'],
                'has_refresh_token'=>$target['has_refresh_token'],
                'revision'=>$target['revision'],
            ],
            'mail_scopes'=>$mailScopes,
            'state'=>$imported ? 'imported' : ($empty ? 'empty' : 'conflict'),
            'can_apply'=>$safe,
        ];
    }

    /** @return array<string,mixed> */
    public function apply(int $actorId, string $tenantCode = 'wenzel'): array
    {
        if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actorId)) {
            throw new DomainException('Der Import benötigt einen aktiven Sysadmin als Audit-Akteur.');
        }
        $lock = 'tenant-primary-mail-import-v1';
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?,10)');
        $statement->execute([$lock]);
        if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Der Mailimport wird gerade ausgeführt.');
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) throw new DomainException('Mailimport wegen abweichendem Ausgangsstand gesperrt.');
            if ($preview['state'] === 'imported') return $preview + ['mode'=>'apply','changed'=>false,'actor_id'=>$actorId];

            $source = $this->source(true);
            $tenantId = (int)$preview['tenant']['id'];
            $values = TenantMailCatalog::defaults();
            foreach (['from_email','from_name','reply_to_email','archive_bcc','m365_tenant_id','m365_client_id'] as $key) $values[$key] = $source[$key];
            $values['transport'] = 'microsoft_graph_system';
            $values = TenantMailCatalog::validate($values);

            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            try {
                if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actorId, true)) throw new DomainException('Der Audit-Akteur ist nicht mehr als Sysadmin aktiv.');
                $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE')->execute([$tenantId]);
                $this->pdo->prepare('SELECT tenant_id FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE')->execute([$tenantId]);
                $this->pdo->prepare('SELECT tenant_id FROM tenant_mail_m365_connections WHERE tenant_id=? FOR UPDATE')->execute([$tenantId]);
                $before = $this->inspect($tenantCode);
                if (!$before['can_apply'] || $before['state'] !== 'empty') throw new DomainException('Der gesperrte Mailstand hat sich geändert.');

                $update = $this->pdo->prepare('UPDATE tenant_mail_settings SET values_json=?,revision=revision+1 WHERE tenant_id=?');
                $update->execute([json_encode($values, JSON_THROW_ON_ERROR), $tenantId]);
                $connection = $this->pdo->prepare('UPDATE tenant_mail_m365_connections SET client_secret_encrypted=?,access_token_encrypted=?,refresh_token_encrypted=?,token_expires_at=?,connected_email=?,granted_scopes=?,revision=revision+1,connected_at=NOW(6),updated_at=NOW(6) WHERE tenant_id=?');
                $connection->execute([
                    TenantMailOAuthSecret::encrypt($tenantId, 'client_secret', $source['client_secret']),
                    TenantMailOAuthSecret::encrypt($tenantId, 'access_token', $source['access_token']),
                    TenantMailOAuthSecret::encrypt($tenantId, 'refresh_token', $source['refresh_token']),
                    $source['token_expires_at'], $source['connected_email'], $source['granted_scopes'], $tenantId,
                ]);
                if ($connection->rowCount() !== 1) throw new RuntimeException('Microsoft-Verbindungsdatensatz fehlt.');
                $after = $this->inspect($tenantCode);
                if (!$after['can_apply'] || $after['state'] !== 'imported') throw new RuntimeException('Der importierte Mailstand ist nicht vollständig.');
                $audit = $this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,"mail",?,?,?,?)');
                $audit->execute([$tenantId,$actorId,
                    json_encode(['transport'=>'disabled','connected'=>false],JSON_THROW_ON_ERROR),
                    json_encode(['transport'=>'microsoft_graph_system','from_email'=>$source['from_email'],'connected'=>true,'connected_email'=>$source['connected_email'],'credentials_reencrypted'=>true],JSON_THROW_ON_ERROR),
                    'Bestehende Wenzel-Systemmailverbindung in Mandantenprofil übernommen',
                ]);
                $this->pdo->commit();
                return $after + ['mode'=>'apply','changed'=>true,'actor_id'=>$actorId];
            } catch (Throwable $exception) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $exception;
            }
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }

    /** @return array<string,mixed> */
    private function source(bool $includeSecrets): array
    {
        $get = fn(string $key, string $default=''): string => OfferSettingStore::get($this->pdo, $key, $default);
        $source = [
            'transport'=>$get('offer_mail_transport'),
            'from_email'=>$get('offer_mail_from_email'),
            'from_name'=>$get('offer_mail_from_name'),
            'reply_to_email'=>$get('offer_mail_reply_to_email'),
            'archive_bcc'=>$get('offer_mail_archive_bcc'),
            'm365_tenant_id'=>$get('offer_mail_m365_tenant_hint'),
            'm365_client_id'=>$get('offer_mail_m365_client_id'),
            'connected_email'=>$get('offer_mail_m365_connected_email'),
            'token_expires_at'=>(int)$get('offer_mail_m365_token_expires_at','0'),
        ];
        $secretCipher = $get('offer_mail_m365_client_secret_encrypted');
        $access = $get('offer_mail_m365_access_token');
        $refresh = $get('offer_mail_m365_refresh_token');
        $source['has_client_secret'] = $secretCipher !== '' || $get('offer_mail_m365_client_secret') !== '';
        $source['has_access_token'] = $access !== '';
        $source['has_refresh_token'] = $refresh !== '';
        $source['complete'] = $source['transport'] === 'microsoft_graph_system'
            && filter_var($source['from_email'], FILTER_VALIDATE_EMAIL)
            && strcasecmp($source['from_email'], $source['connected_email']) === 0
            && preg_match('/^[0-9a-f-]{36}$/iD',$source['m365_tenant_id'])
            && preg_match('/^[0-9a-f-]{36}$/iD',$source['m365_client_id'])
            && $source['has_client_secret'] && $source['has_access_token'] && $source['has_refresh_token'];
        if ($includeSecrets) {
            if (!$source['complete']) throw new RuntimeException('Die globale Wenzel-Systemmailverbindung ist unvollständig.');
            $source['client_secret'] = M365SystemConnectionService::clientSecret($this->pdo);
            $source['access_token'] = $access;
            $source['refresh_token'] = $refresh;
            $claims = M365TokenCipher::claims($access);
            $source['granted_scopes'] = trim((string)($claims['scp'] ?? TenantM365Connection::scope()));
        }
        return $source;
    }

    /** @return array<string,mixed> */
    private function target(int $tenantId): array
    {
        $statement = $this->pdo->prepare('SELECT m.values_json,m.revision,(m.smtp_password_encrypted IS NOT NULL) has_smtp_secret,(c.client_secret_encrypted IS NOT NULL) has_client_secret,(c.access_token_encrypted IS NOT NULL) has_access_token,(c.refresh_token_encrypted IS NOT NULL) has_refresh_token,c.connected_email FROM tenant_mail_settings m LEFT JOIN tenant_mail_m365_connections c ON c.tenant_id=m.tenant_id WHERE m.tenant_id=?');
        $statement->execute([$tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mailprofil des Primärmandanten fehlt.');
        $row['values'] = TenantMailCatalog::validate(json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR));
        foreach (['has_smtp_secret','has_client_secret','has_access_token','has_refresh_token'] as $key) $row[$key] = (bool)$row[$key];
        $row['connected_email'] = (string)($row['connected_email'] ?? '');
        return $row;
    }

    /** @return array<string,int> */
    private function mailScopes(int $tenantId): array
    {
        $statement = $this->pdo->prepare("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND scope_code IN ('tenders.delivery','tenders.delivery.reconcile') ORDER BY scope_code");
        $statement->execute([$tenantId]);
        $result=[];foreach($statement->fetchAll(PDO::FETCH_ASSOC) as $row)$result[$row['scope_code']] = (int)$row['is_enabled'];
        return $result;
    }

    /** @return array<string,mixed> */
    private function tenant(string $code): array
    {
        $statement=$this->pdo->prepare('SELECT t.id,t.code,t.name,t.entry_domain,t.access_enabled,(p.tenant_id=t.id) primary_tenant FROM app_tenants t LEFT JOIN tenant_operation_primary p ON p.id=1 WHERE t.code=?');
        $statement->execute([$code]);$row=$statement->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Primärmandant nicht gefunden.');
        return ['id'=>(int)$row['id'],'code'=>(string)$row['code'],'name'=>(string)$row['name'],'entry_domain'=>(string)$row['entry_domain'],'access_enabled'=>(int)$row['access_enabled'],'primary'=>(bool)$row['primary_tenant']];
    }
}
