<?php
declare(strict_types=1);
function preferenceCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
ob_start();require __DIR__.'/support/tender_submission_preference_page.php';$html=ob_get_clean();
$dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
preferenceCheck($xpath->query('//select[@name="submission_type"]/option')->length===4,'Missing submission options');
preferenceCheck($xpath->query('//input[@name="submission_email" and @type="email" and @maxlength="254"]')->length===1,'Missing bounded email input');
preferenceCheck(str_contains($html,'wc-form-grid wc-form-grid--pickers'),'Shared picker layout missing');
preferenceCheck(str_contains($html,'data-tender-portal-fields'),'Portal group missing');
preferenceCheck($xpath->query('//*[@data-tender-portal-fields]/*[contains(@class,"wc-field")]')->length===4,'Portal fields do not share subgrid rows');
$scriptHash=substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/tenant-tender-form.js'),0,16);
preferenceCheck(str_contains($html,'tenant-tender-form.js?v='.$scriptHash),'Asset content version missing');
preferenceCheck(!str_contains($html,'portal_password_encrypted'),'Encrypted credentials exposed');
// Before migration the entire existing portal form remains available.
$submissionData=null;ob_start();require dirname(__DIR__).'/app/Views/tenancy/tender-form.php';$legacy=ob_get_clean();
preferenceCheck(!str_contains($legacy,'name="submission_type"')&&str_contains($legacy,'name="tender_link"'),'Migration gate changed legacy form');
echo "Submission preference view: options, bounded email, shared picker/subgrid layout, pre-migration fallback and content hash passed.\n";
