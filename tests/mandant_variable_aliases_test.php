<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferTextVariableService as Variables;
use App\Services\OfferMailTemplateDataService as MailVariables;
use App\Services\MailEditorService;
use App\Views\OfferContentRenderer;

function current_user_id(): ?int { return 104; }
$contactPdo->exec("INSERT INTO offer_contact_assignments (offer_id,contact_id,assignment_role,show_on_pdf) VALUES (10,1,'processor',1),(10,2,'sales',0),(11,8,'processor',1)");
$contactPdo->query('ALTER TABLE offers ADD COLUMN offer_company_id INTEGER');
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN label TEXT');
$contactPdo->query('ALTER TABLE global_text_variables ADD COLUMN description TEXT');
$offer = textTestOffer();
$maps = [Variables::placeholderMap($offer,10,104), MailVariables::values($offer,[])];
foreach ($maps as $map) {
    $count = 0;
    foreach ($map as $token=>$value) {
        if (!str_contains($token,'wenzel')) continue;
        $count++;
        orderingAssertSame($value,$map[str_replace('wenzel','mandant',$token)] ?? null,'Legacy/canonical mismatch: '.$token);
    }
    contactRoleAssert($count > 30,'Incomplete contact/signature map');
    contactRoleAssert(!str_contains(strtr('{mandant_innendienst_telefon}|{{mandant_aussendienst_name}}',$map),'{'),'Unresolved new token');
}
$expectedPhone=$maps[0]['{mandant_innendienst_telefon}'];
foreach(['wenzel_innendienst_telefon','mandant_innendienst_telefon'] as $key) {
    $contactPdo->prepare('INSERT INTO global_text_variables(variable_key,variable_value,is_active,sort_order) VALUES (?,?,1,1)')->execute([$key,'FOREIGN GLOBAL VALUE']);
}
$first = Variables::placeholderMap($offer,10,104);
foreach(['{mandant_innendienst_telefon}','{{mandant_innendienst_telefon}}','{wenzel_innendienst_telefon}','{{wenzel_innendienst_telefon}}'] as $token) {
    orderingAssertSame($expectedPhone,$first[$token],'Global value overrode a scoped system variable: '.$token);
}
orderingAssertSame(MailEditorService::signatureLinebreaks('Mit freundlichen Grüßen {wenzel_innendienst_name}', '<br>'), str_replace('mandant','wenzel',MailEditorService::signatureLinebreaks('Mit freundlichen Grüßen {mandant_innendienst_name}', '<br>')), 'Greeting linebreak changed with new prefix');
$other = Variables::placeholderMap(textTestOffer(11),11,104);
contactRoleAssert($first['{mandant_innendienst_name}'] !== $other['{mandant_innendienst_name}'],'Contact context leaked between offers');
orderingAssertSame($other['{mandant_innendienst_name}'],$other['{mandant_aussendienst_name}'],'Missing sales contact fallback changed');
foreach (['signature','signatur_innendienst','signatur_aussendienst','signature.processor','signature.sales','signatur.innendienst','innendienst.signatur','aussendienst.signatur'] as $suffix) {
    $separator = str_contains($suffix,'.') ? '.' : '_';
    foreach (['{','{{'] as $open) {
        $close = str_repeat('}',strlen($open));
        $old = $open.'wenzel'.$separator.$suffix.$close;
        $new = str_replace('wenzel','mandant',$old);
        $html = static fn(string $token): string => OfferContentRenderer::htmlForPdf($token,$offer,10,null,null,104);
        orderingAssertSame($html($old),$html($new),'Signature layout changed: '.$new);
    }
}
$template = static fn(string $token): string => json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Grüße '.$token.' Ende']]]],JSON_THROW_ON_ERROR);
$normalize = static function(string $json): array {
    $data=json_decode($json,true,flags:JSON_THROW_ON_ERROR);
    foreach ($data['blocks'] as &$block) unset($block['id']);
    return $data;
};
foreach (['{mandant_signatur_innendienst}','{{mandant.signatur.aussendienst}}'] as $token) {
    $old=str_replace('mandant','wenzel',$token);
    orderingAssertSame($normalize(MailEditorService::applyMap($template($old),$maps[1])), $normalize(MailEditorService::applyMap($template($token),$maps[1])), 'Editor signature paragraphs changed');
}
foreach (['offer-text','offer-mail','offer-sales','sales-reminder','approval-granted','cooperation'] as $context) {
    $items=App\Services\EditorVariableCatalogService::items($context);
    foreach ($items as $item) contactRoleAssert(!preg_match('/^\{wenzel[._]/',$item['token']),'Old prefix offered for insertion');
    contactRoleAssert(in_array('{mandant_innendienst_telefon}',array_column($items,'token'),true),'New phone token missing from picker');
}
echo "Tenant variable aliases: text/mail, both braces, all signatures, offer isolation, sales fallback and insertion catalogs passed.\n";
