<?php
declare(strict_types=1);
// The installer verifies ownership, markers, socket-only MariaDB and synthetic admin.
ob_start();require dirname(__DIR__,2).'/tools/local-test/prepare-tenant-foundation.php';ob_end_clean();
$action=$argv[1]??'';$key=$argv[2]??'';
if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new RuntimeException('Synthetic test key required');
$marker='/private/tmp/weconnect-web-'.posix_geteuid().'/tender-write-fixture-'.$key;
if($action==='setup') {
    $pdo->beginTransaction();
    $scope=$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='tenders'")->fetchColumn();
    $override=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders'")->fetchColumn();
    if(($scope!==false&&(int)$scope!==1)||($override!==false&&(int)$override!==3))throw new RuntimeException('Refusing to replace explicit scope/override restriction');
    if($scope===false)$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'tenders',1)");
    if($override===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders',3)");
    $docScope=$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='tenders.documents'")->fetchColumn();
    $docOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.documents'")->fetchColumn();
    if(($docScope!==false&&(int)$docScope!==1)||($docOverride!==false&&(int)$docOverride!==3))throw new RuntimeException('Explicit document restriction');
    if($docScope===false)$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'tenders.documents',1)");
    if($docOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.documents',3)");
    $approvalOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.approval'")->fetchColumn();
    if($approvalOverride!==false&&(int)$approvalOverride!==3)throw new RuntimeException('Explicit approval restriction');
    if($approvalOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.approval',3)");
    $submissionOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.submission'")->fetchColumn();
    if($submissionOverride!==false&&(int)$submissionOverride!==3)throw new RuntimeException('Explicit submission restriction');
    if($submissionOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.submission',3)");
    $resultOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.result'")->fetchColumn();
    if($resultOverride!==false&&(int)$resultOverride!==3)throw new RuntimeException('Explicit result restriction');
    if($resultOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.result',3)");
    $resultCorrectionOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.result.correction'")->fetchColumn();
    $submissionCorrectionOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.submission.correction'")->fetchColumn();
    if(($resultCorrectionOverride!==false&&(int)$resultCorrectionOverride!==3)||($submissionCorrectionOverride!==false&&(int)$submissionCorrectionOverride!==3))throw new RuntimeException('Explicit correction restriction');
    if($resultCorrectionOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.result.correction',3)");
    if($submissionCorrectionOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.submission.correction',3)");
    $archiveOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.archive'")->fetchColumn();
    if($archiveOverride!==false&&(int)$archiveOverride!==3)throw new RuntimeException('Explicit archive restriction');
    if($archiveOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.archive',3)");
    $deliveryOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.delivery'")->fetchColumn();
    $deliveryReconcileOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.delivery.reconcile'")->fetchColumn();
    if(($deliveryOverride!==false&&(int)$deliveryOverride!==3)||($deliveryReconcileOverride!==false&&(int)$deliveryReconcileOverride!==3))throw new RuntimeException('Explicit delivery restriction');
    if($deliveryOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.delivery',3)");
    if($deliveryReconcileOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.delivery.reconcile',3)");
    $publicLinkOverride=$pdo->query("SELECT access_level FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.public_link'")->fetchColumn();
    if($publicLinkOverride!==false&&(int)$publicLinkOverride!==3)throw new RuntimeException('Explicit public-link restriction');
    if($publicLinkOverride===false)$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,1,'tenders.public_link',3)");
    $customer=(int)$pdo->query('SELECT id FROM customers ORDER BY name,id LIMIT 1')->fetchColumn();
    $pdo->prepare("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,created_at,updated_at) VALUES(?,'Synthetic','Tender Recipient',?,NOW(),NOW())")->execute([$customer,'tender-recipient-'.$key.'@example.invalid']);$deliveryContact=(int)$pdo->lastInsertId();
    file_put_contents($marker,json_encode(['delivery_contact_id'=>$deliveryContact,'public_link_override_created'=>$publicLinkOverride===false,'delivery_reconcile_override_created'=>$deliveryReconcileOverride===false,'delivery_override_created'=>$deliveryOverride===false,'archive_override_created'=>$archiveOverride===false,'submission_correction_override_created'=>$submissionCorrectionOverride===false,'result_correction_override_created'=>$resultCorrectionOverride===false,'result_override_created'=>$resultOverride===false,'submission_override_created'=>$submissionOverride===false,'approval_override_created'=>$approvalOverride===false,'doc_scope_created'=>$docScope===false,'doc_override_created'=>$docOverride===false,'scope_created'=>$scope===false,'override_created'=>$override===false]));chmod($marker,0600);
    $pdo->commit();
} elseif($action==='cleanup' && is_file($marker)) {
    $pdo->beginTransaction();
    $statement=$pdo->prepare("SELECT id FROM tenders WHERE tenant_id=1 AND title LIKE ?");
    $statement->execute(['LOCAL-TENDER-'.$key.'%']);
    foreach($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $publicPackagePaths=$pdo->prepare('SELECT storage_path FROM tenant_tender_public_links WHERE tenant_id=1 AND tender_id=?');$publicPackagePaths->execute([$id]);
        foreach($publicPackagePaths->fetchAll(PDO::FETCH_COLUMN) as $path){if(preg_match('~^\d{4}/\d{2}/'.$id.'/[a-f0-9]{48}\.zip$~D',$path)){ $file=dirname($marker).'/site/storage/tender_public_packages/'.$path;if(is_file($file))unlink($file); }}
        $pdo->prepare('DELETE a FROM tenant_tender_public_link_accesses a JOIN tenant_tender_public_links l ON l.id=a.link_id WHERE l.tenant_id=1 AND l.tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_public_links WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $archivePaths=$pdo->prepare('SELECT storage_path FROM tenant_tender_archives WHERE tenant_id=1 AND tender_id=?');$archivePaths->execute([$id]);
        foreach($archivePaths->fetchAll(PDO::FETCH_COLUMN) as $path){if(preg_match('~^\d{4}/\d{2}/'.$id.'/[a-f0-9]{48}\.zip$~D',$path)){ $file=dirname($marker).'/site/storage/tender_archives/'.$path;if(is_file($file))unlink($file); }}
        $pdo->prepare('DELETE FROM tenant_tender_archives WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_deliveries WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_result_withdrawals WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_submission_withdrawals WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_results WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_submissions WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE d FROM tenant_tender_approval_decisions d JOIN tenant_tender_approvals a ON a.id=d.approval_id WHERE a.tenant_id=1 AND a.tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_approvals WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_reply_documents WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $requestIds=$pdo->prepare('SELECT id FROM tender_price_requests WHERE tender_id=?');$requestIds->execute([$id]);
        foreach($requestIds->fetchAll(PDO::FETCH_COLUMN) as $requestId){$pdo->prepare('DELETE FROM tender_price_request_messages WHERE request_id=?')->execute([$requestId]);$pdo->prepare('DELETE FROM tender_price_request_documents WHERE request_id=?')->execute([$requestId]);}
        $pdo->prepare('DELETE FROM tenant_tender_request_changes WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_request_writes WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tender_price_requests WHERE tender_id=?')->execute([$id]);
        $paths=$pdo->prepare('SELECT storage_path FROM tender_documents WHERE tender_id=?');$paths->execute([$id]);
        foreach($paths->fetchAll(PDO::FETCH_COLUMN) as $path){if(preg_match('~^'.$id.'/[a-f0-9]{48}\.bin$~D',$path)){ $file=dirname($marker).'/site/storage/tender_documents/'.$path;if(is_file($file))unlink($file); }}
        $pdo->prepare('DELETE FROM tenant_tender_document_versions WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_document_removals WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_document_writes WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tender_documents WHERE tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenant_tender_write_audit WHERE tenant_id=1 AND tender_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM tenders WHERE tenant_id=1 AND id=?')->execute([$id]);
    }
    $restore=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    if(!empty($restore['delivery_contact_id']))$pdo->prepare("DELETE FROM customer_contacts WHERE id=? AND email LIKE 'tender-recipient-%@example.invalid'")->execute([(int)$restore['delivery_contact_id']]);
    if($restore['public_link_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.public_link'");
    if($restore['delivery_reconcile_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.delivery.reconcile'");
    if($restore['delivery_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.delivery'");
    if($restore['archive_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.archive'");
    if($restore['submission_correction_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.submission.correction'");
    if($restore['result_correction_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.result.correction'");
    if($restore['result_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.result'");
    if($restore['submission_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.submission'");
    if($restore['approval_override_created']??false)$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.approval'");
    if($restore['doc_override_created'])$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders.documents'");
    if($restore['doc_scope_created'])$pdo->exec("DELETE FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='tenders.documents'");
    if($restore['override_created'])$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=1 AND scope_code='tenders'");
    if($restore['scope_created'])$pdo->exec("DELETE FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='tenders'");
    $pdo->commit();unlink($marker);
} else {throw new RuntimeException('Unknown action or fixture marker missing');}
