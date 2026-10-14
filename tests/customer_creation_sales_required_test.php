<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';
use App\Services\CustomerFormService;

foreach ([null, '', ' ', -1, '-1', 'abc', '2abc', '0.0', '02', [], ['2'], false, true, 2.5, '999999999999999999999999999999', 9999, 1] as $invalid) {
    contactRoleAssert(!CustomerFormService::validCreationSalesSelection($contactPdo, $invalid), 'Missing, malformed or invalid sales selection must be rejected: '.json_encode($invalid));
}
foreach ([0, '0', 2, '2'] as $valid) {
    contactRoleAssert(CustomerFormService::validCreationSalesSelection($contactPdo, $valid), 'Explicit no-sales or active sales contact must be accepted.');
}
$contactPdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=2');
contactRoleAssert(!CustomerFormService::validCreationSalesSelection($contactPdo, '2'), 'A contact deactivated after opening the form must be rejected.');
$service=file_get_contents(dirname(__DIR__).'/app/Services/CustomerFormService.php');
contactRoleAssert(str_contains($service, "if (\$id === 0 && !self::validCreationSalesSelection(\$pdo, \$input['default_sales_contact_id'] ?? null))"), 'Validation must be wired into creation only.');
contactRoleAssert(strpos($service, '!self::validCreationSalesSelection') < strpos($service, '$pdo->beginTransaction()'), 'Invalid selection must be rejected before customer persistence.');
contactRoleAssert(str_contains($service,"'default_sales_contact_id'=>'','default_delivery_equipment'"), 'Creation must start without an implicit no-sales choice.');
contactRoleAssert(str_contains($service,"\$customerData['default_sales_contact_id'] = '';"), 'Invalid selection must return to the placeholder during form recovery.');
$view=file_get_contents(dirname(__DIR__).'/app/Views/customers/form.php');
contactRoleAssert(str_contains($view,"(!\$id?' required':'')"), 'Browser validation must require a choice for creation.');
contactRoleAssert(str_contains($view,"<option value=\"\"'.selected(\$salesSelection, '').'>Bitte wählen</option>"), 'Empty placeholder missing.');
contactRoleAssert(str_contains($view,"<option value=\"0\"'.selected(\$salesSelection, '0').'>Kein Standard-Kundenbetreuer</option>"), 'Explicit no-sales choice must survive recovery.');
echo "customer creation sales required test passed\n";
