<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

$pdo = mailFixture();
$options = App\Services\SignatureFieldService::logoOptions($pdo);
mailSame('Design: Logo für Mail', $options['/asset/mail-logo'] ?? null, 'Mail logo is selectable without an authenticated asset URL');
mailCheck(isset($options['/system/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo']), 'Standard logo remains selectable');
$routes = file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
mailCheck(str_contains($routes, "->get('/asset/mail-logo', [BrandAssetController::class, 'mailLogo'], Router::PUBLIC)"), 'Mail clients can retrieve the dedicated public logo');

foreach ([App\Services\LeadExternalMailService::class=>'absoluteSignatureUrl', App\Services\NewsletterService::class=>'absoluteMailUrl'] as $class=>$method) {
    $service = $class === App\Services\NewsletterService::class
        ? new App\Services\NewsletterService($pdo)
        : (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $url = (new ReflectionMethod($class, $method))->invoke($service, '/asset/mail-logo');
    mailCheck(str_starts_with($url, 'https://') && str_ends_with($url, '/asset/mail-logo'), 'Mail rendering retains the selected mail logo instead of replacing it with the legacy PNG');
}
$GLOBALS['mail_settings']['app_base_url']='https://weconnect.example.test';
$expected='https://weconnect.example.test/asset/mail-logo';
foreach ([
    '/system/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo',
    '/admin/asset?key=main_logo_dark', '/asset/public-logo', '/asset/portal-logo',
    'https://weconnect.example.test/assets/branding/wenzel-logo-mail-v2.png',
    'https://weconnect.example.test/asset/mail-logo',
] as $oldLogo) {
    mailSame($expected, App\Services\MailLogoService::signatureUrl($oldLogo), 'Standard signature logos use the mail variant');
    $html=App\Services\SignatureTemplateService::renderHtml($pdo, ['logo_url'=>$oldLogo], '<img src="{logo_url:70}" alt="Logo">');
    mailCheck(str_contains($html, 'src="'.$expected.'"') && str_contains($html, 'height="70"'), 'Personal signatures use the mail variant and preserve logo height');
    $GLOBALS['mail_settings']['offer_mail_signature_logo_url']=$oldLogo;
    $html=App\Services\MailSignatureService::html();
    mailCheck(str_contains($html, 'src="'.$expected.'"'), 'General mail signature uses the mail variant');
}
foreach (['', 'https://other-tenant.test/asset/public-logo', '/storage/custom-logo.png', 'https://weconnect.example.test/company-logo.png', '/system/asset?key=other_company_logo'] as $custom) {
    mailSame($custom, App\Services\MailLogoService::signatureUrl($custom), 'Missing and company-specific logos remain unchanged');
}
$GLOBALS['mail_settings']['offer_mail_signature_enabled']='0';
mailSame('',App\Services\MailSignatureService::html(),'Disabled signatures remain disabled');
echo "mail logo asset selection and mail URL regression passed\n";
