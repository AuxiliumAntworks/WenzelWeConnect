<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantContactScope;
use PDO;

/** Additional sales-department order contacts. Never changes recipients or assignments. */
final class OfferSalesOrderMailService
{
    public const KEY = 'sales_order_mails';
    public const POSITIONS = ['booking'=>'Unter Beauftragung', 'cover'=>'Deckblatt: zwischen Innendienst und Kundenbetreuer'];

    public static function candidates(PDO $pdo, ?int $tenant): array
    {
        if (!DatabaseSchema::hasColumn($pdo,'wenzel_contact_departments','order_mail_contact_id')) return [];
        $role=OfferContactRoleService::conditions($pdo,'sales','wc');
        $sql='SELECT wc.id FROM wenzel_contacts wc '.$role['joins'].' WHERE wc.is_active=1 AND '.$role['where'].TenantContactScope::optionPredicate($pdo,$tenant);
        $ids=array_map('intval',$pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
        $contexts=OfferContactAreaService::orderMailContextsForDispatchers($pdo,$ids,false,[],$tenant);
        $rows=[];
        foreach ($contexts as $row) {
            $id=(int)$row['id'];
            if (!OfferContactRoleService::isValid($pdo,$id,'mailbox')) continue;
            if (DatabaseSchema::hasColumn($pdo,'wenzel_contacts','deleted_at')) {
                $q=$pdo->prepare('SELECT deleted_at FROM wenzel_contacts WHERE id=?');$q->execute([$id]);
                if ($q->fetchColumn()!==null) continue;
            }
            if ($tenant!==null) {
                // A broken cross-tenant department link is not a candidate, even for sysadmin.
                $q=$pdo->prepare('SELECT 1 FROM tenant_contact_settings WHERE tenant_id=? AND contact_id=?');$q->execute([$tenant,$id]);
                if (!$q->fetchColumn()) continue;
            }
            $email=strtolower(trim((string)$row['email']));
            if (!filter_var($email,FILTER_VALIDATE_EMAIL)) continue;
            $row['email']=$email;$rows[$id]=$row;
        }
        return $rows;
    }

    public static function position(PDO $pdo, int $offerId): string
    {
        if (!DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_sales_order_mail_position') || !DatabaseSchema::hasColumn($pdo,'offers','template_id')) return 'booking';
        $q=$pdo->prepare('SELECT t.pdf_sales_order_mail_position FROM offers o JOIN offer_templates t ON t.id=o.template_id WHERE o.id=?');$q->execute([$offerId]);
        $value=$q->fetchColumn();
        if ($value===null || $value===false) return 'booking';
        if (!array_key_exists($value,self::POSITIONS)) throw new \DomainException('Ungültige Auftragsmail-Position.');
        return $value;
    }

    public static function coverEmails(PDO $pdo,int $offerId,?callable $authorize=null,?array $automaticRows=null): array
    {
        $daily=OfferDailyOrderMailService::forOffer($pdo,$offerId);
        if ($daily!==null) {
            if (self::position($pdo,$offerId)!=='cover') return [];
            if (!$daily['enabled'] && $automaticRows===null) {
                $tenant=TenantContactScope::forOffer($pdo,$offerId);
                $allowGlobal=$tenant===null;
                if ($tenant!==null) {
                    $q=$pdo->prepare('SELECT code FROM app_tenants WHERE id=?');$q->execute([$tenant]);
                    $allowGlobal=$q->fetchColumn()==='wenzel';
                }
                $automaticRows=OfferContactDataService::bookingRowsForPdf($offerId,$pdo,$authorize,$allowGlobal);
            }
            $rows=$daily['enabled'] ? OfferDailyOrderMailService::rows($pdo,$offerId,$authorize) : $automaticRows;
            return array_values(array_unique(array_filter(array_column($rows,'email'))));
        }
        return array_column(self::appendForPdf($pdo,$offerId,[],$authorize,'cover'),'email');
    }

    public static function stored(PDO $pdo, int $offerId): array
    {
        if ($offerId<1 || !DatabaseSchema::hasColumn($pdo,'offers','contact_pdf_roles_json')) return [];
        $q=$pdo->prepare('SELECT contact_pdf_roles_json FROM offers WHERE id=?');$q->execute([$offerId]);
        $data=json_decode((string)($q->fetchColumn()?:''),true);
        return is_array($data[self::KEY]??null)?$data[self::KEY]:[];
    }

    public static function defaultSelected(PDO $pdo, int $templateId): bool
    {
        if ($templateId<1 || !DatabaseSchema::hasColumn($pdo,'offer_templates','pdf_sales_order_mail_default')) return false;
        $q=$pdo->prepare('SELECT pdf_sales_order_mail_default FROM offer_templates WHERE id=?');$q->execute([$templateId]);
        return (int)$q->fetchColumn()===1;
    }

    public static function forForm(PDO $pdo, int $offerId, array $offer): array
    {
        $tenant=$offerId>0?TenantContactScope::forOffer($pdo,$offerId):null;
        if ($tenant===null && TenantContactScope::enabled($pdo)) $tenant=TenantContactScope::legacyTenant($pdo);
        $state=self::stored($pdo,$offerId);
        $default=self::defaultSelected($pdo,(int)($offer['template_id']??0));
        $choices=[];
        foreach(self::candidates($pdo,$tenant) as $id=>$row) {
            $saved=$state[$id]??null;
            $row['selected']=is_array($saved)?(($saved['email']??'')===$row['email'] && ($saved['selected']??false)===true):$default;
            $row['explicit']=is_array($saved);
            $choices[]=$row;
        }
        return $choices;
    }

    public static function fromPost(PDO $pdo,int $offerId,array $post): array
    {
        $state=self::stored($pdo,$offerId);
        if (!isset($post['offer_sales_order_mail_present'])) return $state;
        $seen=is_array($post['offer_sales_order_mail_seen']??null)?$post['offer_sales_order_mail_seen']:[];
        $selected=is_array($post['offer_sales_order_mail']??null)?$post['offer_sales_order_mail']:[];
        foreach(self::candidates($pdo,TenantContactScope::forOffer($pdo,$offerId)) as $id=>$row) {
            // Old forms cannot adopt a replacement address they have never displayed.
            if (($seen[$id]??null)!==$row['email']) continue;
            $state[$id]=['email'=>$row['email'],'selected'=>($selected[$id]??null)===$row['email']];
        }
        return $state;
    }

    public static function appendForPdf(PDO $pdo,int $offerId,array $rows,?callable $authorize=null,string $destination='booking'): array
    {
        if (self::position($pdo,$offerId)!==$destination) return $rows;
        $state=self::stored($pdo,$offerId);
        if (!$state) return $rows; // No silent change of historical offers.
        $seen=array_fill_keys(array_map('strtolower',array_column($rows,'email')),true);
        $added=[];
        foreach(self::candidates($pdo,TenantContactScope::forOffer($pdo,$offerId)) as $id=>$row) {
            $saved=$state[$id]??null;
            if (!is_array($saved) || ($saved['email']??'')!==$row['email'] || ($saved['selected']??false)!==true) continue;
            if ($authorize!==null) $authorize($id);
            if (isset($seen[$row['email']])) continue;
            $seen[$row['email']]=true;
            $added[]=['title'=>'Beauftragung','area_name'=>$row['department_name'],'area_id'=>0,'phone'=>trim((string)(($row['phone']??'')?:($row['mobile']??''))),
                'email'=>$row['email'],'note'=>'','qr_value'=>'mailto:'.$row['email'],'is_active'=>1,'sort_order'=>10+count($rows)+count($added)];
        }
        if (!$added) return $rows;
        // Keep department-specific missing contacts; remove only the generic empty fallback.
        $rows=array_values(array_filter($rows,static fn(array $row):bool=>!isset($row['fallback_text']) || trim((string)($row['area_name']??''))!==''));
        return array_merge($rows,$added);
    }
}
