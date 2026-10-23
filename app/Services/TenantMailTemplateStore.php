<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use DomainException;

/** Template content only. Transport credentials and recipients are never inferred from this context. */
final class TenantMailTemplateStore
{
    private static ?\WeakMap $contexts = null;

    public static function catalog(): array
    {
        $fields=[];
        foreach(MailTemplateSettingsService::fields() as $group)foreach($group['fields'] as $key=>$field)$fields[$key]=$field;
        return $fields;
    }

    public static function inheritable(string $key): bool { return !in_array($key,['public_request_request_internal_to','public_request_order_internal_to','public_request_document_order_internal_to'],true); }

    public static function contains(string $key): bool
    {
        static $keys;
        $keys ??= array_fill_keys(array_keys(self::catalog()),true);
        return isset($keys[$key]);
    }

    public static function binding(PDO $pdo): ?array
    {
        if(!DatabaseSchema::tableExists($pdo,'mail_template_binding'))return null;
        $row=$pdo->query('SELECT legacy_tenant_id,is_active FROM mail_template_binding WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function active(PDO $pdo): bool { return (bool)(self::binding($pdo)['is_active']??false); }

    public static function legacyTenantId(PDO $pdo): int { return self::legacyTenant($pdo,self::binding($pdo)); }

    /** Resolve the existing owner before import, without activating or copying templates. */
    private static function legacyTenant(PDO $pdo, ?array $binding): int
    {
        if ($binding !== null) return (int)$binding['legacy_tenant_id'];
        if (!DatabaseSchema::tableExists($pdo, 'tenant_operation_primary') || !DatabaseSchema::tableExists($pdo, 'app_tenants')) return 0;
        $row = $pdo->query("SELECT t.id FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1 WHERE t.code='wenzel'")->fetchColumn();
        return $row === false ? 0 : (int)$row;
    }

    /** Explicit record context, restored even after exceptions in long-running workers. */
    public static function within(PDO $pdo, int $tenant, callable $operation): mixed
    {
        if($tenant<=0)throw new DomainException('Mandantenbezug der Mailvorlage fehlt.');
        self::$contexts ??= new \WeakMap();
        $previous=self::$contexts[$pdo]??null;
        self::$contexts[$pdo]=$tenant;
        try{return $operation();}
        finally{if($previous===null)unset(self::$contexts[$pdo]);else self::$contexts[$pdo]=$previous;}
    }

    public static function explicitTenant(PDO $pdo): ?int { return self::$contexts[$pdo] ?? null; }

    /** Legacy jobs are bound to their imported owner, never to a browser workspace. */
    public static function tenant(PDO $pdo): int
    {
        return (int)(self::$contexts[$pdo]??self::binding($pdo)['legacy_tenant_id']??0);
    }

    public static function submissionDefaults(PDO $pdo,int $tenant,array $tender): array
    {
        $map=['{tender.title}'=>(string)$tender['title'],'{{tender.title}}'=>(string)$tender['title']];
        return ['subject'=>strtr(self::read($pdo,'tender_submission_mail_subject',self::default('tender_submission_mail_subject'),$tenant),$map),
            'body'=>self::read($pdo,'tender_submission_mail_body',self::default('tender_submission_mail_body'),$tenant)];
    }

    /** Legacy price requests can belong to an offer or directly to a customer. */
    public static function relatedTenant(PDO $pdo,array $row): ?int
    {
        if((int)($row['tenant_id']??0)>0)return (int)$row['tenant_id'];
        foreach(['offer_id'=>'offers','customer_id'=>'customers'] as $field=>$table){
            if((int)($row[$field]??0)<=0 || !DatabaseSchema::hasColumn($pdo,$table,'tenant_id'))continue;
            $s=$pdo->prepare('SELECT tenant_id FROM '.$table.' WHERE id=?');$s->execute([(int)$row[$field]]);$tenant=(int)$s->fetchColumn();
            if($tenant>0)return $tenant;
        }
        return self::forRecord($pdo,$row);
    }

    public static function forRecord(PDO $pdo,array $row): ?int
    {
        $tenant=(int)($row['tenant_id']??0);
        return $tenant>0?$tenant:((int)(self::binding($pdo)['legacy_tenant_id']??0)?:null);
    }

    public static function read(PDO $pdo,string $key,string $fallback='',?int $tenant=null): string
    {
        $binding=self::binding($pdo);
        if(!$binding || !(int)$binding['is_active']) {
            // Until activation only the existing legacy path can use the global values.
            if($tenant!==null && $tenant>0 && $tenant!==self::legacyTenant($pdo,$binding))return self::default($key,$fallback);
            $s=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');$s->execute([$key]);$value=$s->fetchColumn();
            return $value!==false&&$value!==null&&$value!==''?(string)$value:$fallback;
        }
        $tenant ??= self::tenant($pdo);
        if($tenant<=0)throw new DomainException('Mandantenbezug der Mailvorlage fehlt.');
        $s=$pdo->prepare('SELECT id FROM app_tenants WHERE id=?');$s->execute([$tenant]);
        if(!$s->fetchColumn())throw new DomainException('Mandant der Mailvorlage nicht gefunden.');
        $own=self::set($pdo,$tenant)['values'];
        if(array_key_exists($key,$own))return $own[$key]===null?$fallback:(string)$own[$key];
        if(!self::inheritable($key))return '';
        $base=self::set($pdo,0)['values'];
        return array_key_exists($key,$base)?(string)$base[$key]:self::default($key,$fallback);
    }

    public static function default(string $key,string $fallback=''): string
    {
        if($key==='public_request_customer_subject')return 'Ihre {request.kind} – {request.token}';
        $value=(string)(self::catalog()[$key]['default']??$fallback);
        return str_replace(['Wenzel Angebots- und Kalkulationstool','Wenzel Logistics','Wenzel Kalkulation','WENZEL WeConnect','Wenzel WeConnect'],['WeConnect','Ihr WeConnect-Team','WeConnect','WeConnect','WeConnect'],$value);
    }

    public static function set(PDO $pdo,int $tenant,bool $lock=false): array
    {
        $s=$pdo->prepare('SELECT values_json,revision FROM tenant_mail_templates WHERE tenant_id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        return ['values'=>$row?json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR):[],'revision'=>(int)($row['revision']??0)];
    }
}
