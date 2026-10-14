<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_group_parity_test.php';
use App\Services\OfferPdfCompanySection as Company;
$dir=getenv('WECONNECT_COMPANY_SECTION_OUTPUT');if(!$dir)throw new RuntimeException('Isolated output required');if(!is_dir($dir))mkdir($dir,0700,true);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_company_section_enabled INTEGER)');
$contactPdo->exec('INSERT INTO offer_templates VALUES(201,0),(202,NULL),(203,1)');
$originalRows=$rows;$originalStand=$test;
$baseline=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null);
$originalData=$contactPdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();
foreach([201=>'daily',202=>'annual',203=>'explicit-visible'] as $templateId=>$name){
 $o=$offer;$o['template_id']=$templateId;
 $enabled=Company::forOffer($contactPdo,$o);
 $filtered=Company::rows($rows,$enabled);
 $html=App\Views\OfferPdfDocumentRenderer::bodyHtml($o,$filtered,$settings,null);
 contactRoleAssert(str_contains($html,'Unternehmen')===$enabled,'Group title leaked or lost '.$name);
 contactRoleAssert(str_contains($html,'Ansprechpartner')&&str_contains($html,'Auftragskontakt'),'Other contact sections lost');
 if($enabled)contactRoleAssert($html===$baseline,'Annual/visible HTML changed');
 else contactRoleAssert(!str_contains($html,'contact-company-output'),'Company data leaked');
 $s=$test;unset($s['sha256']);$s['content']['offer']['template_id']=$templateId;
 $s['catalogs']['template'][$templateId]=['id'=>$templateId,'pdf_company_section_enabled'=>$templateId===202?null:($enabled?1:0)];
 $before=$contactPdo->queryCount;
 $tenantHtml=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 contactRoleAssert(str_contains($tenantHtml,'Unternehmen')===$enabled,'Tenant title leak/loss');
 contactRoleAssert($before===$contactPdo->queryCount,'Snapshot live read');
 $s['sha256']=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));
 file_put_contents($dir.'/'.$name.'-tenant.pdf',(new App\Tenancy\TenantOfferPdfRenderer($dir.'/mpdf'))->render($s));
 file_put_contents($dir.'/'.$name.'-legacy.pdf',App\Services\OfferPdfGenerationService::render($contactPdo,$o,$rows,$settings,null,null));
 file_put_contents($dir.'/'.$name.'.html',$html);
}
contactRoleAssert($originalRows===$rows && $originalStand===$test,'Input arrays mutated');
contactRoleAssert($originalData===$contactPdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll(),'Saved blocks changed');
// Absence of children must not revive the automatic company fallback.
$missing=$rows;$missing['blocks']=[$group];$hidden=Company::rows($missing,false);
$h=App\Views\OfferContactRenderer::groupPdfHtml($hidden['blocks'],$offer,$hidden,$group);
contactRoleAssert(!str_contains($h,'Unternehmen')&&str_contains($h,'Ansprechpartner'),'Missing-child fallback leaked');
// Explicitly hidden group must also ignore company child rows supplied by an older caller.
$legacyRows=$rows;$legacyRows['_contactPresentation']['company_hidden']=true;
contactRoleAssert(!str_contains(App\Views\OfferContactRenderer::groupPdfHtml($rows['blocks'],$offer,$legacyRows,$group),'Unternehmen'),'Legacy caller revived company');
contactRoleAssert(Company::enabled([])&&Company::enabled(['pdf_company_section_enabled'=>null]),'Historical default');
foreach(['bad',[],2] as $invalid){try{Company::enabled(['pdf_company_section_enabled'=>$invalid]);throw new RuntimeException('Invalid visibility accepted');}catch(DomainException){}}
echo "PASS: company omitted from actual daily legacy/tenant PDFs; annual HTML unchanged; other contacts retained; missing-child fallback suppressed; saved input preserved; snapshots use no live reads.\n";

// Validate snapshots without technical children and with company ordered last (reported 2.3 case).
foreach(['missing','company-last'] as $case){
 $s=$test;unset($s['sha256']);$s['content']['offer']['template_id']=201;$s['catalogs']['template'][201]=['id'=>201,'pdf_company_section_enabled'=>0];
 if($case==='missing')$s['content']['offer_block_instances']=[$s['content']['offer_block_instances'][0]];
 else foreach($s['content']['offer_block_instances'] as &$b){$d=json_decode($b['data_json'],true)?:[];$d['offer_manual_order']=App\Services\OfferContactBlockService::isCompany($b)?90:10;$b['data_json']=json_encode($d);}unset($b);
 $html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 contactRoleAssert(!str_contains($html,'Unternehmen')&&str_contains($html,'Ansprechpartner')&&str_contains($html,'Auftragskontakt'),'Snapshot fallback/order '.$case);
}
echo "PASS: captured missing-child fallback and company-last order.\n";
