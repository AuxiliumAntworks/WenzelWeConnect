<?php declare(strict_types=1);
// Render the real view, submit its successful controls to the real assignment
// services, then reload department/role data from the isolated SQLite database.
ob_start();
require __DIR__.'/support/offer_contact_departments_page.php';
$html=ob_get_clean();
$document=new DOMDocument();
libxml_use_internal_errors(true);
$document->loadHTML($html);
$xpath=new DOMXPath($document);
$pairs=[];
foreach ($xpath->query('//input[@name and not(@disabled)]') as $input) {
    if ($input->getAttribute('type')==='checkbox' && !$input->hasAttribute('checked')) continue;
    $pairs[]=urlencode($input->getAttribute('name')).'='.urlencode($input->getAttribute('value'));
}
foreach ($xpath->query('//select[@name and not(@disabled)]') as $select) {
    $selected=$xpath->query('option[@selected]', $select)->item(0) ?? $xpath->query('option', $select)->item(0);
    $pairs[]=urlencode($select->getAttribute('name')).'='.urlencode($selected?->getAttribute('value')??'');
}
parse_str(implode('&',$pairs),$post);
orderingAssertSame(['1'],$post['wenzel_contacts']['processor'],'Rendered processor is submitted');
orderingAssertSame(['2'],$post['wenzel_contacts']['sales'],'Rendered sales is submitted');
orderingAssertSame(['3'],$post['wenzel_contacts']['dispatcher'],'Rendered dispatcher is submitted');
orderingAssertSame('10',$post['wenzel_contact_departments']['processor'][1],'Initial department submitted');
contactRoleAssert(!isset($post['wenzel_contact_departments']['processor'][31]),'Unselected department is not submitted');
$rows=[];
foreach ($post['wenzel_contacts'] as $role=>$ids) foreach ($ids as $cid) $rows[]=['contact_id'=>(int)$cid,'role'=>$role,'show_on_pdf'=>1];
$post['wenzel_contact_departments']['processor'][1]='11';
$post['wenzel_contact_departments']['dispatcher'][3]='11';
$rows=App\Services\OfferContactDepartmentService::attach($pdo,1,$rows,$post);
App\Services\OfferContactAssignmentService::saveAssignments($pdo,1,$rows);
$reloaded=App\Services\OfferContactDepartmentService::form($pdo,1,$wenzelOfferContactRoles);
orderingAssertSame(11,$reloaded['selected']['processor'][1],'Processor change survives reload');
orderingAssertSame(11,$reloaded['selected']['dispatcher'][3],'Dispatcher change survives reload');
contactRoleAssert(str_contains($html,'&lt;One&gt;'),'Names stay escaped');
$canManageSales=false;
$locked=(new App\Views\ViewRenderer())->render('offers/contact/internal-choices',get_defined_vars());
$document->loadHTML($locked);
$xpath=new DOMXPath($document);
orderingAssertSame(0,$xpath->query('//input[@data-offer-contact-role="sales" and not(@disabled)]')->length,'Locked sales are excluded from submission');
contactRoleAssert(!str_contains($locked,'Änderung anfordern'),'Nutzerauftrag 26.11.2026: kein „Änderung anfordern“ im Angebot');
echo "Offer contact selection: rendered POST contract, department persistence/reload, escaped names and locked sales passed\n";
