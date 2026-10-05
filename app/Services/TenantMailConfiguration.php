<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantMailCatalog;
use PDO;
use DomainException;

/** Mail appearance and policy. Transport and secrets remain in the existing tenant profiles. */
final class TenantMailConfiguration
{
    public const DEFAULTS = [
        'offer_mail_font_size_pt'=>'10.5', 'system_mail_template_enabled'=>'1',
        'system_mail_template_logo_url'=>'', 'system_mail_template_logo_height'=>'64',
        'system_mail_template_primary'=>'#82BC21', 'system_mail_template_footer'=>'',
        'offer_mail_reply_to_mode'=>'user', 'offer_mail_user_copy_enabled'=>'1',
        'offer_mail_user_copy_subject_prefix'=>'Kundenmail: ', 'offer_mail_signature_enabled'=>'1',
        'offer_mail_signature_text'=>'', 'offer_mail_signature_logo_url'=>'', 'offer_mail_signature_logo_height'=>'52',
        'offer_customer_reminder_enabled'=>'0', 'offer_customer_reminder_default_days'=>'5', 'offer_customer_reminder_repeat_days'=>'0',
        'offer_sales_reminder_enabled'=>'1', 'offer_sales_reminder_default_days'=>'7', 'offer_sales_reminder_repeat_days'=>'0',
        'offer_mail_test_mode'=>'0', 'tender_final_documents_link_valid_days'=>'14',
    ];
    // Historic recipient fallback belongs only to the imported owner, never to shared defaults.
    public const PRIVATE_DEFAULTS = ['public_request_internal_to'=>''];
    public const GENERAL_PROFILE_FIELDS = ['offer_mail_from_name','offer_mail_from_email','offer_mail_reply_to_email','offer_mail_archive_bcc'];
    public const PROFILE = [
        'offer_mail_transport'=>'transport', 'offer_mail_from_email'=>'from_email', 'offer_mail_from_name'=>'from_name',
        'offer_mail_reply_to_email'=>'reply_to_email', 'offer_mail_archive_bcc'=>'archive_bcc',
        'offer_mail_smtp_host'=>'smtp_host', 'offer_mail_smtp_port'=>'smtp_port', 'offer_mail_smtp_encryption'=>'smtp_encryption',
        'offer_mail_smtp_username'=>'smtp_username', 'offer_mail_smtp_helo'=>'smtp_helo', 'offer_mail_smtp_timeout'=>'smtp_timeout',
        'offer_mail_m365_tenant_hint'=>'m365_tenant_id', 'offer_mail_m365_client_id'=>'m365_client_id',
    ];
    public static function binding(PDO $pdo): ?array
    {
        if (!DatabaseSchema::tableExists($pdo,'tenant_mail_configuration_binding')) return null;
        return $pdo->query('SELECT legacy_tenant_id,is_active FROM tenant_mail_configuration_binding WHERE id=1')->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public static function active(PDO $pdo): bool { return (bool)(self::binding($pdo)['is_active']??false); }
    public static function contains(string $key): bool
    {
        return array_key_exists($key,self::DEFAULTS) || array_key_exists($key,self::PRIVATE_DEFAULTS) || isset(self::PROFILE[$key]) || $key==='offer_mail_m365_connected_email';
    }
    public static function tenant(PDO $pdo): int
    {
        return TenantMailTemplateStore::explicitTenant($pdo) ?? (int)(self::binding($pdo)['legacy_tenant_id']??0);
    }
    public static function set(PDO $pdo,int $tenant,bool $lock=false): array
    {
        $s=$pdo->prepare('SELECT values_json,revision FROM tenant_mail_configuration WHERE tenant_id=?'.($lock?' FOR UPDATE':''));
        $s->execute([$tenant]);$r=$s->fetch(PDO::FETCH_ASSOC);
        return ['values'=>$r?json_decode($r['values_json'],true,512,JSON_THROW_ON_ERROR):[], 'revision'=>(int)($r['revision']??0)];
    }
    public static function read(PDO $pdo,string $key,string $fallback='',?int $tenant=null): string
    {
        $tenant ??= self::tenant($pdo);
        if ($tenant<0) throw new DomainException('Ungültiger Mailmandant.');
        if (isset(self::PROFILE[$key])) {
            if ($tenant===0) return TenantMailCatalog::defaults()[self::PROFILE[$key]];
            $s=$pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);$raw=$s->fetchColumn();
            $v=$raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):TenantMailCatalog::defaults();
            return (string)($v[self::PROFILE[$key]]??TenantMailCatalog::defaults()[self::PROFILE[$key]]);
        }
        if ($key==='offer_mail_m365_connected_email') {
            $s=$pdo->prepare('SELECT connected_email FROM tenant_mail_m365_connections WHERE tenant_id=?');$s->execute([$tenant]);return (string)($s->fetchColumn()?:'');
        }
        $own=self::set($pdo,$tenant)['values'];$base=self::set($pdo,0)['values'];
        // Imported absent values retain the consumer's historic fallback; explicit empty values remain empty.
        if (array_key_exists($key,$own)) return $own[$key]===null?$fallback:(string)$own[$key];
        if(array_key_exists($key,self::PRIVATE_DEFAULTS))return self::PRIVATE_DEFAULTS[$key];
        return (string)($base[$key]??self::DEFAULTS[$key]??$fallback);
    }
}
