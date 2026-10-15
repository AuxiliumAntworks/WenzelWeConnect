<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_company_contact_test.php';
$out=getenv('WECONNECT_COMPANY_LAYOUT_OUTPUT');
if(!$out)throw new RuntimeException('Isolated output directory required');
$original=$company;
foreach(['annual','daily','custom'] as $kind) {
    foreach([1,0] as $visible){
        $test=$company;$test['content']['offer']['template_id']=101;
        $test['catalogs']['template'][101]=['id'=>101,'pdf_layout_key'=>$kind,'pdf_company_section_enabled'=>$visible];
        $html=$composer->compose($test)['body_html'];
        documentAssert(str_contains($html,'Beispiel &amp; Partner GmbH')===(bool)$visible,'Wrong company visibility '.$kind);
        documentAssert(str_contains($html,'Standort Graz')===(bool)$visible,'Wrong branch visibility '.$kind);
        if($visible)documentAssert(str_contains($html,'<b>Beispiel &amp; Partner GmbH</b>'),'Layout not shared '.$kind);
        file_put_contents($out.'/'.$kind.'-'.($visible?'visible':'hidden').'.pdf',$renderer->render($sign($test)));
    }
}
documentAssert($company===$original,'Captured data modified');
documentAssert($guard->calls===0,'Live database read while rendering');
echo "PASS: annual, daily and other templates share layout; hidden stays hidden; captured data unchanged; no live reads.\n";
