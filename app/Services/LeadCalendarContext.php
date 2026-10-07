<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{LeadMicrosoftBindings,LeadRecordAccess,LeadTenantMode};
use DomainException;
use PDO;

/** A calendar always travels with its exact account and application tenant. */
final class LeadCalendarContext
{
    private function __construct(private readonly PDO $pdo,public readonly int $user,public readonly ?array $binding,private readonly ?int $actor=null) {}

    public static function forBinding(PDO $pdo,int $user,int $binding,?int $actor=null): self
    {
        if (!LeadTenantMode::enabled()) return new self($pdo,$user,null);
        $source=(new LeadMicrosoftBindings($pdo))->requireBinding($binding,user:$user);
        if (!in_array($source['source_kind'],['appointments','leads'],true)) throw new DomainException('Die Zuordnung ist kein Kalender.');
        $context=new self($pdo,$user,$source,$actor);$context->revalidate();return $context;
    }

    public static function forLead(PDO $pdo,array $lead,string $kind,?array $stored=null,bool $existingOnly=false): self
    {
        $user=(int)($stored['responsible_user_id']??$lead['responsible_user_id']??0);
        if (!LeadTenantMode::enabled()) return new self($pdo,$user,null);
        $tenant=(int)($lead['tenant_id']??0);
        if (!$tenant || !$user) throw new DomainException('Mandant oder verantwortlicher Benutzer für den Kalender fehlt.');
        $bindings=new LeadMicrosoftBindings($pdo);
        $saved=(int)($stored!==null?($stored['binding_id']??0):($lead['outlook_binding_id']??0));
        $event=trim((string)($stored!==null?($stored['outlook_event_id']??''):($lead['outlook_event_id']??'')));
        if ($event!=='') {
            if (!$saved) throw new DomainException('Der bestehende Outlook-Termin benötigt eine geprüfte Kontozuordnung.');
            $binding=$bindings->requireBinding($saved,$tenant);
            if(!in_array($binding['source_kind'],['appointments','leads'],true))throw new DomainException('Die gespeicherte Zuordnung ist kein Kalender.');
            $sourceUser=(int)$binding['user_id'];
            $calendar=(string)($stored['calendar_id']??$lead['outlook_calendar_id']??'');
            if ($calendar!==$binding['source_id']) throw new DomainException('Outlook-Termin und Kalenderzuordnung stimmen nicht überein.');
            // A reminder row has its own binding, independent of its parent event.
            if ($stored!==null || $existingOnly || $binding['source_kind']===$kind) return new self($pdo,$sourceUser,$binding);
        }
        return new self($pdo,$user,$bindings->current($user,$tenant,$kind));
    }

    /** Existing events remain with their original account when responsibility changes. */
    public function protectForOwner(array $lead): array
    {
        if (!$this->binding) return $lead;
        $access=new LeadRecordAccess($this->pdo,$this->user,(int)$this->binding['tenant_id']);
        $access->requireRecord((int)$lead['id'],false,true);
        return $access->protect($lead);
    }

    public function revalidate(): void
    {
        if ($this->binding) {
            (new LeadMicrosoftBindings($this->pdo))->requireBinding($this->id(),(int)$this->binding['tenant_id'],$this->user);
            if($this->actor && !(new LeadRecordAccess($this->pdo,$this->actor,(int)$this->binding['tenant_id']))->allowed(true))throw new DomainException('Kein Schreibrecht für diesen Kalender-Mandanten.');
        }
    }

    /** Authorize local import state again inside the transaction that changes it. */
    public function write(callable $callback): mixed
    {
        $owns=!$this->pdo->inTransaction();
        if ($owns) $this->pdo->beginTransaction();
        try {
            $this->revalidate();
            $result=$callback();
            if ($owns) $this->pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($owns && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function id(): int {return (int)($this->binding['id']??0);}
    public function calendar(?int $actor,string $kind): string
    {
        return $this->binding?(string)$this->binding['source_id']:LeadCalendarProvisionService::forBucket($actor,$this->pdo,$this->user,$kind);
    }
    public function name(string $kind): string
    {
        return $this->binding?(string)$this->binding['source_name']:LeadCalendarBucketService::name($kind);
    }
    public function sharedMailbox(): bool
    {
        return ($this->binding['mailbox_context']['graph_user']??'me')!=='me';
    }
    public function calendarUrl(string $calendar): string
    {
        $this->revalidate();
        return LeadMicrosoftMailboxTarget::base($this->binding['mailbox_context']['graph_user']??'me').'/calendars/'.rawurlencode($calendar);
    }
    public function token(): string
    {
        if (!$this->binding) return M365LegacyCalendarConnectionService::accessToken($this->pdo,$this->user);
        $b=(new LeadMicrosoftBindings($this->pdo))->requireBinding($this->id(),(int)$this->binding['tenant_id'],$this->user);
        $scope=$this->sharedMailbox()?'Calendars.ReadWrite.Shared':'Calendars.ReadWrite';
        if (!M365ScopeService::has($b['granted_scopes'],$scope)) throw new DomainException('Dem zugeordneten Konto fehlt der Kalenderzugriff.');
        $token=M365ConnectionTokenService::pinned($this->pdo,$this->user,(int)$b['connection_id'],$b['provider_tenant_id'],$b['provider_user_id']);
        $fresh=(new LeadMicrosoftBindings($this->pdo))->requireBinding($this->id(),(int)$b['tenant_id'],$this->user);
        if (!M365ScopeService::has($fresh['granted_scopes'],$scope)) throw new DomainException('Dem zugeordneten Konto fehlt der Kalenderzugriff.');
        return $token;
    }

    /** Project linked data for the recipient/owner of this external calendar. */
    public static function protectLead(PDO $pdo,array $lead,?int $actor): array
    {
        if (!LeadTenantMode::enabled()) return $lead;
        $tenant=(int)($lead['tenant_id']??0);$responsible=(int)($lead['responsible_user_id']??0);
        $recipient=new LeadRecordAccess($pdo,$responsible,$tenant);
        $recipient->requireRecord((int)$lead['id'],false,true);
        if ($actor) (new LeadRecordAccess($pdo,$actor,$tenant))->requireRecord((int)$lead['id'],false,true);
        return $recipient->protect($lead);
    }

    /** Schema bridge keeps pre-activation Wenzel state in partition zero. */
    public function stateParts(string $table): array
    {
        if (!in_array($table,['lead_calendar_subscriptions','lead_calendar_sync_states','lead_outlook_inbox'],true)) throw new \InvalidArgumentException('Ungültiger Kalenderzustand.');
        if (!DatabaseSchema::hasColumn($this->pdo,$table,'binding_id')) {
            if ($this->binding) throw new DomainException('Das Microsoft-Mandantenschema fehlt.');
            return ['column'=>'','value'=>'','where'=>'','params'=>[]];
        }
        return ['column'=>',binding_id','value'=>','.$this->id(),'where'=>' AND binding_id='.$this->id(),'params'=>[]];
    }
}
