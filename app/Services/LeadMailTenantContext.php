<?php
declare(strict_types=1);
namespace App\Services;
use App\Tenancy\{LeadMicrosoftBindings,LeadRecordAccess,LeadTenantMode};
use PDO;
use RuntimeException;

final class LeadMailTenantContext
{
    public readonly LeadRecordAccess $access;
    private function __construct(private readonly PDO $pdo,public readonly array $binding)
    {
        $this->access=new LeadRecordAccess($pdo,(int)$binding['user_id'],(int)$binding['tenant_id']);
    }

    public static function resolve(PDO $pdo,int $user,int $connection,int $mailbox): ?self
    {
        if(!LeadTenantMode::enabled())return null;
        $s=$pdo->prepare("SELECT b.id FROM tenant_lead_microsoft_defaults d JOIN tenant_lead_microsoft_bindings b ON b.id=d.binding_id WHERE b.user_id=? AND b.connection_id=? AND b.mailbox_id=? AND d.source_kind='mailbox' AND b.is_enabled=1");
        $s->execute([$user,$connection,$mailbox]);$ids=$s->fetchAll(PDO::FETCH_COLUMN);
        if(count($ids)!==1)throw new RuntimeException('Dieses Postfach ist keinem eindeutigen Lead-Mandanten zugeordnet.');
        $binding=(new LeadMicrosoftBindings($pdo))->requireBinding((int)$ids[0],user:$user,kind:'mailbox');
        // Fachbereich Leads (25.11.2026): in a further tenant's workspace only mailboxes bound to that tenant.
        $request=\App\Tenancy\TenantRequestContext::current();
        if($request!==null && !$request['legacy_owner'] && (int)$binding['tenant_id']!==(int)$request['tenant'])throw new RuntimeException('Dieses Postfach ist einem anderen Mandanten zugeordnet. Bitte zuerst den Mandanten wechseln.');
        $context=new self($pdo,$binding);$context->revalidate();return $context;
    }

    public function revalidate(): void
    {
        $b=(new LeadMicrosoftBindings($this->pdo))->requireBinding((int)$this->binding['id'],$this->access->tenant,$this->access->actor,'mailbox');
        $s=$this->pdo->prepare('SELECT mailbox_address FROM user_m365_mailboxes WHERE id=? AND connection_id=? AND can_read=1 AND is_enabled=1'.($this->pdo->inTransaction()?' FOR UPDATE':''));
        $s->execute([$b['mailbox_id'],$b['connection_id']]);$address=$s->fetchColumn();
        if(!$address || mb_strtolower(trim($address))!==$b['source_id'])throw new RuntimeException('Das zugeordnete Postfach ist nicht mehr verfügbar.');
        $mailbox=M365MailboxService::find($this->pdo,$this->access->actor,(int)$b['mailbox_id']);
        if(!$mailbox || !M365MailboxService::canRead($mailbox))throw new RuntimeException('Der Microsoft-Lesezugriff auf das zugeordnete Postfach fehlt.');
    }

    public function token(): string
    {
        $this->revalidate();$b=$this->binding;
        $token=M365ConnectionTokenService::pinned($this->pdo,$this->access->actor,(int)$b['connection_id'],$b['provider_tenant_id'],$b['provider_user_id']);
        $this->revalidate();return $token;
    }

    public function reference(string $original): string
    {
        return 'mail_binding:'.(int)$this->binding['id'].':'.hash('sha256',$original);
    }

    public function existing(string $original,bool $write=false): int
    {
        $this->revalidate();
        $filter=$this->access->filter($write,true);
        $s=$this->pdo->prepare('SELECT l.id FROM leads l WHERE l.source="outlook_mail" AND l.source_reference IN (:original,:bound) AND '.$filter['where'].' ORDER BY l.id LIMIT 1'.($write?' FOR UPDATE':''));
        $s->execute([':original'=>$original,':bound'=>$this->reference($original)]+$filter['params']);
        return (int)$s->fetchColumn();
    }
}
