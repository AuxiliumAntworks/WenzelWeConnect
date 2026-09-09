<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
use App\Services\CustomerOfferContactService as Contacts;
use App\Services\SalesAssignmentService as Sales;

$pdo=$contactPdo;
$pdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE id=8');
Contacts::save($pdo,12,['default_processor_contact_id'=>1,'default_sales_contact_id'=>'0'],false,101);
orderingAssertSame(0,Sales::customerSalesId($pdo,12),'Explicit no-sales selection must remain empty.');
Contacts::save($pdo,12,['default_processor_contact_id'=>1,'default_sales_contact_id'=>'2'],false,101);
orderingAssertSame(2,Sales::customerSalesId($pdo,12),'Customer editor must be allowed to fill NULL sales.');
Contacts::save($pdo,12,['default_processor_contact_id'=>1,'default_sales_contact_id'=>'8'],false,101);
orderingAssertSame(2,Sales::customerSalesId($pdo,12),'Stale empty form must not replace a now-assigned contact.');
Contacts::save($pdo,12,['default_processor_contact_id'=>1,'default_sales_contact_id'=>'0'],false,101);
orderingAssertSame(2,Sales::customerSalesId($pdo,12),'Customer editor must not remove an existing contact.');
Contacts::save($pdo,12,['default_processor_contact_id'=>1,'default_sales_contact_id'=>'8'],true,101);
orderingAssertSame(8,Sales::customerSalesId($pdo,12),'Explicit sales managers must retain replacement rights.');
$pdo->exec('UPDATE customers SET default_sales_contact_id=0 WHERE id=12');
Contacts::fillUnassignedSales($pdo,12,[]);
orderingAssertSame(0,Sales::customerSalesId($pdo,12),'Omitted field must not invent a selection.');
foreach (['', 'garbage', 1, 9999, [2]] as $invalid) {
    $denied=false;
    try { Contacts::fillUnassignedSales($pdo,12,['default_sales_contact_id'=>$invalid]); } catch (RuntimeException) { $denied=true; }
    contactRoleAssert($denied,'Invalid contact must be rejected for empty customer.');
}
Contacts::fillUnassignedSales($pdo,12,['default_sales_contact_id'=>'2']);
orderingAssertSame(2,Sales::customerSalesId($pdo,12),'Legacy zero default can be filled by the shared form write path.');
$root=dirname(__DIR__);
$service=file_get_contents($root.'/app/Services/CustomerOfferContactService.php');
contactRoleAssert(str_contains($service,'WHERE id=:id AND (default_sales_contact_id IS NULL OR default_sales_contact_id=0)'), 'The write must atomically protect intervening assignments.');
$form=file_get_contents($root.'/app/Services/CustomerFormService.php');
contactRoleAssert(str_contains($form,'if (!$canManageSales && $id > 0) { CustomerOfferContactService::fillUnassignedSales($pdo, $id, $input); }'),'Full customer form must use the conditional assignment path.');
contactRoleAssert(str_contains($form,"\$data['canManageSales'] = \$canManageSales || (\$id > 0 && SalesAssignmentService::customerSalesId(\$pdo, \$id) === 0);"),'Form display must allow empty persisted customer defaults.');
$show=file_get_contents($root.'/app/Services/CustomerShowService.php');
contactRoleAssert(str_contains($show,"\$canManageSales=\$salesAllowed || (int)(\$c['default_sales_contact_id'] ?? 0) === 0;"),'Customer detail display must allow empty defaults.');
echo "customer unassigned sales test passed\n";
