<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Core\Audit;

final class UserRoleEditorService
{
    public static function process(PDO $pdo, int $actorId, bool $isSysadmin, array $query, array $input, array $server): array
    {

    $id=(int)($query['id'] ?? 0);
    $role=['id'=>0,'name'=>'','code'=>'','description'=>'','is_system'=>0]; $rolePerms=[];
    if($id){ $stmt=$pdo->prepare('SELECT * FROM roles WHERE id=:id LIMIT 1'); $stmt->execute([':id'=>$id]); $role=$stmt->fetch() ?: $role; $stmt=$pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id=:id'); $stmt->execute([':id'=>$id]); $rolePerms=array_map('intval', array_column($stmt->fetchAll(), 'permission_id')); }
    if ($id > 0 && strtolower((string)($role['code'] ?? '')) === 'sysadmin' && !$isSysadmin) {
        return ['status'=>403, 'error'=>'Die Sysadmin-Rolle darf ausschließlich von einem Sysadmin verwaltet werden.'];
    }
    $permissions=$pdo->query('SELECT * FROM permissions ORDER BY category, name')->fetchAll();
    $byCat=[]; foreach($permissions as $perm){ $byCat[(string)$perm['category']][]=$perm; }
    $approvalPolicyAvailable=(new ApprovalRequirementService($pdo))->available();
    if($server['REQUEST_METHOD']==='POST'){
        $approvalValues=ApprovalRequirementService::input($input);
        $approvalExpected=$approvalValues?ApprovalRequirementService::expected($input):[];
        $name=trim((string)($input['name'] ?? '')); $code=strtolower(trim((string)($input['code'] ?? ''))); $description=trim((string)($input['description'] ?? ''));
        $code=preg_replace('/[^a-z0-9_.-]+/', '.', $code); $code=trim((string)$code, '.');
        if (($code === 'sysadmin' || strtolower($name) === 'sysadmin') && !$isSysadmin) {
            return ['status'=>403, 'error'=>'Die Sysadmin-Rolle darf ausschließlich von einem Sysadmin verwaltet werden.'];
        }
        if($name==='' || $code===''){ return ['status'=>422, 'error'=>'Name und Code sind Pflichtfelder.']; }
        $pdo->beginTransaction();
        try {
        if($id){ $pdo->prepare('UPDATE roles SET name=:name, code=:code, description=:description, updated_at=NOW() WHERE id=:id')->execute([':name'=>$name,':code'=>$code,':description'=>$description,':id'=>$id]); }
        else { $pdo->prepare('INSERT INTO roles (name, code, description, is_system, created_at, updated_at) VALUES (:name,:code,:description,0,NOW(),NOW())')->execute([':name'=>$name,':code'=>$code,':description'=>$description]); $id=(int)$pdo->lastInsertId(); }
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id=:id')->execute([':id'=>$id]);
        foreach(($input['permissions'] ?? []) as $pid){ $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:rid,:pid)')->execute([':rid'=>$id,':pid'=>(int)$pid]); }
        (new ApprovalRequirementService($pdo))->save($actorId,'role',$id,$approvalValues,$approvalExpected);
        $pdo->commit();
        } catch (\Throwable $error) {if($pdo->inTransaction())$pdo->rollBack();throw $error;}
        Audit::log('role.saved', $actorId, 'role', (string)$id);
        return ['redirect'=>'/system/roles?saved=1'];
    }

    return ['data'=>get_defined_vars()];
    }
}
