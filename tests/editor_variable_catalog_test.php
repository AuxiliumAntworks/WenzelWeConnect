<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\EditorVariableCatalogService as Catalog;

$sourceProfiles = [
    'lead'=>'LeadMailTemplateDataService.php', 'offer-mail'=>'OfferMailTemplateDataService.php',
    'introduction'=>'CustomerIntroductionTemplateService.php', 'invitation'=>'UserInvitationTemplateService.php',
    'price-request'=>'SpotPriceRequestService.php', 'document'=>'CustomerDocumentService.php',
    'tender-documents'=>'TenderMailService.php', 'tender-request'=>'TenderMailService.php',
    'public-request'=>'PublicRequestMailService.php', 'newsletter'=>'NewsletterService.php',
];
foreach ($sourceProfiles as $profile=>$file) {
    $source = file_get_contents(__DIR__.'/../app/Services/'.$file);
    if (str_contains($source, 'MailCompanyVariableService::values')) $source .= file_get_contents(__DIR__.'/../app/Services/MailCompanyVariableService.php');
    if (str_contains($source, 'OfferMailVariableMap::build')) $source .= file_get_contents(__DIR__.'/../app/Services/OfferMailVariableMap.php');
    if (str_contains($source, 'UserPhoneVariableService::')) $source .= file_get_contents(__DIR__.'/../app/Services/UserPhoneVariableService.php');
    $items = Catalog::items($profile);
    mailCheck(count($items)>0, $profile.' has insertion choices');
    $tokens=[];
    foreach ($items as $item) {
        // The proof code is resolved centrally at transport time, covered by mail_authenticity_variable_test.
        mailCheck(in_array($item['token'], ['{mail.pruefziffer}', '{mail.pruefhinweis}'], true) || str_contains($source, "'".str_replace('.cl}', '}', $item['token'])."'"), $profile.' resolves '.$item['token']);
        mailCheck($item['label'] !== '' && $item['group'] !== '' && $item['description'] !== '', 'Readable search metadata');
        $tokens[]=$item['token'];
    }
    mailSame(count($tokens), count(array_unique($tokens)), 'No duplicate choices in '.$profile);
}
$leadTokens=array_column(Catalog::items('lead'),'token');
mailCheck(in_array('{offer.number}', $leadTokens, true), 'Lead supports selected offer number');
mailCheck(!in_array('{offer.portal_url}', $leadTokens, true), 'Offer-only token excluded from leads');
mailCheck(!in_array('{invite.link}', $leadTokens, true), 'Invitation token excluded from leads');
mailSame([], Catalog::items('unknown'), 'Unknown context cannot offer arbitrary variables');
mailSame([], Catalog::forMailField('system_mail_template_footer'), 'Static mail footer has no variable picker');
mailSame(Catalog::items('lead'),Catalog::forMailField('lead_mail_external_body'),'Mail template and compose share the same catalog');
mailSame(Catalog::items('offer-mail'),Catalog::forMailField('offer_mail_link_body'),'Offer mail context selected explicitly');
$attribute=Catalog::attributes([['token'=>'{custom}', 'label'=>'"><script>alert(1)</script>', 'group'=>'Test']]);
mailCheck(!str_contains($attribute,'<script>'), 'Untrusted metadata escaped in HTML attributes');
preg_match('/data-editor-variables="([^"]+)"/', $attribute, $match);
$decoded=json_decode(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'),true,512,JSON_THROW_ON_ERROR);
mailSame('"><script>alert(1)</script>',$decoded[0]['label'],'Escaping preserves literal labels');
foreach (App\Services\MailTemplateSettingsService::fields() as $group) {
    foreach ($group['fields'] as $key=>$field) {
        if (($field['kind']??'')==='textarea') mailCheck(count(Catalog::forMailField($key))>0, 'Every supported mail body is covered: '.$key);
    }
}
$pdo=mailFixture();
$pdo->exec('CREATE TABLE global_text_variables (variable_key TEXT,label TEXT,description TEXT,variable_value TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO global_text_variables VALUES ('custom.transport','Transporthinweis','Individuelle Transportinformation','PRIVATE_VALUE',1,1),('custom.disabled','Alt','','',0,2),('company.name','Eigener Firmenname','','PRIVATE_COMPANY',1,3)");
$offerText=Catalog::items('offer-text');
$custom=array_values(array_filter($offerText,fn(array $row):bool=>$row['token']==='{custom.transport}'));
mailSame('Transporthinweis',$custom[0]['label'],'Custom variable uses its maintained label');
mailCheck(!str_contains(json_encode($offerText),'PRIVATE_VALUE'),'Catalog does not expose stored values');
mailCheck(!in_array('{custom.disabled}',array_column($offerText,'token'),true),'Inactive variables excluded');
mailCheck(in_array('{company.name}',array_column($offerText,'token'),true),'Own company variable remains available in text context');
mailCheck(!in_array('{custom.transport}',array_column(Catalog::items('lead'),'token'),true),'Custom offer variables not offered in unrelated renderers');
$cooperation = Catalog::items('cooperation');
foreach ($offerText as $item) {
    mailCheck(in_array($item, $cooperation, true), 'Cooperation includes identical offer-text metadata: '.$item['token']);
}
$cooperationTokens = array_column($cooperation, 'token');
foreach (['{offer_number}', '{customer_name}', '{offer_title}', '{custom.transport}'] as $token) {
    mailCheck(in_array($token, $cooperationTokens, true), 'Cooperation preserves legacy and custom token: '.$token);
}
mailSame(count($cooperationTokens), count(array_unique($cooperationTokens)), 'Cooperation has no duplicate variables');
mailCheck(!in_array('{custom.disabled}', $cooperationTokens, true), 'Cooperation excludes inactive custom variables');
mailCheck(!str_contains(json_encode($cooperation), 'PRIVATE_VALUE'), 'Cooperation catalog exposes no stored values');

foreach (['offer-mail','offer-sales','customer-reminder','sales-reminder','approval-request','approval-granted','lead','invitation','price-request','tender-documents','tender-submission','public-request','newsletter','introduction','tender-request'] as $context) {
    mailCheck(in_array('{mail.pruefziffer}', array_column(Catalog::items($context),'token'), true), $context.' offers message proof');
}
foreach (['document','offer-text','tender-package','cooperation','signature','unknown'] as $context) {
    mailCheck(!in_array('{mail.pruefziffer}', array_column(Catalog::items($context),'token'), true), $context.' has no message proof');
}
mailCheck(in_array('{mail.pruefziffer}', array_column(App\Services\MailFooterService::variables(),'token'), true), 'Shared mail footers offer message proof');
echo "editor_variable_catalog_test: ok\n";

foreach (['offer-mail','lead','tender-documents','tender-submission','invitation','newsletter'] as $context) {
    mailCheck(in_array('{mail.pruefhinweis}', array_column(Catalog::items($context), 'token'), true), $context.' offers compact proof');
}
mailCheck(in_array('{mail.pruefhinweis}', array_column(App\Services\MailFooterService::variables(), 'token'), true), 'Global footer offers compact proof');
foreach (['document','offer-text','tender-package','cooperation','signature','unknown'] as $context) {
    mailCheck(!in_array('{mail.pruefhinweis}', array_column(Catalog::items($context), 'token'), true), $context.' excludes mail-only compact proof');
}
