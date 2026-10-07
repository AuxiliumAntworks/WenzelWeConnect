<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadMicrosoftBindings,PermissionConflict,TenantRegistry,UserTenantAssignment};
use DomainException;
use PDO;

/** Read Microsoft metadata before the user-save transaction; never sends events or mail. */
final class UserMicrosoftAssignmentService
{
    public function __construct(private readonly PDO $pdo) {}

    public function catalog(int $actor,int $user,int $connection,int $mailbox=0): array
    {
        (new TenantRegistry($this->pdo))->authorize($actor);
        $bindings=new LeadMicrosoftBindings($this->pdo);
        $c=$bindings->connection($user,$connection);
        $access=M365ConnectionTokenService::pinned($this->pdo,$user,$connection,$c['tenant_id'],$c['microsoft_user_id']);
        $target=$mailbox>0?(new LeadMicrosoftMailboxTarget($this->pdo))->resolve($user,$connection,$mailbox,$access):null;
        $base=LeadMicrosoftMailboxTarget::base($target['graph_user']??'me');
        $url=$base.'/calendars?$select=id,name,canEdit,owner';
        $calendars=[];$all=[];$pages=0;
        do {
            if (!str_starts_with($url,'https://graph.microsoft.com/v1.0/')) throw new DomainException('Ungültige Microsoft-Kalenderantwort.');
            $response=GraphClient::request('GET',$url,$access);
            foreach ($response['value']??[] as $calendar) {
                if (empty($calendar['id'])) continue;
                $owner=mb_strtolower(trim((string)($calendar['owner']['address']??($target['mailbox_address']??$c['microsoft_email']))));
                if ($target && $owner!==$target['mailbox_address']) continue;
                $all[(string)$calendar['id']]=$calendar;
                if (empty($calendar['canEdit'])) continue;
                $calendars[(string)$calendar['id']]=['id'=>(string)$calendar['id'],'name'=>(string)($calendar['name']??''),'owner'=>$owner];
            }
            $url=(string)($response['@odata.nextLink']??'');
        } while ($url!=='' && ++$pages<100);
        if ($url!=='') throw new DomainException('Die Kalenderliste konnte nicht vollständig geladen werden.');
        $s=$this->pdo->prepare('SELECT id,mailbox_address,display_name,mailbox_type,can_read,is_enabled,verification_status FROM user_m365_mailboxes WHERE connection_id=? AND is_enabled=1 AND can_read=1');$s->execute([$connection]);
        $fresh=$bindings->connection($user,$connection);
        if ($c['tenant_id']!==$fresh['tenant_id'] || $c['microsoft_user_id']!==$fresh['microsoft_user_id']) throw new PermissionConflict('Das Microsoft-Konto wurde inzwischen geändert.');
        (new TenantRegistry($this->pdo))->authorize($actor);
        return ['connection'=>$c,'calendars'=>array_values($calendars),'all_calendars'=>array_values($all),'mailboxes'=>$s->fetchAll(PDO::FETCH_ASSOC),'target'=>$target];
    }

    public static function selection(array $rows): array
    {
        $selection=[];
        foreach ($rows as $row) {
            $t=(int)$row['tenant_id'];$selection[$t]['connection_id']=(int)$row['connection_id'];
            $selection[$t][$row['source_kind']]=$row['source_kind']==='mailbox'?(string)$row['mailbox_id']:(string)$row['source_id'];
        }
        ksort($selection);foreach($selection as &$row){$row+=['appointments'=>'','leads'=>'','mailbox'=>''];ksort($row);}unset($row);
        return $selection;
    }

    /** null means unchanged: disconnected accounts do not block unrelated user edits. */
    public function prepare(int $actor,int $user,string $expected,array $input): ?array
    {
        (new TenantRegistry($this->pdo))->authorize($actor);
        $bindings=new LeadMicrosoftBindings($this->pdo);$before=$bindings->snapshot($user);
        if (!hash_equals(UserTenantAssignment::version($before),$expected)) throw new PermissionConflict('Die Microsoft-Zuordnung wurde inzwischen geändert. Bitte neu laden.');
        $requested=[];
        foreach ($input as $tenant=>$row) {
            if (!ctype_digit((string)$tenant) || (int)$tenant<1 || !is_array($row)) throw new DomainException('Ungültige Microsoft-Zuordnung.');
            $connection=filter_var($row['connection_id']??0,FILTER_VALIDATE_INT);
            if ($connection===false || $connection<0) throw new DomainException('Ungültiges Microsoft-Konto.');
            if (!$connection) continue;
            $requested[(int)$tenant]=['connection_id'=>$connection];
            foreach (LeadMicrosoftBindings::KINDS as $kind) {
                $value=$row[$kind]??'';
                if (!is_string($value) || strlen($value)>1024) throw new DomainException('Ungültige Microsoft-Auswahl.');
                $requested[(int)$tenant][$kind]=trim($value);
            }
            if ($requested[(int)$tenant]['appointments']==='' || $requested[(int)$tenant]['leads']==='') throw new DomainException('Bitte die beiden Kalender für Termine und übrige Leads auswählen.');
            ksort($requested[(int)$tenant]);
        }
        ksort($requested);
        if ($requested===self::selection($before)) return null;
        $catalogs=[];$sources=[];
        foreach ($requested as $tenant=>$row) {
            if ((self::selection($before)[$tenant]??null)===$row) {
                foreach ($before as $old) if ((int)$old['tenant_id']===$tenant) $sources[]=$old+['retained_binding_id'=>(int)$old['binding_id']];
                continue;
            }
            $connection=$row['connection_id'];
            $scoped=(new LeadMicrosoftMailboxTarget($this->pdo))->installed();
            if ($scoped && (int)$row['mailbox']<1) throw new DomainException('Bitte das Postfach für diesen Mandanten auswählen.');
            $cacheKey=$connection.':'.($scoped?$row['mailbox']:'legacy');
            $catalog=$catalogs[$cacheKey]??=$this->catalog($actor,$user,$connection,$scoped?(int)$row['mailbox']:0);
            $c=$catalog['connection'];
            foreach (LeadMicrosoftBindings::KINDS as $kind) {
                if ($row[$kind]==='') continue;
                $source=null;
                if ($kind==='mailbox') {
                    foreach ($catalog['mailboxes'] as $box) if ((string)$box['id']===$row[$kind]) $source=['source_id'=>mb_strtolower($box['mailbox_address']),'source_name'=>$box['mailbox_address'],'owner'=>mb_strtolower($box['mailbox_address']),'mailbox_id'=>(int)$box['id']];
                } else {
                    foreach ($catalog['calendars'] as $cal) if ($cal['id']===$row[$kind]) $source=['source_id'=>$cal['id'],'source_name'=>$cal['name'],'owner'=>$cal['owner']];
                }
                if (!$source) throw new DomainException('Die gewählte Microsoft-Quelle ist in diesem Konto nicht verfügbar.');
                $sources[]=$source+['mailbox_context'=>$catalog['target'],'tenant_id'=>$tenant,'source_kind'=>$kind,'connection_id'=>$connection,'provider_tenant_id'=>$c['tenant_id'],'provider_user_id'=>$c['microsoft_user_id']];
            }
        }
        return $sources;
    }
}
