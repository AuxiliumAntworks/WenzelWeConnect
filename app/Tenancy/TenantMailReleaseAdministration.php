<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Reviewed mail-only opt-in. Does not alter access_enabled, roles, scopes or domains. */
final class TenantMailReleaseAdministration
{
    public function __construct(private readonly PDO $pdo) {}

    public function inspect(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT id,code,access_enabled FROM app_tenants WHERE id=?');$s->execute([$tenant]);
        $target=$s->fetch(PDO::FETCH_ASSOC);
        if (!$target) throw new DomainException('Mandant fehlt.');
        $admin=$this->pdo->query('SELECT t.id,t.entry_domain,t.access_enabled FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$admin || (int)$admin['access_enabled']!==1 || (int)$admin['id']===$tenant) throw new DomainException('Aktive getrennte Hauptverwaltung fehlt.');
        $domain=TenantDomain::normalize((string)$admin['entry_domain']);
        // GM-5 (28.11.2026): keine fest eingetragene Mandantendomain mehr. Dass die Verwaltungsdomain nicht die des
        // freizugebenden Mandanten ist, sichern die getrennten IDs oben und der eindeutige Index uq_app_tenants_entry_domain.
        if (!$domain) throw new DomainException('Erreichbare Verwaltungsdomain fehlt.');
        foreach (['tenant_mail_configuration_binding','mail_template_binding'] as $table) {
            if ((int)$this->pdo->query('SELECT is_active FROM '.$table.' WHERE id=1')->fetchColumn()!==1) throw new DomainException('Mandantenfähige Maileinstellungen und Vorlagen müssen zuerst aktiv sein.');
        }
        $s=$this->pdo->prepare('SELECT m.values_json,m.revision,c.client_secret_encrypted,c.access_token_encrypted,c.refresh_token_encrypted,c.connected_email,c.granted_scopes FROM tenant_mail_settings m LEFT JOIN tenant_mail_m365_connections c ON c.tenant_id=m.tenant_id WHERE m.tenant_id=?');
        $s->execute([$tenant]);$profile=$s->fetch(PDO::FETCH_ASSOC);
        if (!$profile) throw new DomainException('Eigenes Mailprofil fehlt.');
        $values=TenantMailCatalog::validate(json_decode($profile['values_json'],true,512,JSON_THROW_ON_ERROR));
        if ($values['transport']!=='microsoft_graph_system' || $values['m365_client_id']==='' || $values['m365_tenant_id']==='' || $values['from_email']==='') throw new DomainException('Eigenes Microsoft-Mailprofil ist nicht vollständig.');
        if (empty($profile['client_secret_encrypted']) || TenantMailOAuthSecret::decrypt($tenant,'client_secret',$profile['client_secret_encrypted'])==='') throw new DomainException('Mandanteneigenes Client Secret fehlt.');
        $connected=!empty($profile['access_token_encrypted'])&&!empty($profile['refresh_token_encrypted']);
        if ($connected) {
            foreach (['access_token','refresh_token'] as $purpose) TenantMailOAuthSecret::decrypt($tenant,$purpose,$profile[$purpose.'_encrypted']);
            $connected=\App\Services\MailAddressService::validOrEmpty((string)$profile['connected_email'])!==''
                && \App\Services\M365ScopeService::has((string)$profile['granted_scopes'],'Mail.Send')
                && (strcasecmp($values['from_email'],(string)$profile['connected_email'])===0 || \App\Services\M365ScopeService::has((string)$profile['granted_scopes'],'Mail.Send.Shared'));
        }
        $release=(new TenantMailRelease($this->pdo))->record($tenant);
        return ['tenant_id'=>$tenant,'tenant_code'=>$target['code'],'access_enabled'=>(int)$target['access_enabled'],
            'mail_enabled'=>(bool)($release['is_enabled']??false),'mail_revision'=>(int)$profile['revision'],
            'admin_tenant_id'=>(int)$admin['id'],'callback_domain'=>$domain,'redirect_uri'=>'https://'.$domain.TenantM365Connection::CALLBACK,
            'microsoft_connected'=>$connected,'external_connection_verified'=>false,
            'sender_relation'=>$connected?(strcasecmp($values['from_email'],(string)$profile['connected_email'])===0?'personal':'shared_permission_check_on_send'):'not_connected',
            'next_step'=>$connected?'Autorisierter Versandtest offen':'Systemmail mit dem für das Absenderpostfach berechtigten Microsoft-Konto verbinden'];
    }

    public function change(int $actor,int $tenant,int $expectedRevision,bool $enable,string $expectedDomain): array
    {
        if ($this->pdo->inTransaction()) throw new RuntimeException('Mailfreigabe benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $s=$this->pdo->prepare('SELECT id,access_enabled FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);$target=$s->fetch(PDO::FETCH_ASSOC);
            if (!$target || (int)$target['access_enabled']!==0) throw new DomainException('Diese Freigabe gilt ausschließlich für operativ gesperrte Mandanten.');
            $s=$this->pdo->prepare('SELECT revision FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);$revision=$s->fetchColumn();
            if ($revision===false || (int)$revision!==$expectedRevision) throw new DomainException('Mailprofil wurde inzwischen geändert. Prüfmodus erneut ausführen.');
            $gate=new TenantMailRelease($this->pdo);$before=$gate->record($tenant,true);
            if ($enable) {
                $report=$this->inspect($tenant);
                if ($expectedDomain!==$report['callback_domain']) throw new DomainException('Verwaltungsdomain stimmt nicht mit der geprüften Rücksprungadresse überein.');
                $admin=$report['admin_tenant_id'];$domain=$report['callback_domain'];
            } else {
                // Revocation also works with broken credentials or a changed admin domain.
                if (!$before) throw new DomainException('Keine separate Mailfreigabe vorhanden.');
                $admin=(int)$before['admin_tenant_id'];$domain=$before['callback_domain'];
            }
            $changed=!$before || (int)$before['is_enabled']!==(int)$enable || (int)$before['admin_tenant_id']!==$admin || $before['callback_domain']!==$domain;
            if ($changed) {
                $s=$this->pdo->prepare('INSERT INTO tenant_mail_releases(tenant_id,is_enabled,admin_tenant_id,callback_domain,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),admin_tenant_id=VALUES(admin_tenant_id),callback_domain=VALUES(callback_domain),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW(6)');
                $s->execute([$tenant,(int)$enable,$admin,$domain,$actor]);
                // Invalidate pending OAuth states and open transport forms without changing values.
                $this->pdo->prepare('UPDATE tenant_mail_settings SET revision=revision+1 WHERE tenant_id=?')->execute([$tenant]);
                $after=$gate->record($tenant,true);
                $this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,"mail",?,?,?,?)')->execute([$tenant,$actor,json_encode($before??[],JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$enable?'Separate Mailfreigabe aktiviert':'Separate Mailfreigabe deaktiviert']);
            }
            $this->pdo->commit();
            return ['changed'=>$changed,'tenant_id'=>$tenant,'mail_enabled'=>$enable,'mail_revision'=>$expectedRevision+(int)$changed,'other_operations_changed'=>false];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
