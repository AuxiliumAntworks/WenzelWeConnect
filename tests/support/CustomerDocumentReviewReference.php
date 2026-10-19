<?php
declare(strict_types=1);
use App\Services\CustomerDocumentService;
function customerDocumentReviewReference(PDO $pdo,int $id,int $uid,array $input):void
{
    $old=$_POST;$_POST=$input;
    try {
                CustomerDocumentService::requireApprovalWorkflowReady($pdo);
                $approvers = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['approver_user_ids'] ?? [])))));
                if (!$approvers) { throw new RuntimeException('Mindestens ein interner Prüfer ist erforderlich.'); }
                $approvalMode = trim((string)($_POST['approval_mode'] ?? 'all'));
                if (!in_array($approvalMode, ['all', 'any'], true)) { throw new RuntimeException('Die gewählte Freigaberegel ist ungültig.'); }
                $userPlaceholders = implode(',', array_fill(0, count($approvers), '?'));
                $activeUsers = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id IN ('.$userPlaceholders.') AND status="active"');
                $activeUsers->execute($approvers);
                if ((int)$activeUsers->fetchColumn() !== count($approvers)) {
                    throw new RuntimeException('Mindestens ein ausgewählter Prüfer ist nicht mehr aktiv.');
                }
                $pdo->beginTransaction();
                $lockedDocument = $pdo->prepare('SELECT status FROM customer_documents WHERE id=:id FOR UPDATE');
                $lockedDocument->execute([':id'=>$id]);
                $lockedStatus = (string)$lockedDocument->fetchColumn();
                if (!in_array($lockedStatus, ['draft', 'rejected'], true)) {
                    throw new RuntimeException('Die interne Freigabe kann in diesem Dokumentstatus nicht gestartet werden.');
                }
                $pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=:id')->execute([':id'=>$id]);
                $insert = $pdo->prepare('INSERT INTO customer_document_approvals (document_id,approver_user_id,status,created_at,updated_at) VALUES (:document_id,:user_id,"pending",NOW(),NOW())');
                foreach ($approvers as $approverId) { $insert->execute([':document_id'=>$id,':user_id'=>$approverId]); }
                $pdo->prepare('UPDATE customer_documents SET status="internal_review",approval_mode=:approval_mode,public_enabled=0,updated_by=:uid,updated_at=NOW() WHERE id=:id')->execute([':approval_mode'=>$approvalMode,':uid'=>$uid,':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'review_requested', $uid, '', '', ['approver_user_ids'=>$approvers,'approval_mode'=>$approvalMode]);
                $pdo->commit();
    } finally {$_POST=$old;}
}
