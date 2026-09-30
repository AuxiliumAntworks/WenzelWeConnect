<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';

use App\Services\CustomerOfferContactService;
use App\Services\SalesAssignmentPolicy;
use App\Services\SalesAssignmentService;
use App\Services\SalesAssignmentSettingsService;

$pdo=$contactPdo;
$pdo->prepare("ALTER TABLE users ADD COLUMN status TEXT DEFAULT 'active'")->execute();
$pdo->exec("INSERT INTO roles VALUES (4,'SYSADMIN','Systemadministrator'),(5,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES (101,4),(103,5)');
$pdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE id=8');
contactTestSettings([SalesAssignmentSettingsService::CONFIG_KEY=>'{}']);

$_SESSION=['user_id'=>101];
orderingAssertSame(true,SalesAssignmentPolicy::canManage(),'Real Sysadmin role must grant rights without a configured user list.');
orderingAssertSame(true,SalesAssignmentSettingsService::allows($pdo,101),'Request review must use the same global Sysadmin authority.');
CustomerOfferContactService::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>8],SalesAssignmentPolicy::canManage(),101);
orderingAssertSame(8,SalesAssignmentService::customerSalesId($pdo,10),'Sysadmin must replace an existing customer sales contact.');
CustomerOfferContactService::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>0],SalesAssignmentPolicy::canManage(),101);
orderingAssertSame(0,SalesAssignmentService::customerSalesId($pdo,10),'Sysadmin must be able to remove the assignment.');
CustomerOfferContactService::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>2],SalesAssignmentPolicy::canManage(),101);
foreach ([1,7,9999] as $invalidContactId) {
    $denied=false;
    try {
        CustomerOfferContactService::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>$invalidContactId],SalesAssignmentPolicy::canManage(),101);
    } catch (RuntimeException) { $denied=true; }
    contactRoleAssert($denied,'Sysadmin must still select an existing active sales contact.');
    orderingAssertSame(2,SalesAssignmentService::customerSalesId($pdo,10),'Invalid selection must preserve the saved contact.');
}

foreach ([102,103] as $userId) {
    $_SESSION=['user_id'=>$userId];
    orderingAssertSame(false,SalesAssignmentPolicy::canManage(),'Ordinary and Superadmin users still need explicit assignment permission.');
    CustomerOfferContactService::save($pdo,10,['default_processor_contact_id'=>1,'default_sales_contact_id'=>8],SalesAssignmentPolicy::canManage(),$userId);
    orderingAssertSame(2,SalesAssignmentService::customerSalesId($pdo,10),'Unprivileged replacement must remain blocked.');
}
contactTestSettings([SalesAssignmentSettingsService::CONFIG_KEY=>'{"user_ids":[102],"recipient_id":102}']);
$_SESSION=['user_id'=>102];
orderingAssertSame(true,SalesAssignmentPolicy::canManage(),'Explicit ordinary-user grants must continue to work.');
$pdo->exec("UPDATE users SET status='inactive' WHERE id=102");
orderingAssertSame(false,SalesAssignmentPolicy::canManage(),'Inactive configured users must remain denied.');
$_SESSION=[];
orderingAssertSame(false,SalesAssignmentPolicy::canManage(),'No session must remain denied.');

$_SESSION=['user_id'=>101];
$pdo->exec("UPDATE roles SET code='legacy',name='Sysadmin' WHERE id=4");
orderingAssertSame(true,SalesAssignmentPolicy::canManage(),'Legacy Sysadmin role names must use the central Auth rule.');
$pdo->exec("UPDATE users SET status='locked' WHERE id=101");
orderingAssertSame(false,SalesAssignmentSettingsService::allows($pdo,101),'Locked Sysadmin must not retain request-review rights.');
$pdo->exec("UPDATE users SET status='active' WHERE id=101");
$pdo->exec('DELETE FROM user_roles WHERE user_id=101 AND role_id=4');
orderingAssertSame(false,SalesAssignmentPolicy::canManage(),'Removing the Sysadmin role must revoke the exception immediately.');
orderingAssertSame(false,SalesAssignmentSettingsService::allows($pdo,101),'Request review must observe role revocation.');
echo "sales assignment sysadmin test passed\n";
