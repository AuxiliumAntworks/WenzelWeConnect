<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Prepared display data for the existing user editor. */
final class UserEditPageService
{
    public function data(PDO $pdo,array $data,array $query,array &$state,bool $canConfigure): array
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
