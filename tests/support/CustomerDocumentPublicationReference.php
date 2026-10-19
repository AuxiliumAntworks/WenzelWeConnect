<?php
// Exact release/revoke branch bodies read from the deployed controller on 2026-10-16.
use App\Services\CustomerDocumentService;
function customerDocumentPublicationReference(PDO $pdo,array $document,int $uid,string $action): void
{
$id=(int)$document['id'];
if ($action==='release') {
                if ((string)$document['status'] !== 'approved') { throw new RuntimeException('Das Dokument muss zuvor intern freigegeben werden.'); }
                $token = trim((string)$document['public_token']) ?: bin2hex(random_bytes(32));
                $pdo->prepare('UPDATE customer_documents SET status="released",public_token=:token,public_enabled=1,released_at=NOW(),released_by=:uid,updated_at=NOW() WHERE id=:id')->execute([':token'=>$token,':uid'=>$uid,':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'released', $uid);
            } else {
                $pdo->prepare('UPDATE customer_documents SET status="revoked",public_enabled=0,updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
                CustomerDocumentService::event($pdo, $id, 'revoked', $uid);
            }
}

// Exact deployed decision body; caller owns the comparison transaction.
function customerDocumentDecisionReference(PDO $pdo,int $id,int $uid,string $action,array $input): void
{
$oldPost=$_POST;$_POST=$input;try {

                $comment = trim((string)($_POST['comment'] ?? ''));
                $decisionStatus = $action === 'approve' ? 'approved' : 'rejected';
                $lockedDocument = $pdo->prepare('SELECT status,approval_mode FROM customer_documents WHERE id=:id FOR UPDATE');
                $lockedDocument->execute([':id'=>$id]);
                $lockedDocumentRow = $lockedDocument->fetch();
                if (!$lockedDocumentRow || (string)$lockedDocumentRow['status'] !== 'internal_review') {
                    throw new RuntimeException('Dieser Freigabevorgang ist bereits abgeschlossen oder nicht mehr aktiv.');
                }
                $approvalMode = (string)$lockedDocumentRow['approval_mode'] === 'any' ? 'any' : 'all';
                $stmt = $pdo->prepare('UPDATE customer_document_approvals SET status=:status,comment=:comment,decided_at=NOW(),updated_at=NOW() WHERE document_id=:document_id AND approver_user_id=:user_id AND status="pending"');
                $stmt->execute([':status'=>$decisionStatus,':comment'=>$comment ?: null,':document_id'=>$id,':user_id'=>$uid]);
                if ($stmt->rowCount() < 1) { throw new RuntimeException('Sie sind nicht als offener Prüfer für dieses Dokument eingetragen.'); }

                $finalStatus = 'internal_review';
                if (($action === 'approve' && $approvalMode === 'any') || ($action === 'reject' && $approvalMode === 'all')) {
                    $finalStatus = $action === 'approve' ? 'approved' : 'rejected';
                } elseif ($action === 'approve') {
                    $pending = $pdo->prepare('SELECT COUNT(*) FROM customer_document_approvals WHERE document_id=:id AND status="pending"');
                    $pending->execute([':id'=>$id]);
                    if ((int)$pending->fetchColumn() === 0) { $finalStatus = 'approved'; }
                } else {
                    $pending = $pdo->prepare('SELECT COUNT(*) FROM customer_document_approvals WHERE document_id=:id AND status="pending"');
                    $pending->execute([':id'=>$id]);
                    if ((int)$pending->fetchColumn() === 0) { $finalStatus = 'rejected'; }
                }

                if ($finalStatus !== 'internal_review') {
                    $pdo->prepare('UPDATE customer_documents SET status=:status,public_enabled=0,updated_by=:uid,updated_at=NOW() WHERE id=:id')
                        ->execute([':status'=>$finalStatus,':uid'=>$uid,':id'=>$id]);
                    $pdo->prepare('UPDATE customer_document_approvals SET status="not_required",decided_at=NOW(),updated_at=NOW() WHERE document_id=:id AND status="pending"')
                        ->execute([':id'=>$id]);
                }
                CustomerDocumentService::event($pdo, $id, $action === 'approve' ? 'approved' : 'rejected', $uid, $comment, '', ['approval_mode'=>$approvalMode,'final_status'=>$finalStatus]);
            
} finally {$_POST=$oldPost;}
}
