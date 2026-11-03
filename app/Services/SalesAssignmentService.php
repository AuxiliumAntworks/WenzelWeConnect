<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use App\Core\DatabaseSchema;

/** Only trusted permissions and customer defaults may change sales assignments. */
final class SalesAssignmentService
{
    public static function customerSalesId(PDO $pdo, int $customerId): int
    {
        if ($customerId < 1 || !DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')) { return 0; }
        $stmt=$pdo->prepare('SELECT default_sales_contact_id FROM customers WHERE id=:id');
        $stmt->execute([':id'=>$customerId]);
        return (int)$stmt->fetchColumn();
    }
    public static function offerSalesIds(PDO $pdo, int $offerId): array
    {
        if ($offerId < 1 || !DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) { return []; }
        $stmt=$pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="sales" ORDER BY contact_id');
        $stmt->execute([':id'=>$offerId]);
        return array_values(array_unique(array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }
    public static function validIds(PDO $pdo, array $ids): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id): bool=>$id>0)));
        foreach ($ids as $id) {
            if (!OfferContactRoleService::isValid($pdo,$id,'sales')) { throw new RuntimeException('Bitte einen aktiven Kundenbetreuer auswählen.'); }
        }
        sort($ids); return $ids;
    }
    public static function saveCustomer(PDO $pdo, int $customerId, int $salesId, bool $canManage): void
    {
        if (!$canManage) { throw new RuntimeException('Keine Berechtigung zum Ändern des Kundenbetreuers.'); }
        self::validIds($pdo,[$salesId]);
        $stmt=$pdo->prepare('UPDATE customers SET default_sales_contact_id=:sales WHERE id=:id');
        $stmt->execute([':sales'=>$salesId>0?$salesId:null,':id'=>$customerId]);
        \App\Tenancy\TenantLegacyCustomerMirror::sync($pdo,[$customerId]);
    }
    public static function saveOffer(PDO $pdo, int $offerId, array $ids, bool $canManage): void
    {
        if (!$canManage) { throw new RuntimeException('Keine Berechtigung zum Ändern des Kundenbetreuers.'); }
        $ids=self::validIds($pdo,$ids);
        if (!DatabaseSchema::tableExists($pdo,'offer_contact_assignments')) { throw new RuntimeException('Angebotszuordnungen sind noch nicht eingerichtet.'); }
        $owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
        try {
            $lock=$pdo->prepare('SELECT id FROM offers WHERE id=:id FOR UPDATE');$lock->execute([':id'=>$offerId]);
            if(!$lock->fetchColumn())throw new RuntimeException('Angebot nicht gefunden.');
            $visibility=DatabaseSchema::hasColumn($pdo,'offer_contact_assignments','show_on_pdf')?'show_on_pdf':(DatabaseSchema::hasColumn($pdo,'offer_contact_assignments','show_on_offer')?'show_on_offer':'1');
            $previous=$pdo->prepare('SELECT contact_id,'.$visibility.' AS visible FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="sales"');
            $previous->execute([':id'=>$offerId]);$previousPdf=[];
            foreach ($previous->fetchAll(PDO::FETCH_ASSOC) as $row) { $previousPdf[(int)$row['contact_id']]=(int)$row['visible']; }
            $pdo->prepare('DELETE FROM offer_contact_assignments WHERE offer_id=:id AND assignment_role="sales"')->execute([':id'=>$offerId]);
            $columns=['offer_id','contact_id','assignment_role'];$values=[':offer_id',':contact_id',"'sales'"];
            foreach(['sort_order'=>'20','show_on_offer'=>':visible_offer','show_on_pdf'=>':visible_pdf','created_at'=>'NOW()'] as $column=>$value) {
                if(DatabaseSchema::hasColumn($pdo,'offer_contact_assignments',$column)){$columns[]=$column;$values[]=$value;}
            }
            $insert=$pdo->prepare('INSERT INTO offer_contact_assignments ('.implode(',',$columns).') VALUES ('.implode(',',$values).')');
            foreach ($ids as $id) {
                $visible=$previousPdf[$id] ?? (int)UserNotificationPreferenceService::pdfVisible($pdo,$id);
                $params=[':offer_id'=>$offerId,':contact_id'=>$id];
                if (in_array('show_on_offer',$columns,true)) { $params[':visible_offer']=$visible; }
                if (in_array('show_on_pdf',$columns,true)) { $params[':visible_pdf']=$visible; }
                $insert->execute($params);
            }
            if($owns)$pdo->commit();
        } catch(\Throwable $e) {if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function fromOfferForm(PDO $pdo,int $offerId,int $customerId,array $post,bool $canManage,bool $isNew,bool $customerChanged=false,?int $tenantId=null): void
    {
        $existing=self::offerSalesIds($pdo,$offerId);
        $customerSales=$tenantId===null?self::customerSalesId($pdo,$customerId):(int)((new \App\Tenancy\TenantCustomerRelation($pdo))->row($tenantId,$customerId)['default_sales_contact_id']??0);
        $default=$customerSales>0&&OfferContactRoleService::isValid($pdo,$customerSales,'sales')?[$customerSales]:[];
        // Customer selection is authoritative on creation/change, independent of submitted sales fields.
        if (($isNew || $customerChanged) && $default) { self::saveOffer($pdo,$offerId,$default,true); return; }
        if (!$canManage) {
            if ($customerChanged || (!$existing && $default)) { self::saveOffer($pdo,$offerId,$default,true); }
            return;
        }
        if (isset($post['wenzel_contacts_present'])) {
            $contacts=is_array($post['wenzel_contacts']??null)?$post['wenzel_contacts']:[];
            $ids=(array)($contacts['sales']??[]);
            if(isset($post['wenzel_sales_contact_id']))$ids[]=(int)$post['wenzel_sales_contact_id'];
            self::saveOffer($pdo,$offerId,$ids,true);
        } elseif (!$existing && $default) { self::saveOffer($pdo,$offerId,$default,true); }
    }
}
