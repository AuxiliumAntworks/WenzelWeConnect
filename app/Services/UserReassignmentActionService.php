<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;

final class UserReassignmentActionService
{
    public static function process(PDO $pdo, array $query, array $input, array $server, ?int $actorId): array
    {

    $error = '';
    $sourceUserId = (int)($input['source_user_id'] ?? $query['source_user_id'] ?? 0);
    $targetUserId = (int)($input['target_user_id'] ?? $query['target_user_id'] ?? 0);
    // Nutzerentscheidung 28.11.2026 (GM-5): ohne aktiven Sysadmin nur Datensätze des Arbeitsmandanten.
    $scope = \App\Services\UserReassignmentService::scope($pdo, $actorId, $input['tenant'] ?? $query['tenant'] ?? null);
    $onlyTenant = $scope['tenant']; $pageTenantTabs = $scope['tabs']; $pageTenant = (int)$scope['tenant'];
    $tenantQuery = $pageTenantTabs !== [] ? '&tenant='.$pageTenant : ''; // Verwaltung (ZM-2b): keep the page tab
    $targets = \App\Services\UserReassignmentService::targets($pdo, $onlyTenant);
    $targetMap = [];
    foreach ($targets as $target) { $targetMap[\App\Services\UserReassignmentService::key($target)] = $target; }
    $targetKeys = array_values(array_map(static fn(array $target): string => \App\Services\UserReassignmentService::key($target), $targets));
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($input['reassign_action'] ?? '') === 'apply') {
        try {
            if ($sourceUserId <= 0) { throw new RuntimeException('Bitte einen Quellbenutzer auswählen.'); }
            if ($targetUserId <= 0) { throw new RuntimeException('Bitte einen Zielbenutzer auswählen.'); }
            if ($sourceUserId === $targetUserId) { throw new RuntimeException('Alter und neuer Benutzer müssen unterschiedlich sein.'); }
            if (!$targetKeys) { throw new RuntimeException('Keine übertragbaren Zuordnungen gefunden.'); }
            $sourceCheckStmt = $pdo->prepare('SELECT id FROM users WHERE id=:id LIMIT 1');
            $sourceCheckStmt->execute([':id'=>$sourceUserId]);
            if (!$sourceCheckStmt->fetchColumn()) { throw new RuntimeException('Der Quellbenutzer wurde nicht gefunden.'); }
            $targetStmt = $pdo->prepare("SELECT id FROM users WHERE id=:id AND COALESCE(status,'active')='active' LIMIT 1");
            $targetStmt->execute([':id'=>$targetUserId]);
            if (!$targetStmt->fetchColumn()) { throw new RuntimeException('Der Zielbenutzer ist nicht aktiv.'); }
            $pdo->beginTransaction();
            $changed = 0; $changedTargets = [];
            foreach ($targetKeys as $key) {
                if (!isset($targetMap[$key])) { continue; }
                $affected = \App\Services\UserReassignmentService::update($pdo, $targetMap[$key], $sourceUserId, $targetUserId, $onlyTenant);
                if ($affected > 0) {
                    $changed += $affected;
                    $changedTargets[$key] = $affected;
                }
            }
            $remainingTargets = [];
            foreach ($targetKeys as $key) {
                if (!isset($targetMap[$key])) { continue; }
                $remaining = \App\Services\UserReassignmentService::count($pdo, $targetMap[$key], $sourceUserId, $onlyTenant);
                if ($remaining > 0) {
                    $remainingTargets[] = $key.' ('.$remaining.')';
                }
            }
            if ($remainingTargets) {
                throw new RuntimeException('Neuzuordnung unvollständig. Es gibt weiterhin Verweise auf den Quellbenutzer: '.implode(', ', $remainingTargets));
            }
            $pdo->commit();
            Audit::log('user.records_reassigned', $actorId, 'user', (string)$sourceUserId, ['target_user_id'=>$targetUserId, 'changed'=>$changed, 'targets'=>$changedTargets]);
            return ['redirect'=>'/system/users/reassign-records?source_user_id='.$sourceUserId.'&target_user_id='.$targetUserId.'&reassigned='.$changed.$tenantQuery];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error = $e->getMessage();
        }
    }
    $sourceUsers = [];
    $users = [];
    try {
        $sourceUsers = $pdo->query("SELECT id,name,username,email,status FROM users ORDER BY FIELD(COALESCE(status,'active'),'active','invited','locked','disabled','inactive','archived'), name, username, id")->fetchAll() ?: [];
        $users = $pdo->query("SELECT id,name,username,email,status FROM users WHERE COALESCE(status,'active')='active' ORDER BY name, username, id")->fetchAll() ?: [];
    } catch (Throwable) { $users = []; }
    $sourceUser = null;
    if ($sourceUserId > 0) {
        try {
            $sourceStmt = $pdo->prepare('SELECT id,name,username,email,status FROM users WHERE id=:id LIMIT 1');
            $sourceStmt->execute([':id'=>$sourceUserId]);
            $sourceUser = $sourceStmt->fetch() ?: null;
        } catch (Throwable) { $sourceUser = null; }
    }
    $counts = [];
    if ($sourceUserId > 0) {
        foreach ($targets as $target) {
            $counts[\App\Services\UserReassignmentService::key($target)] = \App\Services\UserReassignmentService::count($pdo, $target, $sourceUserId, $onlyTenant);
        }
    }
    $groups = [];
    foreach ($targets as $target) { $groups[(string)($target['group'] ?? 'Weitere')][] = $target; }
    $totalFound = 0;
    foreach ($targetKeys as $key) { $totalFound += (int)($counts[$key] ?? 0); }

    return ['data'=>get_defined_vars()];
    }
}
