<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';

use App\Services\OfferContactDefaultService as Defaults;
use App\Services\OfferContactAssignmentService as Assignment;
use App\Services\OfferContactSchemaService as Schema;
use App\Views\OfferContactRenderer as Renderer;

$pdo = $contactPdo;
// Shared SysadminAccess now checks live account activity in the rendering path.
$pdo->query("ALTER TABLE users ADD status VARCHAR(20) NOT NULL DEFAULT 'active'");
orderingAssertSame(['processor'=>8,'sales'=>2],Defaults::customerContactIds($pdo,10),'Customer defaults changed.');
orderingAssertSame(['processor'=>0,'sales'=>0],Defaults::customerContactIds($pdo,11),'Invalid customer defaults accepted.');
orderingAssertSame(8,Defaults::forRole($pdo,['customer_id'=>10],'processor')['id'],'Customer processor lost precedence.');
orderingAssertSame(null,Defaults::salesContact($pdo,['customer_id'=>12]),'Arbitrary sales contact prefilled without a customer default.');
contactRoleAssert(Defaults::processorContact($pdo) !== null,'General processor fallback missing.');

$_SESSION['user_id'] = 103;
orderingAssertSame(1,Defaults::userProcessorId($pdo,101),'Processor did not use explicit user identity.');
orderingAssertSame(2,Defaults::userSalesId($pdo,102),'Sales lookup did not use explicit user identity.');
orderingAssertSame(8,Defaults::userProcessorId($pdo,104),'Case-insensitive trimmed email fallback lost.');
orderingAssertSame(0,Defaults::userProcessorId($pdo,103),'Contact flag bypassed the user role.');
orderingAssertSame(0,Defaults::userProcessorId($pdo,105),'User role bypassed the contact role.');
orderingAssertSame(0,Defaults::userSalesId($pdo,101),'Processor incorrectly prefilled as sales.');
orderingAssertSame(0,Defaults::userProcessorId($pdo,null),'Missing explicit user used the session identity.');
$pdo->exec("INSERT INTO roles VALUES (4,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES (103,4)');
$_SESSION['superadmin_view_role_id'] = 2;
contactRoleAssert(!Defaults::userHasOfferRole($pdo,'processor',101) && Defaults::userHasOfferRole($pdo,'sales',101),'Active role preview no longer overrides the real user role.');
unset($_SESSION['superadmin_view_role_id']);
orderingAssertSame(1,Defaults::authorContact(10)['id'],'Author contact resolution failed.');
orderingAssertSame(8,Defaults::authorContact(14)['id'],'Author email fallback failed.');
$synthetic = Defaults::authorContact(13);
contactRoleAssert($synthetic['id'] === 0 && $synthetic['name'] === 'No Contact' && $synthetic['signature_text'] === 'Fallback signature','Synthetic author display fallback changed.');

$_POST = ['wenzel_contacts'=>['processor'=>[9]]];
$post = ['wenzel_contacts'=>['processor'=>['1','1',7,2,-1,0],'sales'=>2,'dispatcher'=>3,'area_lead'=>999,'mailbox'=>5], 'wenzel_contacts_pdf'=>['processor'=>0,'sales'=>1]];
$rows = Assignment::fromPost($pdo,$post,10);
orderingAssertSame([1,2,3,5,4],array_column($rows,'contact_id'),'Post parsing lost role validation, deduplication, area derivation or explicit input.');
orderingAssertSame([1,1,0,0,1],array_column($rows,'show_on_pdf'),'Checkbox presence semantics changed.');
$pdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,2,'signature',0),(10,5,'contact',1)");
$foreign = contactAssignmentRows(2);
Assignment::saveAssignments($pdo,10,$rows,true);
$saved = contactAssignmentRows(10);
orderingAssertSame($foreign,contactAssignmentRows(2),'Assignment save touched another offer.');
contactRoleAssert(count($saved) === 7 && count(array_filter($saved,static fn($row)=>in_array($row['assignment_role'],['signature','contact'],true))) === 2,'Assignment replacement removed unrelated roles.');
foreach (array_slice($saved,0,5) as $i=>$row) {
    contactRoleAssert($row['sort_order'] === ($i+1)*10 && $row['show_on_offer'] === $row['show_on_pdf'],'Stored order or legacy visibility not synchronized.');
}
orderingAssertSame(null,Assignment::visibleContactByRole(10,'dispatcher'),'Unsupported visible-contact role accepted.');
orderingAssertSame(3,Assignment::contactByRole(10,'dispatcher')['id'],'Hidden dispatcher missing from assignment lookup.');
orderingAssertSame(0,Assignment::contactByRole(10,'dispatcher')['assignment_show_on_pdf'],'Assignment lookup lost PDF visibility.');
orderingAssertSame([3],array_column(Assignment::contactsByRole(10,'dispatcher'),'id'),'Role contact list changed.');

$state = Assignment::state($pdo,11,['customer_id'=>10],104);
orderingAssertSame([1],$state['contacts']['processor'],'Non-daily empty assignment did not use its author.');
orderingAssertSame([2],$state['contacts']['sales'],'Customer sales fallback missing from state.');
$audit = $pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
contactRoleAssert($audit['user_id'] === 104 && $audit['event_type'] === 'offer.processor.auto_assigned' && $audit['entity_id'] === '11','Auto-assignment audit lost the explicit actor.');
Assignment::ensureAuthorProcessor(11,102);
orderingAssertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Existing assignment generated another audit event.');
orderingAssertSame([['contact_id'=>1,'role'=>'processor','show_on_pdf'=>1]],Assignment::fromPost($pdo,[],15),'Non-daily post lost its author fallback.');

// Schema restrictions on older installations filter unsupported roles.
$pdo->assignmentRoleType = "enum('processor','sales','contact','signature')";
Assignment::saveAssignments($pdo,10,$rows,true);
orderingAssertSame(['processor','sales','contact','signature'],array_column(contactAssignmentRows(10),'assignment_role'),'Legacy ENUM accepted unsupported roles or removed unrelated roles.');
orderingAssertSame(['processor'=>true,'sales'=>true,'contact'=>true,'signature'=>true],Schema::supportedAssignmentRoles($pdo),'Legacy supported roles changed.');
$pdo->assignmentRoleType = 'varchar(40)';

function checked(bool $value): string { return $value ? ' checked' : ''; }
$html = Renderer::assignmentEditorHtml(App\Services\OfferContactPresentationService::assignment($pdo,11,['customer_id'=>10],104, App\Services\SalesAssignmentPolicy::canManage()));
contactRoleAssert(str_contains($html,'&lt;One&gt;, Processor') && str_contains($html,'wenzel_contacts[processor][]') && str_contains($html,'value="1" checked'),'Assignment editor lost escaping, input names or selected contact.');
$cards = Renderer::customerDefaultCards(App\Services\OfferContactDefaultService::customerDefaultLabels($pdo,['default_processor_contact_id'=>8,'default_sales_contact_id'=>2]));
contactRoleAssert(str_contains($cards,'Unassigned') && str_contains($cards,'Sales Two'),'Customer default cards lost selected defaults.');
echo "offer contact defaults and assignment test passed\n";
