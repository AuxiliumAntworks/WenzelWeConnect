<?php
// Runs within the existing isolated design-profile suite.
$linePost=static fn(string $color,string $width):array=>['present'=>['pdf_line_01_color','pdf_line_01_width_mm'],'own'=>['pdf_line_01_color'=>'1','pdf_line_01_width_mm'=>'1'],'pdf_line_01_color'=>$color,'pdf_line_01_width_mm'=>$width];
$save(4,0,'design',$linePost('#82BC21','0,35'));
$save(4,2,'design',$linePost('#123456','0,75'));
repairAssert(App\Services\PdfLineStyleService::read($pdo,2)['pdf_line_01_width_mm']==='0.75','Line width roundtrip');
repairAssert(App\Services\PdfLineStyleService::read($pdo,1)['pdf_line_01_color']==='#82BC21','Line tenant isolation');
$pdo->beginTransaction();$capture=(new App\Tenancy\TenantOfferPdfSettings())->capture($pdo,2);$pdo->commit();
repairAssert(($capture['block_lines_all']??false)===true,'New snapshot lost block heading rollout version');
repairAssert(($capture['block_lines_subheadings_only']??false)===true,'New snapshot lost subheading-only rollout version');
$save(4,2,'design',$linePost('#654321','1'));
repairAssert(App\Services\PdfLineStyleService::captured(['tenant_id'=>2,'pdf_settings'=>$capture])['pdf_line_01_color']==='#123456','Captured lines changed');
$fails(fn()=>App\Services\PdfLineStyleService::captured(['tenant_id'=>1,'pdf_settings'=>$capture]),DomainException::class);
foreach([['bad','0.35'],['#123456','0'],['#123456','3.01'],['#123456','INF']] as [$color,$width])$fails(fn()=>$save(4,2,'design',$linePost($color,$width)),InvalidArgumentException::class);
foreach([2,3] as $actor)$fails(fn()=>$save($actor,2,'design',$linePost('#123456','0.5')),DomainException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=4');$fails(fn()=>$save(4,2,'design',$linePost('#123456','0.5')),DomainException::class);$pdo->exec('INSERT INTO user_roles VALUES(4,1)');
$beforeLine=$service->load(4,2);
$pdo->exec("CREATE TRIGGER line_audit_failure BEFORE INSERT ON tenant_design_parameter_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$fails(fn()=>$save(4,2,'design',$linePost('#123456','0.5')),PDOException::class);$pdo->exec('DROP TRIGGER line_audit_failure');
repairAssert($service->load(4,2)['version']===$beforeLine['version'],'Line audit failure did not roll back');
echo "PASS: line style save/reload, decimal comma, tenant isolation, frozen values, limits, denied/blocked/revoked actors and audit rollback.\n";
