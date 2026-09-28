<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$form=file_get_contents($root.'/app/Views/offers/form.php');
$internalChoices=file_get_contents($root.'/app/Views/offers/contact/internal-choices.php');
if (!str_contains($form, "/contact/internal-choices.php")) throw new RuntimeException('Offer form must render the shared internal-contact view.');
$block=file_get_contents($root.'/app/Views/offers/block-edit.php');
$blockSave=file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');
$contacts=file_get_contents($root.'/app/Views/settings/contact-settings-departments.php');
$controller=file_get_contents($root.'/app/Http/Controller/ContactSettingsController.php');
$areaService=file_get_contents($root.'/app/Services/OfferContactAreaService.php');
$migration=file_get_contents($root.'/_database/migrations/275_offer_contacts_in_base_data_and_department_order_mail.sql');
foreach (compact('form','block','blockSave','contacts','controller','areaService','migration') as $name=>$source) {
    if (!is_string($source)) { throw new RuntimeException($name.' source missing'); }
}
foreach (['wenzel_contacts_present','Interne Ansprechpartner','data-offer-dispatcher','derivedAreaLeadContexts','derivedOrderMailContexts'] as $needle) {
    if (!str_contains($internalChoices,$needle)) { throw new RuntimeException('offer base contact UI incomplete: '.$needle); }
}
if (!str_contains($block, '#offer-contact-pdf') || str_contains($block, 'name="contact_output_roles[') || str_contains($block, 'OfferContactRenderer::assignmentEditorHtml')) {
    throw new RuntimeException('Contact block must link to offer-wide PDF settings without editable output controls.');
}
if (str_contains($blockSave, "\$_POST['contact_output_roles']") || str_contains($blockSave,'OfferContactAssignmentService::fromPost')) {
    throw new RuntimeException('Contact block must not process posted role visibility.');
}
if (!str_contains($form, "offers/contact/pdf-controls")) { throw new RuntimeException('Offer-wide PDF controls missing.'); }
if (!str_contains($contacts,'Auftragsmail je Abteilung') || !str_contains($contacts,'order_mail_contact_id') || !str_contains($controller,'order_mail_contact_id')) {
    throw new RuntimeException('department order mail setting incomplete');
}
foreach (['public static function orderMailContextsForDispatchers('] as $needle) {
    if (!str_contains($areaService,$needle)) { throw new RuntimeException('contact derivation helper missing: '.$needle); }
}
$blockService=file_get_contents($root.'/app/Services/OfferContactBlockService.php');
if (!str_contains($blockService, 'public static function outputRoles(')) { throw new RuntimeException('contact output role service missing'); }
foreach (['order_mail_contact_id','contact_output_roles','INSERT INTO offer_contact_assignments','NOT EXISTS'] as $needle) {
    if (!str_contains($migration,$needle)) { throw new RuntimeException('legacy offer migration incomplete: '.$needle); }
}
if (str_contains($migration,'INSERT IGNORE INTO offer_contact_assignments')) {
    throw new RuntimeException('area lead backfill must not emit duplicate-key warnings');
}

echo "offer contact structure test passed\n";
