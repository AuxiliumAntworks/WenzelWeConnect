<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class CustomerOfferContactService
{
    public static function save(PDO $pdo,int $customerId,array $input,bool $canManageSales,?int $actorId): void
    {
        OfferContactSchemaService::ensureCustomerDefaults($pdo);
        $stmt=$pdo->prepare('SELECT id FROM customers WHERE id=:id');$stmt->execute([':id'=>$customerId]);
        if (!$stmt->fetchColumn()) { throw new \RuntimeException('Kunde nicht gefunden.'); }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $processorId=(int)($input['default_processor_contact_id']??0);
            if(!OfferContactRoleService::isValid($pdo,$processorId,'processor'))$processorId=0;
            $sets=[];$params=[':id'=>$customerId];
            if(DatabaseSchema::hasColumn($pdo,'customers','default_processor_contact_id')){$sets[]='default_processor_contact_id=:processor';$params[':processor']=$processorId?:null;}
            if($canManageSales && array_key_exists('default_sales_contact_id',$input)) {
                $salesId=max(0,(int)$input['default_sales_contact_id']);SalesAssignmentService::validIds($pdo,[$salesId]);
                $sets[]='default_sales_contact_id=:sales';$params[':sales']=$salesId?:null;
            }
            if(DatabaseSchema::hasColumn($pdo,'customers','updated_by')){$sets[]='updated_by=:actor';$params[':actor']=$actorId;}
            if(DatabaseSchema::hasColumn($pdo,'customers','updated_at'))$sets[]='updated_at=NOW()';
            if($sets)$pdo->prepare('UPDATE customers SET '.implode(',',$sets).' WHERE id=:id')->execute($params);
            if (!$canManageSales) { self::fillUnassignedSales($pdo, $customerId, $input); }
            \App\Tenancy\TenantLegacyCustomerMirror::sync($pdo, [$customerId]);
            Audit::log('customer.default_offer_contacts.updated',$actorId,'customer',(string)$customerId,['processor_contact_id'=>$processorId,'sales_contact_id'=>SalesAssignmentService::customerSalesId($pdo,$customerId)]);
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    /** Fill an empty customer default without granting permission to replace it. */
    public static function fillUnassignedSales(PDO $pdo, int $customerId, array $input): void
    {
        if (!array_key_exists('default_sales_contact_id', $input)
            || !DatabaseSchema::hasColumn($pdo, 'customers', 'default_sales_contact_id')
            || SalesAssignmentService::customerSalesId($pdo, $customerId) !== 0) { return; }
        $selection = $input['default_sales_contact_id'];
        if (!CustomerFormService::validCreationSalesSelection($pdo, $selection)) {
            throw new \RuntimeException('Bitte einen aktiven Kundenbetreuer auswählen.');
        }
        $salesId = (int)$selection;
        if ($salesId === 0) { return; }
        // Recheck in the write itself: an intervening assignment must never be replaced.
        $stmt = $pdo->prepare('UPDATE customers SET default_sales_contact_id=:sales WHERE id=:id AND (default_sales_contact_id IS NULL OR default_sales_contact_id=0)');
        $stmt->execute([':sales'=>$salesId, ':id'=>$customerId]);
    }

}
