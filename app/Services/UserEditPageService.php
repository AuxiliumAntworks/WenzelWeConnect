<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Prepared display data for the existing user editor. */
final class UserEditPageService
{
    public function data(PDO $pdo,array $data,array $query,array &$state,bool $canConfigure,int $actor=0): array
    {
        $id=(int)($data['id']??0);$devices=[];
        if($id>0){
            $stmt=$pdo->prepare('SELECT * FROM user_webauthn_credentials WHERE user_id=:uid ORDER BY revoked_at IS NULL DESC, created_at DESC');
            $stmt->execute([':uid'=>$id]);$devices=$stmt->fetchAll() ?: [];
        }
        $data['notificationPreferencesData']=[
            'id'=>$id, 'definitions'=>UserNotificationPreferenceService::definitions(),
            'values'=>UserPreferenceService::storedValues($pdo,$id),
            'error'=>(string)($state['notification_preferences_error']??''),
            'saved'=>!empty($query['notification_preferences_saved']),
        ];
        unset($state['notification_preferences_error']);
        $data['tenantAssignmentData']=$actor>0?(new \App\Tenancy\UserTenantAssignment($pdo))->page($actor,$id):null;
        if($data['tenantAssignmentData'] && isset($data['input']['tenant_assignment_expected'])) {
            $submitted=$data['input'];
            $data['tenantAssignmentData']['allowed']=array_map('intval',is_array($submitted['allowed_tenants']??null)?$submitted['allowed_tenants']:[]);
            $data['tenantAssignmentData']['primary']=(int)($submitted['primary_tenant_id']??0);
            $data['tenantAssignmentData']['expected']=(string)$submitted['tenant_assignment_expected'];
        }
        $data['microsoftAssignmentData']=$data['tenantAssignmentData']?(new \App\Tenancy\LeadMicrosoftBindings($pdo))->page($actor,$id):null;
        if($data['microsoftAssignmentData']) {
            $data['microsoftAssignmentData']['selection']=UserMicrosoftAssignmentService::selection($data['microsoftAssignmentData']['rows']);
            if(isset($data['input']['microsoft_assignment_expected']) && is_array($data['input']['microsoft_assignment']??null)) {
                $data['microsoftAssignmentData']['selection']=$data['input']['microsoft_assignment'];
                $data['microsoftAssignmentData']['expected']=(string)$data['input']['microsoft_assignment_expected'];
            }
        }
        $data['devices']=$devices;
        $data['hasActiveDevice']=(bool)array_filter($devices,static fn(array $device): bool=>empty($device['revoked_at']));
        $config=SalesAssignmentSettingsService::config($pdo);
        $data['salesAssignmentUserData']=[
            'id'=>$id,'canConfigure'=>$canConfigure,
            'allowed'=>in_array($id,$config['user_ids'],true),'recipient'=>$id>0&&$id===$config['recipient_id'],
            'error'=>(string)($state['sales_assignment_user_error']??''),
            'saved'=>!empty($query['sales_assignment_saved']),
        ];
        unset($state['sales_assignment_user_error']);
        $data['smsPermissionRows']=[];
        if($id>0 && SmsAccess::ready($pdo) && !\App\Auth\Auth::isViewAsActive() && !\App\Auth\Auth::isImpersonating()) {
            $actor=(int)(\App\Auth\Auth::user()['id']??0);
            $state['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $data['smsPermissionRows']=(new SmsAdministration($pdo))->userRows($actor,$id);
            foreach($data['smsPermissionRows'] as &$row)$row['fields']=\App\Tenancy\PermissionFormContext::sign([
                'actor'=>$actor,'tenant'=>(int)$row['id'],'user'=>$id,'type'=>'sms_user','revision'=>(int)$row['revision'],
            ],$state['tenant_permission_form_key']);
            unset($row);
        }
        return $data;
    }
}
