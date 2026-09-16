<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/280_offer_company_signatures.sql');
$legalMigration = (string)file_get_contents($root.'/_database/migrations/281_offer_company_legal_contact_data.sql');
$service = (string)file_get_contents($root.'/app/Services/OfferCompanyService.php');
$settings = (string)file_get_contents($root.'/app/Views/settings/company-contact.php');
$numbering = (string)file_get_contents($root.'/app/Views/settings/offer-numbering.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/CompanyContactSettingsController.php');
$frontController = (string)file_get_contents($root.'/public/index.php');
$frontController .= file_get_contents(dirname(__DIR__).'/app/Services/OfferMailTemplateDataService.php');
$frontController .= file_get_contents($root.'/app/Services/OfferCompanySignatureService.php');


foreach (['signature_website_url','signature_logo_url','signature_address','signature_extra'] as $column) {
    if (!str_contains($migration, $column) || !str_contains($service, $column) || !str_contains($settings, $column)) {
        throw new RuntimeException('Offer company signature field is incomplete: '.$column);
    }
}

foreach (['signature_phone','signature_uid','signature_company_register','signature_court','signature_legal_notes','signature_certifications'] as $column) {
    if (!str_contains($legalMigration, $column) || !str_contains($service, $column) || !str_contains($settings, $column)) {
        throw new RuntimeException('Offer company legal/contact field is incomplete: '.$column);
    }
}

if (!str_contains($service, 'function saveSignatureSettings') || !str_contains($controller, 'OfferCompanyService::saveSignatureSettings')) {
    throw new RuntimeException('Company contact settings do not save offer-company signature values');
}
if (str_contains($numbering, 'company_signature_website_url') || str_contains($numbering, 'new_company_signature_website_url')) {
    throw new RuntimeException('Offer-company signature fields must not remain in numbering settings');
}

foreach ([
    'function values(PDO $pdo, array $offer',
    'offer_company_id FROM offers',
    '\'{company.website}\'',
    '\'{company.logo_url}\'',
    '\'{company.phone}\'',
    '\'{company.uid}\'',
    '\'{company.register}\'',
    '\'{company.court}\'',
    '\'{company.legal_notes}\'',
    '\'{company.certifications}\'',
    'App\\Views\\UserSignatureRenderer::plain(\\App\\Services\\OfferCompanySignatureService::values',
    'rtrim(\\App\\Services\\ApplicationUrlService::publicBase($server), \'/\')',
] as $needle) {
    if (!str_contains($frontController, $needle)) {
        throw new RuntimeException('Offer company signature resolution is incomplete: '.$needle);
    }
}

fwrite(STDOUT, 'offer company signature test passed
');
