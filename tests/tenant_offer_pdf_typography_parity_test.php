<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
use App\Tenancy\TenantOfferPdfSettings as Fonts;
use App\Views\ViewRenderer;
$typography=Fonts::typography($stand);
contactRoleAssert($typography['base']===App\Services\OfferPdfSettingsService::baseFontSize()&&$typography['description']===App\Services\OfferPdfSettingsService::descriptionFontSize(),'Captured typography differs from existing rules');
foreach([['0','',10.0,9.0],['2','1',6.0,5.0],['25','30',18.0,18.0],['11,5','7,25',11.5,7.25],['9','-1',9.0,8.0]] as [$base,$description,$expectedBase,$expectedDescription]){
 $sample=$stand;$sample['pdf_settings']['values']['pdf_font_size_base']=$base;$sample['pdf_settings']['values']['pdf_font_size_description']=$description;
 $fonts=Fonts::typography($sample);contactRoleAssert($fonts['base']===$expectedBase&&$fonts['description']===$expectedDescription,'Font limits/fallback/comma semantics changed');
}
contactRoleAssert(Fonts::typography($other)['base']===19.0&&Fonts::typography($other)['description']===19.0,'Other tenant inherited Wenzel typography');
$person=['id'=>17,'name'=>'Anna Muster mit langem Doppelnamen','email'=>'anna@example.invalid','area_name'=>'Transport','area_sort'=>10,'department_name'=>'Vertrieb','assignment_role'=>'processor','signature_user'=>null,'signature_text'=>"Mit freundlichen Grüßen\nAnna Muster\nDisposition"];
$stand['parties']['internal_contacts']=[17=>$person];$stand['content']['offer_contact_assignments']=[['offer_id'=>10,'contact_id'=>17,'assignment_role'=>'processor','show_on_pdf'=>1]];
$stand['assets']['images']['contacts']=[17=>['signature'=>null]];
$views=new ViewRenderer();$legacy=[];$tenant=[];
$legacy['persons']=App\Views\OfferContactRenderer::personsPdfHtml([$person]);
$before=$contactPdo->queryCount;
$tenant['persons']=(new App\Tenancy\TenantOfferPdfPersons())->render($stand,['block_code'=>'wenzel.contact_persons_placeholder'],[]);
contactRoleAssert($contactPdo->queryCount===$before,'Persons used live settings');
$central=array_fill_keys(['company_name','street','zip','city','country','phone','email','website','uid','company_register','court','legal_notes','certifications'],'');
$central=array_replace($central,['company_name'=>'Synthetische Logistik GmbH','street'=>'Musterstraße 1','zip'=>'8010','city'=>'Graz','country'=>'Österreich','email'=>'info@example.invalid']);
$stand['company_contact']=['tenant_id'=>7,'central'=>$central,'branches'=>[]];
$legacy['company']=App\Views\OfferContactRenderer::companyPdfHtml(['central'=>$central,'branches'=>[],'baseFontSize'=>App\Services\OfferPdfSettingsService::baseFontSize()]);
$tenant['company']=(new App\Tenancy\TenantOfferPdfCompanyContact())->render($stand,['block_code'=>'wenzel.company_contact_placeholder'],[]);
$block=['block_code'=>'surcharge.additional_services','title'=>'Zusatzleistungen'];
$items=[['title'=>'Avisierung & Zustellung','description'=>'Mit telefonischer Avisierung.','transit_time'=>'1–2 Werktage','price_mode'=>'absolute','price_value'=>'25','minimum_value'=>'','countries'=>['AT'],'included'=>false,'linked_service_option_id'=>0,'scale_rows'=>[]]];
$countryOptions=['AT'=>'Österreich'];$stand['destination_countries']=$countryOptions;
$legacy['services']=$views->render('offers/service-options/pdf',compact('block','items','countryOptions'));
$tenant['services']=(new App\Tenancy\TenantOfferPdfServices())->render($stand,$block,$items);
$legacyText=App\Views\OfferSignatureRenderer::textHtml($person);
$legacy['signature']=$views->render('offers/signature/role',['withGreeting'=>true,'graphicHtml'=>'','graphicHeightMm'=>0.0,'reservedGraphicHeightMm'=>0.0,'textHtml'=>$legacyText]);
$tenant['signature']=(new App\Tenancy\TenantOfferPdfSignature())->render($stand,'processor');
foreach($legacy as $name=>$html)contactRoleAssert($html===$tenant[$name],'Existing '.$name.' HTML changed');
if($output){
 foreach(['legacy'=>$legacy,'tenant'=>$tenant] as $kind=>$parts){
  $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-component-parity','default_font'=>'dejavusans','default_font_size'=>$settings['font_size_base']]);
  $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
  foreach($parts as $name=>$html)$pdf->WriteHTML('<h3>'.htmlspecialchars($name).'</h3>'.$html,Mpdf\HTMLParserMode::HTML_BODY);
  file_put_contents($output.'/typography-'.$case.'-'.$kind.'.pdf',$pdf->Output('','S'));
 }
}
echo "PASS component typography: exact legacy HTML for persons, company, services and signature; font limits and tenant isolation.\n";
