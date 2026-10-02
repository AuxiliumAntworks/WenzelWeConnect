<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\UserDeviceAuthenticationPolicy as Policy;

function sameCount(int $expected, array $users, string $message): void {
    if (Policy::countDisabled($users) !== $expected) { throw new RuntimeException($message); }
}
sameCount(0, [], 'Empty list');
sameCount(0, [[], ['device_pairing_required'=>0], ['device_authentication_required'=>null], ['device_authentication_required'=>1]], 'Legacy and default accounts remain protected');
sameCount(2, [['device_authentication_required'=>0], ['device_authentication_required'=>'0'], ['device_authentication_required'=>'1']], 'Integer and PDO string exemptions counted');
sameCount(3, [['status'=>'active','device_authentication_required'=>0], ['status'=>'locked','device_authentication_required'=>0], ['_is_deleted'=>true,'device_authentication_required'=>0]], 'Same account population as overview total, regardless of status');
echo "user device count tests passed\n";
