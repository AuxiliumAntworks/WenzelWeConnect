<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
require __DIR__.'/support/tenant_offer_pdf_list_fixture.php';

$items=[
    'Das Testunternehmen erfasst alle Abholungen selbst im System.',
    'Die Erfassung muss spätestens am vereinbarten Vortag erfolgen. Für besonders kurzfristige Sendungen bestätigen wir den möglichen Abholtermin nach einer gesonderten Abstimmung mit dem zuständigen Ansprechpartner.',
    'Voraussetzung für eine Abholung am nächsten Werktag ist, dass die Sendungen und die dazugehörigen Papiere ab Arbeitsbeginn ladebereit sind. Bei der Abholung muss ein Zeitfenster von mindestens vier Stunden zur Verfügung stehen.',
    ['content'=>'Mehrteilige Hinweise bleiben auch mit untergeordneten Angaben vollständig erhalten.','items'=>['Ein verschachtelter längerer Hinweis prüft denselben Blocksatz innerhalb seiner eigenen verfügbaren Textbreite und darf den Einzug des übergeordneten Hinweises nicht verändern.']],
    'Preise beinhalten keinen Lkw mit Hebebühne. Falls dieser erforderlich ist, wird dafür vor der Abholung eine gesonderte Preisvereinbarung getroffen.',
];
$content=json_encode(['blocks'=>[['type'=>'list','data'=>['style'=>'unordered','items'=>$items]]]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$fixture=listIconTestFixture($stand,$content);
foreach(['short','long'] as $length) {
    $testContent=$content;
    if($length==='long') {
        $long=[];for($i=1;$i<=50;$i++)$long[]='Prüfpunkt '.sprintf('%02d',$i).': '.$items[1];
        $testContent=json_encode(['blocks'=>[['type'=>'list','data'=>['style'=>'unordered','items'=>$long]]]],JSON_THROW_ON_ERROR);
    }
    $rows=['blocks'=>[
        pdfDocumentTestBlock('custom.notes','Abholhinweise','free_text',['text_align'=>'justify','post_content'=>$content],['id'=>2,'offer_id'=>10,'display_number'=>'1','content'=>$testContent]),
    ],'freight'=>[]];
    $test=$stand;unset($test['sha256']);$test['content']['offer_block_instances']=$rows['blocks'];
    foreach($test['content']['offer_block_instances'] as &$block){$block['config_json']=json_encode($block['config_json']);$block['sort_order']=$block['id'];}unset($block);
    $legacy=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null);
    $tenant=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
    $expected=$length==='long'?56:12;
    foreach(['legacy'=>$legacy,'tenant'=>$tenant] as $kind=>$html) {
        $dom=new DOMDocument();@$dom->loadHTML($html);$xp=new DOMXPath($dom);
        $cells=$xp->query('//td[@class="w-icon-list-text"]');
        contactRoleAssert($cells->length===$expected,'List/main/post entries missing in '.$kind);
        foreach($cells as $cell)contactRoleAssert(str_contains($cell->getAttribute('style'),'text-align:justify;'),'Missing cell justification in '.$kind);
        if($output){
            $html=str_replace(e(editorjs_default_unordered_list_icon_src()),e($fixture['root'].'/'.$fixture['path']),$html);
            $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-list-align-mpdf','default_font'=>'dejavusans','format'=>'A4']);
            $pdf->simpleTables=true;$pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
            foreach(explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html) as $index=>$part){if($index)$pdf->AddPage();$pdf->WriteHTML($part);}
            file_put_contents($output.'/list-align-'.$length.'-'.$kind.'.pdf',$pdf->Output('','S'));
        }
    }
}
echo "PASS rendered list alignment: both PDF composers, main/post text, nesting and 50-item page flow.\n";
