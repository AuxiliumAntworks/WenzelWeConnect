<?php
// Included only by the guarded disposable MariaDB workflow fixture.
$pdo->exec('CREATE TABLE tenant_design_profiles(scope_id INT PRIMARY KEY,tenant_id INT NULL,values_json JSON,revision INT)');
$base=App\Tenancy\TenantDesignCatalog::defaults();
$base['admin_footer_company_name']='Shared base';
$insert=$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(?,?,?,?)');
$insert->execute([0,null,json_encode($base),1]);
$insert->execute([$w,$w,json_encode(['pdf_header_text'=>'Wenzel only','pdf_footer_left_template'=>'Wenzel footer']),2]);
$insert->execute([$g,$g,json_encode(['pdf_header_text'=>'GlobalMind only','pdf_footer_left_template'=>'']),3]);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($g,3,'offers','action.offers.pdf.open',1)");
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.pdf.open'");
$pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$g AND role_id=3");
$pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES($g,3,'all_read',1)");
$pdfDesign=new App\Tenancy\TenantOfferPdfDesign($pdo);
$first=$pdfDesign->forOffer(1,$w,1);
$foreign=$pdfDesign->forOffer(1,$g,4);
repairAssert($first['values']['pdf_header_text']==='Wenzel only','Own PDF design missing');
repairAssert($foreign['values']['pdf_header_text']==='GlobalMind only'&&$foreign['values']['pdf_footer_left_template']==='','Wenzel or nonblank fallback leaked');
repairAssert($foreign['values']['admin_footer_company_name']==='Shared base','Explicit base inheritance missing');
$fails(fn()=>$pdfDesign->forOffer(1,$w,4));
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.open',0)");
$fails(fn()=>$pdfDesign->forOffer(1,$w,1));
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.pdf.open'");
$base['pdf_font_size_base']='12';
$pdo->prepare('UPDATE tenant_design_profiles SET values_json=?,revision=revision+1 WHERE scope_id=0')->execute([json_encode($base)]);
$next=$pdfDesign->forOffer(1,$w,1);
repairAssert($next['sha256']!==$first['sha256']&&$next['values']['pdf_font_size_base']==='12','Base revision/value change not reflected');
repairAssert($first['values']['pdf_font_size_base']==='10','Captured design mutated');
$pdo->exec("DELETE FROM tenant_design_profiles WHERE scope_id=$g");
$fails(fn()=>$pdfDesign->forOffer(1,$g,4));
$pdo->prepare('UPDATE tenant_design_profiles SET values_json=? WHERE scope_id=?')->execute([json_encode(['logo'=>'https://example.invalid/logo.svg']),$w]);
try{$pdfDesign->forOffer(1,$w,1);throw new RuntimeException('External logo accepted');}catch(InvalidArgumentException){}
$pdo->exec('DELETE FROM tenant_design_profiles WHERE scope_id=0');
$fails(fn()=>$pdfDesign->forOffer(1,$w,1));
echo "PDF design snapshots: explicit offer access, tenant/base inheritance, blank values, revisions, missing profiles and external-logo rejection passed.\n";
