<?php
// Real mPDF, disposable MariaDB, synthetic letterheads; no external data or calls.
require_once dirname(__DIR__,2).'/vendor/autoload.php';
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$savedSession=$_SESSION??[];$savedGet=$_GET;$savedServer=$_SERVER;
$reportMedia=App\Services\LeadReportLetterheadService::class;
$pdo->exec('CREATE TABLE tenant_design_parameter_profiles(scope_id INT PRIMARY KEY,values_json LONGTEXT)');
$pdo->exec('CREATE TABLE tenant_design_parameter_assets(sha256 CHAR(64) PRIMARY KEY,mime_type VARCHAR(100),file_name VARCHAR(190),contents LONGBLOB)');
$pdo->exec('CREATE TABLE IF NOT EXISTS lead_entry_comments(id BIGINT PRIMARY KEY,lead_entry_id BIGINT,lead_id BIGINT,user_id INT,comment_text TEXT,created_at DATETIME)');
$heads=[];
foreach(['wenzel','global'] as $kind){
    $pdf=new Mpdf\Mpdf(['format'=>'A4','default_font'=>'dejavusans']);
    $pdf->WriteFixedPosHTML('<div style="font-size:8pt;color:#555">SYNTHETIC '.strtoupper($kind).' LETTERHEAD</div>',15,2,180,8);
    $bytes=$pdf->Output('',Mpdf\Output\Destination::STRING_RETURN);$sha=hash('sha256',$bytes);$heads[$kind]=['bytes'=>$bytes,'sha'=>$sha];
    $pdo->prepare('INSERT INTO tenant_design_parameter_assets VALUES(?,?,?,?)')->execute([$sha,'application/pdf',$kind.'.pdf',$bytes]);
}
$base=json_encode(['asset:report_letterhead_pdf'=>$heads['wenzel']['sha'],'report_pdf_use_letterhead'=>'1']);
$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(0,?),(?,?),(?,?)')->execute([$base,$w,'{}',$g,json_encode(['asset:report_letterhead_pdf'=>$heads['global']['sha']])]);
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$g,'leads',3)");
$pdo->exec("INSERT INTO leads(id,tenant_id,customer_id,responsible_user_id,created_by,status_code,lead_type_code,subject,created_at) VALUES(20001,$w,1,1,1,'open','phone','Synthetischer Leadbericht mit langem Betreff und Umlauten ÄÖÜ',NOW()),(20002,$g,1,1,1,'open','phone','Synthetischer Leadbericht mit langem Betreff und Umlauten ÄÖÜ',NOW())");
$wAccess=new App\Tenancy\LeadRecordAccess($pdo,1,$w);$gAccess=new App\Tenancy\LeadRecordAccess($pdo,1,$g);
try{
    repairAssert($reportMedia::load($pdo,20001,$wAccess)['bytes']===$heads['wenzel']['bytes'],'Wenzel lost inherited report letterhead');
    repairAssert($reportMedia::load($pdo,20002,$gAccess)['bytes']===$heads['global']['bytes'],'Global report used Wenzel letterhead');
    repairAssert($refused(fn()=>$reportMedia::load($pdo,20002,$wAccess)),'Foreign report media read permitted');
    $path=null;
    try{$reportMedia::with($pdo,20002,function($file)use(&$path){$path=$file;repairAssert(is_readable($file),'Report media unavailable during rendering');throw new RuntimeException('Synthetic render failure');},$gAccess);}catch(RuntimeException $expected){}
    repairAssert(is_string($path)&&!file_exists($path),'Letterhead temporary file leaked after render failure');
    $pdo->prepare('UPDATE tenant_design_parameter_assets SET contents=? WHERE sha256=?')->execute(['corrupt',$heads['global']['sha']]);
    repairAssert($refused(fn()=>$reportMedia::load($pdo,20002,$gAccess)),'Changed letterhead hash accepted');
    $pdo->prepare('UPDATE tenant_design_parameter_assets SET contents=? WHERE sha256=?')->execute([$heads['global']['bytes'],$heads['global']['sha']]);
    $pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('pdf_font_family','dejavusans',1) ON DUPLICATE KEY UPDATE setting_value='dejavusans'");
    $_SESSION=['user_id'=>1];$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];
    [, $wPdf]=App\Services\LeadPdfService::create($pdo,20001);
    $_GET=['tenant'=>$g];
    [, $gPdf]=App\Services\LeadPdfService::create($pdo,20002);
    repairAssert(str_starts_with($wPdf,'%PDF-')&&str_starts_with($gPdf,'%PDF-'),'Bound lead report not generated');
    // Nutzerentscheidung 25.11.2026: Lead-Bericht weiterer Mandanten im Design des Mandanten (Schrift, Listensymbol);
    // Wenzel ohne eigene Schrift unverändert. Synthetisches 1x1-PNG als Listensymbol, eigene Schrift nur für Global Mind.
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAwS2OUAAAAABJRU5ErkJggg==');
    $iconSha=hash('sha256',$png);
    $pdo->prepare('INSERT IGNORE INTO tenant_design_parameter_assets VALUES(?,?,?,?)')->execute([$iconSha,'image/png','icon.png',$png]);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['asset:report_letterhead_pdf'=>$heads['global']['sha'],'pdf_font_family'=>'dejavuserif','asset:main_icon'=>$iconSha]),$g]);
    $iconTemps=static fn():array=>glob(sys_get_temp_dir().'/weconnect-lead-icon-*')?:[];
    $iconBefore=$iconTemps();
    $_GET=['tenant'=>$g];[, $gDesignPdf]=App\Services\LeadPdfService::create($pdo,20002);
    $_GET=['tenant'=>$w];[, $wDesignPdf]=App\Services\LeadPdfService::create($pdo,20001);
    repairAssert(str_contains($gDesignPdf,'DejaVuSerif') && !str_contains($wDesignPdf,'DejaVuSerif'),'Mandantenschrift nicht im Global-Bericht oder in Wenzel übernommen');
    repairAssert($iconTemps()===$iconBefore,'Temporäres Listensymbol nicht aufgeräumt');
    // Grundmandant GM-3b-2 (26.11.2026): auch der Bestandsmandant nutzt sein Mandantendesign (eigene Schrift wirkt).
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['pdf_font_family'=>'dejavuserif']),$w]);
    $_GET=['tenant'=>$w];[, $wOwnPdf]=App\Services\LeadPdfService::create($pdo,20001);
    repairAssert(str_contains($wOwnPdf,'DejaVuSerif'),'Mandantenschrift des Bestandsmandanten nicht übernommen');
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute(['{}',$w]);
    if($qa=getenv('WECONNECT_LEAD_PDF_QA')){file_put_contents($qa.'/lead-global-design.pdf',$gDesignPdf);file_put_contents($qa.'/lead-wenzel-design.pdf',$wDesignPdf);}
    $pdo->prepare('UPDATE tenant_design_parameter_assets SET mime_type=? WHERE sha256=?')->execute(['application/x-unknown',$iconSha]);
    $_GET=['tenant'=>$g];
    repairAssert($refused(fn()=>App\Services\LeadPdfService::create($pdo,20002)),'Listensymbol des Mandanten wurde nicht verwendet');
    $_GET=['tenant'=>$w];[, $wStill]=App\Services\LeadPdfService::create($pdo,20001);
    repairAssert(str_starts_with($wStill,'%PDF-'),'Wenzel-Bericht hängt vom Mandantensymbol ab');
    $pdo->prepare('UPDATE tenant_design_parameter_assets SET mime_type=? WHERE sha256=?')->execute(['image/png',$iconSha]);
    $pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['asset:report_letterhead_pdf'=>$heads['global']['sha']]),$g]);
    $qa=getenv('WECONNECT_LEAD_PDF_QA');
    if($qa){
        repairAssert($qa===dirname(__DIR__,2).'/tmp/pdfs','Unexpected QA output directory');
        if(!is_dir($qa))mkdir($qa,0700,true);
        file_put_contents($qa.'/lead-wenzel-bound.pdf',$wPdf);file_put_contents($qa.'/lead-global-bound.pdf',$gPdf);
    }
    $_GET=['tenant'=>$w];
    repairAssert($refused(fn()=>App\Services\LeadPdfService::create($pdo,20002)),'Direct PDF download crossed tenant');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    repairAssert($refused(fn()=>$reportMedia::load($pdo,20001,$wAccess)),'Locked actor read report letterhead');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
}finally{
    $_SESSION=$savedSession;$_GET=$savedGet;$_SERVER=$savedServer;unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Lead reports: record-bound letterhead, configured inheritance, real mPDF output, direct access, hash validation and temporary cleanup passed.\n";
