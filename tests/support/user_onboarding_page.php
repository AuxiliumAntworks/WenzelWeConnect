<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function view_header(string $title): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system">';
}
function view_footer(): void { echo '<script src="/vendor/uikit/uikit.min.js"></script></body></html>'; }
function page_start(string $title): void {
    view_header($title);
    echo '<main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Benutzer</div><h1 class="wc-page-header__title">'.e($title).'</h1></div></header>';
}
function page_end(): void { echo '</main>'; view_footer(); }
function selected(mixed $a, mixed $b): string { return (string)$a===(string)$b?' selected':''; }
function checked(bool $value): string { return $value?' checked':''; }
function current_user_id(): int { return 1; }
function alert_saved(): void {}
function status_label(string $status): string { return e($status); }
function current_user_is_superadmin(): bool { return true; }
function current_user_is_sysadmin(): bool { return true; }
 $originalPolicyAvailable=true;$originalPolicyExpected=1;
$scenario=$argv[1] ?? 'new';
if (in_array($scenario,['profile','profile-disabled'],true)) {
    $profile=['name'=>'Änne Muster','email'=>'anne@example.test','status'=>'active'];
    $profile['device_authentication_required']=$scenario==='profile-disabled'?0:1;
    $roleNames=['Vertrieb'];
    $query=$userPreferenceDefinitions=$userPreferenceValues=$m365Connections=[];
    $userPreferenceError=$m365Error='';$m365Result=null;
    require __DIR__.'/../../app/Views/users/profile.php';
    exit;
}
if (in_array($scenario,['list','list-disabled'],true)) {
    $q=$statusFilter='';$roleFilter=0;$roleOptions=[];$statusOptions=['active'];$statusLabels=['active'=>'aktiv'];
    $stats=['total'=>1,'active'=>1,'inactive'=>0,'deleted'=>0,'without_contact'=>1,'without_role'=>0];
    $users=[['id'=>7,'name'=>'Änne Muster','username'=>'anne.muster','email'=>'anne.muster@example.test','status'=>'active','roles'=>'Vertrieb','role_codes'=>'sales','last_login_at'=>'']];
    $statusBadge=static fn(string $status): string=>e($status);
    if($scenario==='list-disabled')$users=[['id'=>7,'name'=>'Änne Muster','first_name'=>'Änne','last_name'=>'Muster','email'=>'anne@example.test','username'=>'anne.muster','status'=>'active','roles'=>'Vertrieb','role_codes'=>'sales','last_login_at'=>null,'device_authentication_required'=>0]];
    $stats['device_authentication_disabled'] = \App\Services\UserDeviceAuthenticationPolicy::countDisabled($users);
    require __DIR__.'/../../app/Views/system/users.php';
    exit;
}
if ($scenario==='networks') {
    $_SESSION=[];$_SERVER=['REMOTE_ADDR'=>'192.0.2.20','REQUEST_METHOD'=>'GET'];
    $edit=null;$rows=$testAccessRows=[];$testAccessCreated=null;$networkBasePath='/system/networks';
    require __DIR__.'/../../app/Views/system/trusted-networks.php';
    exit;
}
if (str_starts_with($scenario,'invite')) {
    $validInvite=$scenario!=='invite-invalid';
    $user=['name'=>'Änne Muster mit einem besonders langen Familiennamen','email'=>'anne.muster.mit.langem.namen@example.test'];
    $error=$validInvite?'':'Der Einladungslink ist ungültig, bereits verwendet oder abgelaufen.';
    $token='synthetic-token';
    require __DIR__.'/../../app/Views/auth/invitation.php';
    exit;
}
$id=in_array($scenario,['edit','disabled','long','missing-migration'],true)?7:0;
$u=['username'=>'anne.muster','email'=>'anne.muster@example.test','first_name'=>'Änne','last_name'=>'Muster','name'=>'Änne Muster','status'=>'active','two_factor_enabled'=>1];
$devicePolicyAvailable=$scenario!=='missing-migration';
$devicePolicyExpected=$scenario==='disabled'?0:1;
$u['device_authentication_required']=$devicePolicyExpected;
if($scenario==='long'){$u['first_name']='Änne mit langem Vornamen';$u['last_name']='Muster mit besonders langem Familiennamen';}
$formErrors=$scenario==='error'?['Die E-Mail-Adresse ist bereits bei einem Benutzer hinterlegt.']:[];
$loadWarnings=$devices=$userRoles=$contactOptions=[];
$targetIsDeleted=$hasContactLink=$hasActiveDevice=false;
$totpSetupNotice=null;
$userColumns=['signature_text'=>true];
$sysadminCount=1;
$roles=[['id'=>2,'name'=>'Vertrieb']];
$approvalPolicyAvailable=$scenario!=='missing-migration';
$salesAssignmentUserData=['canConfigure'=>false];
$notificationPreferencesData=['id'=>0];
$u['tender_original_documents_required']=$scenario==='disabled'?0:1;$originalPolicyExpected=$u['tender_original_documents_required'];$originalPolicyAvailable=$scenario!=='missing-migration';
require __DIR__.'/../../app/Views/users/edit.php';
