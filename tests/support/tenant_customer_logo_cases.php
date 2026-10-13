<?php
// Included by the isolated MariaDB design suite with its synthetic users and profiles.
$logoWidth = App\Services\OfferCustomerLogoService::WIDTH_KEY;
$logoHeight = App\Services\OfferCustomerLogoService::HEIGHT_KEY;
$logoPost = static fn(string $w, string $h): array => ['present'=>[$logoWidth,$logoHeight], 'own'=>[$logoWidth=>'1',$logoHeight=>'1'], $logoWidth=>$w,$logoHeight=>$h];
$save(4,0,'design',$logoPost('60','18'));
$save(4,2,'design',$logoPost('45,5','12,5'));
repairAssert(App\Services\OfferCustomerLogoService::read($pdo,2)===['width'=>45.5,'height'=>12.5], 'Own logo dimensions lost');
repairAssert(App\Services\OfferCustomerLogoService::read($pdo,1)===['width'=>60.0,'height'=>18.0], 'Logo dimensions crossed tenant boundary');
$pdo->beginTransaction();$logoCapture=(new App\Tenancy\TenantOfferPdfSettings())->capture($pdo,2);$pdo->commit();
$save(4,2,'design',$logoPost('55','15'));
repairAssert(App\Services\OfferCustomerLogoService::captured(['tenant_id'=>2,'pdf_settings'=>$logoCapture])===['width'=>45.5,'height'=>12.5], 'Captured logo dimensions changed');
$fails(fn()=>App\Services\OfferCustomerLogoService::captured(['tenant_id'=>1,'pdf_settings'=>$logoCapture]),DomainException::class);
$save(4,2,'design',['present'=>[$logoWidth,$logoHeight]]);
repairAssert(App\Services\OfferCustomerLogoService::read($pdo,2)===['width'=>60.0,'height'=>18.0], 'Reset/inherited logo dimensions failed');
foreach([['0','18'],['101','18'],['60','61'],['NaN','18'],['','18'],['<script>','18']] as [$w,$h]) $fails(fn()=>$save(4,2,'design',$logoPost($w,$h)),InvalidArgumentException::class);
foreach([2,3] as $actor)$fails(fn()=>$save($actor,2,'design',$logoPost('50','15')),DomainException::class);
$beforeLogoAudit=(int)$pdo->query('SELECT COUNT(*) FROM tenant_design_parameter_history WHERE scope_id=2')->fetchColumn();
$save(4,2,'design',$logoPost('52','16'));
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_design_parameter_history WHERE scope_id=2')->fetchColumn()===$beforeLogoAudit+1,'Logo save not audited');
$pdo->exec('DELETE FROM user_roles WHERE user_id=4');
$fails(fn()=>$save(4,2,'design',$logoPost('50','15')),DomainException::class);
$pdo->exec('INSERT INTO user_roles VALUES(4,1)');
$fails(fn()=>App\Services\OfferCustomerLogoService::read($pdo,999),DomainException::class);
echo "OK: logo settings save/reload, decimal comma, inheritance, isolation, immutable capture, bounds, sysadmin, denied user, locked account, revoked role and audit\n";
