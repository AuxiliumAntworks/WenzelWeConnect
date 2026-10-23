<?php
use App\Services\FreightMatrixPdfSpacingService as MatrixSpacing;
$key=MatrixSpacing::KEY;
$beforeFlag=$_ENV['TENANT_DESIGN_PARAMETERS']??null;
$_ENV['TENANT_DESIGN_PARAMETERS']='1';
$save(4,0,'design',['present'=>[$key],$key=>'0,5']);
$save(4,2,'design',['present'=>[$key],'own'=>[$key=>'1'],$key=>'0,25']);
repairAssert($service->load(4,2)['effective'][$key]==='0.25','Matrix value did not reload');
repairAssert(MatrixSpacing::read($pdo,2)===0.25&&MatrixSpacing::read($pdo,1)===0.5,'Matrix tenant inheritance');
foreach(['-1','11','invalid','1e999'] as $bad)$fails(fn()=>$save(4,2,'design',['present'=>[$key],'own'=>[$key=>'1'],$key=>$bad]),InvalidArgumentException::class);
$before=$service->load(4,2)['version'];
foreach([2,3] as $denied)$fails(fn()=>$service->save($denied,2,$before,'design',['present'=>[$key],'own'=>[$key=>'1'],$key=>'0.4']),DomainException::class);
$save(4,2,'design',['present'=>[$key],'own'=>[],$key=>'0.9']);
repairAssert(MatrixSpacing::read($pdo,2)===0.5,'Inherited matrix spacing did not return');
$save(4,2,'design',['present'=>[$key],'own'=>[$key=>'1'],$key=>'0']);
repairAssert(MatrixSpacing::read($pdo,2)===0.0,'Explicit zero lost');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_design_parameter_history WHERE scope_id=2 AND after_values LIKE '%pdf_freight_matrix_large_row_padding_mm%'")->fetchColumn()>0,'Matrix save missing history');
if($beforeFlag===null)unset($_ENV['TENANT_DESIGN_PARAMETERS']);else $_ENV['TENANT_DESIGN_PARAMETERS']=$beforeFlag;
echo "OK: matrix spacing save/reload, decimal/zero/range, global sysadmin, normal/locked denial, history, inheritance and tenant isolation\n";
