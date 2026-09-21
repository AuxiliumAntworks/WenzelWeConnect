<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Tenancy/PermissionFormContext.php';
use App\Tenancy\PermissionFormContext;
$secret=bin2hex(random_bytes(32));
$context=['actor'=>1,'tenant'=>2,'scope'=>'offers','type'=>'user_override','subject'=>3,'expected'=>null];
$signed=PermissionFormContext::sign($context,$secret);
$verified=PermissionFormContext::verify($signed['context'],$signed['signature'],$secret,1);
if (array_diff_assoc($context,array_intersect_key($verified,$context))) { throw new RuntimeException('Context changed'); }
foreach ([
    [$signed['context'].'x',$signed['signature'],$secret,1],
    [$signed['context'],$signed['signature'],'wrong-key',1],
    [$signed['context'],$signed['signature'],$secret,2],
    [str_repeat('a',2049),'invalid',$secret,1],
] as $args) {
    try { PermissionFormContext::verify(...$args); } catch (DomainException) { continue; }
    throw new RuntimeException('Tampered context accepted');
}
$expired=PermissionFormContext::sign($context+['expires'=>time()-1],$secret);
try { PermissionFormContext::verify($expired['context'],$expired['signature'],$secret,1); throw new RuntimeException('Expired form accepted'); }
catch (DomainException) {}
echo "PASS: signed context, user/session binding, tamper and expiry rejection\n";
