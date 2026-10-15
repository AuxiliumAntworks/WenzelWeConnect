<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantContactScope;
use PDO;

/** Explicit daily-offer override of derived order mail; never changes recipients. */
final class OfferDailyOrderMailService
{
    public const KEY = 'daily_order_mail';

    public static function isDaily(PDO $pdo, int $templateId): bool
    {
        if ($templateId<1 || !DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_layout_key')) return false;
        $q=$pdo->prepare('SELECT pdf_layout_key FROM offer_templates WHERE id=?');
        $q->execute([$templateId]);
        return $q->fetchColumn()==='daily';
    }

    public static function stored(PDO $pdo, int $offerId): ?array
    {
        if ($offerId<1 || !DatabaseSchema::hasColumn($pdo,'offers','contact_pdf_roles_json')) return null;
        $q=$pdo->prepare('SELECT contact_pdf_roles_json FROM offers WHERE id=?');$q->execute([$offerId]);
        $raw=json_decode((string)($q->fetchColumn()?:''),true);
        if (!is_array($raw) || !array_key_exists(self::KEY,$raw)) return null;
        $state=$raw[self::KEY];
        if (!is_array($state) || !is_bool($state['enabled']??null)) throw new \DomainException('Ungültige Tagespreis-Auftragsmail-Auswahl.');
        return $state;
    }

    /** null preserves the original path for historical offers and other templates. */
    public static function forOffer(PDO $pdo, int $offerId): ?array
    {
        $state=self::stored($pdo,$offerId);
        if ($state===null || !DatabaseSchema::hasColumn($pdo,'offers','template_id')) return null;
        $q=$pdo->prepare('SELECT template_id FROM offers WHERE id=?');$q->execute([$offerId]);
        return self::isDaily($pdo,(int)$q->fetchColumn()) ? $state : null;
    }

    /** Use the department's configured mailbox, independently of its staff roles. */
    public static function source(PDO $pdo, ?int $tenant): ?array
    {
        if (!DatabaseSchema::hasColumn($pdo,'wenzel_contact_departments','order_mail_contact_id')) return null;
        if ($tenant===null && TenantContactScope::enabled($pdo)) $tenant=TenantContactScope::legacyTenant($pdo);
        $q=$pdo->prepare('SELECT id,order_mail_contact_id FROM wenzel_contact_departments WHERE name=? AND is_active=1');
        $q->execute(['Vertrieb']);$departments=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($departments)!==1) return null;
        $department=$departments[0];$contactId=(int)$department['order_mail_contact_id'];
        if ($tenant!==null) {
            $q=$pdo->prepare('SELECT order_mail_contact_id FROM tenant_department_contact_settings WHERE tenant_id=? AND department_id=?');
            $q->execute([$tenant,(int)$department['id']]);$contactId=(int)$q->fetchColumn();
        }
        if ($contactId<1 || !OfferContactRoleService::isValid($pdo,$contactId,'mailbox')) return null;
        $sql='SELECT id,email,phone,mobile FROM wenzel_contacts WHERE id=? AND is_active=1';
        if (DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at')) $sql.=' AND deleted_at IS NULL';
        if ($tenant!==null) $sql.=' AND EXISTS(SELECT 1 FROM tenant_contact_settings cs WHERE cs.contact_id=wenzel_contacts.id AND cs.tenant_id='.(int)$tenant.')';
        $q=$pdo->prepare($sql);$q->execute([$contactId]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['email']=strtolower(trim((string)$row['email']));
        if (!filter_var($row['email'],FILTER_VALIDATE_EMAIL)) return null;
        return $row+['department_id'=>(int)$department['id'],'department_name'=>'Vertrieb'];
    }

    public static function form(PDO $pdo, int $offerId, array $offer, array $templates): array
    {
        $daily=[];
        foreach ($templates as $template) if (self::isDaily($pdo,(int)$template['id'])) $daily[]=(int)$template['id'];
        $template=(int)($offer['template_id']??0);
        if (self::isDaily($pdo,$template) && !in_array($template,$daily,true)) $daily[]=$template;
        if (!$daily) return [];
        $source=self::source($pdo,$offerId>0?TenantContactScope::forOffer($pdo,$offerId):null);
        $saved=self::stored($pdo,$offerId);
        $checked=$saved!==null ? $saved['enabled'] : ($offerId===0 && self::isDaily($pdo,$template) && OfferSalesOrderMailService::defaultSelected($pdo,$template));
        if ($checked && $saved!==null && !self::matches($saved,$source)) $checked=false;
        return ['templates'=>$daily,'visible'=>in_array($template,$daily,true),'checked'=>$checked,
            'explicit'=>$offerId>0,'source'=>$source];
    }

    public static function fromPost(PDO $pdo, int $offerId, array $post): ?array
    {
        $previous=self::stored($pdo,$offerId);
        if (!isset($post['offer_daily_order_mail_present'])) return $previous;
        $q=$pdo->prepare('SELECT template_id FROM offers WHERE id=?');$q->execute([$offerId]);
        if (!self::isDaily($pdo,(int)$q->fetchColumn())) return $previous;
        $value=$post['offer_daily_order_mail']??'0';
        if (!in_array($value,['0','1',0,1],true)) throw new OfferCreationTemplateException('Ungültige Tagespreis-Auftragsmail-Auswahl.');
        if ((string)$value==='0') return ['enabled'=>false];
        $source=self::source($pdo,TenantContactScope::forOffer($pdo,$offerId));
        if (!$source || (string)($post['offer_daily_order_mail_contact']??'')!==(string)$source['id']
            || ($post['offer_daily_order_mail_email']??null)!==$source['email']) {
            throw new OfferCreationTemplateException('Die Auftragsmail der Abteilung Vertrieb fehlt oder wurde inzwischen geändert. Bitte die Ansprechpartner-Auswahl neu laden.');
        }
        return ['enabled'=>true,'contact_id'=>(int)$source['id'],'email'=>$source['email']];
    }

    private static function matches(array $state, ?array $source): bool
    {
        return $source!==null && ($state['contact_id']??0)===(int)$source['id'] && ($state['email']??'')===$source['email'];
    }

    public static function rows(PDO $pdo, int $offerId, ?callable $authorize=null): array
    {
        $state=self::forOffer($pdo,$offerId);
        if (!$state || !$state['enabled']) return [];
        $source=self::source($pdo,TenantContactScope::forOffer($pdo,$offerId));
        if (!self::matches($state,$source)) return [];
        if ($authorize!==null) $authorize((int)$source['id']);
        return [['title'=>'Beauftragung','area_name'=>$source['department_name'],'area_id'=>0,
            'phone'=>trim((string)(($source['phone']??'')?:($source['mobile']??''))),
            'email'=>$source['email'],'note'=>'','qr_value'=>'mailto:'.$source['email'],'is_active'=>1,'sort_order'=>10]];
    }
}
