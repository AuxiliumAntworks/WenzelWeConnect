<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';

use App\Services\OfferContactRoleService as Role;
use App\Services\OfferContactAssignmentService as Assignment;

$pdo = $contactPdo;
logisticsTestBlock(4500,'freight.spot',[],0,12);
$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
contactRoleAssert(Role::isPureDailyPriceOffer($pdo,12),'Primary daily-price block not recognized.');
logisticsTestBlock(4501,'logistics.group',[],0,12);
logisticsTestBlock(4502,'wenzel.contact_persons',[],0,12);
contactRoleAssert(Role::isPureDailyPriceOffer($pdo,12),'Supporting contact/group blocks cancelled the daily-price profile.');
logisticsTestBlock(4503,'freight.matrix',[],0,12);
contactRoleAssert(!Role::isPureDailyPriceOffer($pdo,12),'Mixed offer treated as pure daily price.');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=4503');
contactRoleAssert(Role::isPureDailyPriceOffer($pdo,12),'Disabled freight block cancelled daily-price profile.');
contactRoleAssert(!Assignment::initializeDailyPriceProcessor($pdo,11,101),'Non-daily offer was initialized.');
contactRoleAssert(!Assignment::initializeDailyPriceProcessor($pdo,12,103),'User without processor role initialized the offer.');

$pdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (12,2,'sales',0),(12,3,'dispatcher',0),(12,4,'area_lead',1)");
contactRoleAssert(Assignment::initializeDailyPriceProcessor($pdo,12,104),'First daily-price initialization did not assign the explicit user.');
orderingAssertSame(8,Assignment::contactByRole(12,'processor')['id'],'Daily-price prefill used the author instead of the current user.');
orderingAssertSame(['dispatcher','processor','sales'],array_column(contactAssignmentRows(12),'assignment_role'),'Initialization lost existing contacts or retained area leads.');
contactRoleAssert(!Assignment::initializeDailyPriceProcessor($pdo,12,101),'Repeated initialization overwrote a saved processor.');

Assignment::saveAssignments($pdo,12,[['contact_id'=>1,'role'=>'processor','show_on_pdf'=>0],['contact_id'=>3,'role'=>'dispatcher','show_on_pdf'=>0]]);
$manual = contactAssignmentRows(12);
$state = Assignment::state($pdo,12,[],104);
orderingAssertSame([1],$state['contacts']['processor'],'Display replaced a manual processor with the current user.');
orderingAssertSame(0,$state['pdf']['processor'],'Display replaced manual PDF visibility.');
orderingAssertSame([],$state['contacts']['area_lead'],'Daily-price display derived an area lead.');
orderingAssertSame($manual,contactAssignmentRows(12),'Displaying state mutated manual assignments.');
Assignment::saveAssignments($pdo,12,Assignment::fromPost($pdo,[],12));
orderingAssertSame(['sales'],array_column(contactAssignmentRows(12),'assignment_role'),'Empty daily-price post must preserve protected sales only.');
orderingAssertSame([],Assignment::state($pdo,12,[],104)['contacts']['processor'],'Empty daily-price state restored the author/current user.');
orderingAssertSame(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Daily-price display ran author auto-assignment.');

// The request boundary must call the initializer only during first block setup.
$action = (string)file_get_contents(__DIR__.'/../app/Services/OfferBlockActionService.php');
foreach (['$isInitialOfferSetup', '$dailyPriceSelected', 'OfferContactAssignmentService::initializeDailyPriceProcessor', 'SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id'] as $needle) {
    contactRoleAssert(str_contains($action,$needle),'First-setup integration missing: '.$needle);
}
$service = (string)file_get_contents(__DIR__.'/../app/Services/OfferContactAssignmentService.php');
contactRoleAssert(str_contains($service,'!$this->isPureDailyPriceOffer($pdo,$offerId)'), 'Offer form save lost the daily-price fallback guard.');
echo "offer daily price contact rules test passed\n";
