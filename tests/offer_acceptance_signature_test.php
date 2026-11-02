<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';

use App\Services\OfferBlockEditorRegistry as Registry;
use App\Services\OfferBlockInstanceService as Instances;
use App\Views\OfferBlockRenderer;
use App\Views\OfferAcceptanceSignatureRenderer as Signature;

$template = instanceTestTemplate([
    'code'=>'custom.acceptance_signature.annahme', 'name'=>'Schriftliche Angebotsannahme',
    'default_title'=>'Schriftliche Angebotsannahme', 'default_content'=>'',
    'config_json'=>'{"editor":"acceptance_signature"}',
    'default_page_break_before'=>0, 'group_code'=>'terms',
]);
contactRoleAssert(Registry::kind($template)==='acceptance_signature','Signature kind lost.');
contactRoleAssert(Registry::label('acceptance_signature')==='Unterschriftenblock','Catalog label missing.');
contactRoleAssert(!Registry::isFreightMatrix($template+['title'=>'Unterschrift Frachtkosten']),'User title misclassified signature as a freight matrix.');
$pdo=instanceTestPdo();
Instances::create($pdo,$template,10,100,77);
$stored=instanceTestRows($pdo)[0];
$block=$stored+['config_json'=>$template['config_json']];
$data=App\Services\OfferBlockDataService::effectiveInstanceData($block);
contactRoleAssert($stored['content']==='' && $stored['is_enabled']===1,'Empty signature was not stored as an enabled block.');
contactRoleAssert(App\Services\OfferValidationService::blockHasContent($block,[]),'Blank writing fields incorrectly treated as missing content.');
contactRoleAssert(!App\Services\OfferValidationService::isDailyTermsBlock($block+['name'=>'Tagespreisbedingungen']),'Signature must not satisfy required daily terms.');
contactRoleAssert(App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms('', $block)==='', 'Signature acquired payment terms.');
$before=instanceTestRows($pdo);
$queryBefore=$pdo->queryCount;
$html=OfferBlockRenderer::structuredHtml($block,$data);
contactRoleAssert($pdo->queryCount===$queryBefore,'Rendering made database queries.');
contactRoleAssert(instanceTestRows($pdo)===$before,'Rendering modified the offer.');
foreach(['Kunde'=>1,'Mandant'=>1,'Unterschrift'=>2,'Ort'=>2,'Datum'=>2] as $text=>$count) {
    contactRoleAssert(substr_count($html,'>'.$text.'<')===$count,'Missing/duplicated writing field: '.$text);
}
contactRoleAssert($html===Signature::html(),'Stored instance lost its signature.');
contactRoleAssert(OfferBlockRenderer::structuredPlain($block,$data)!=='','Blank signature filtered as empty.');
contactRoleAssert(OfferBlockRenderer::structuredHtml(['config_json'=>'{"editor":"free_text"}'],[])==='','Ordinary free text acquired a signature.');
contactRoleAssert(!str_contains($html,date('Y-m-d')),'A signing date was prefilled.');

$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
$settings=['margin_left'=>15,'margin_right'=>15,'font_family'=>'Helvetica','font_size_base'=>10];
$css=App\Views\OfferPdfDocumentRenderer::styles($settings);
foreach(['normal'=>null,'page-end'=>235] as $name=>$top) {
    $mpdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_top'=>20,'margin_bottom'=>20,'simpleTables'=>true]);
    $mpdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
    if($top!==null){$mpdf->WriteHTML('<p>Vorheriger Inhalt</p>');$mpdf->SetY($top);}
    $mpdf->WriteHTML($html,Mpdf\HTMLParserMode::HTML_BODY);
    contactRoleAssert($mpdf->page===($top===null?1:2),'Signature split or failed to move to next page.');
    $mpdf->Output($out.'/signature-'.$name.'.pdf','F');
    $native=new App\Pdf\SimplePdf();
    $native->setFooter('Synthetische PDF-Prüfung');
    if($top!==null){$native->paragraph('Vorheriger Inhalt');$native->setYFromTop($native->mmToPt($top));}
    Signature::native($native,15,15);
    $bytes=$native->output();
    $reader=new Mpdf\Mpdf(['tempDir'=>$out.'/reader']);
    $pages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($bytes));
    contactRoleAssert($pages===($top===null?1:2),'Native fields split or failed to move to next page.');
    file_put_contents($out.'/signature-native-'.$name.'.pdf',$bytes);
}
echo "PASS: signature type, stored instance, empty content, six writing fields, no render queries/writes, mPDF/native page-end handling.\n";
