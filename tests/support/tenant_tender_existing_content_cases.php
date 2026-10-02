<?php
// Existing collisions are inserted only in the guarded, disposable MariaDB fixture.
$collisionTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$collisionVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$collisionTender));
$collisionOriginal=$docs->store(1,$w,$collisionTender,$collisionVersion,bin2hex(random_bytes(16)),'customer.txt','original','Identical historic contents');
$collisionResult=$docs->store(1,$w,$collisionTender,$collisionVersion,bin2hex(random_bytes(16)),'renamed.txt','working','Identical historic contents');
$pdo->exec("UPDATE tender_documents SET document_group='final' WHERE id=$collisionResult");
$collisionState=$docs->contentCheck(1,$w,$collisionTender);
repairAssert(count($collisionState['duplicates'])===1&&$collisionState['duplicates'][0]['original_id']===$collisionOriginal&&$collisionState['duplicates'][0]['result_id']===$collisionResult&&$collisionState['blockers'],'Existing renamed collision missed');
$workflowCollision=(new App\Tenancy\TenantTenderWorkflow($pdo,$root))->summary(1,$w,$collisionTender);
repairAssert($workflowCollision['document_content']===$collisionState,'Workflow does not expose actual content state');
$assertCollision=static function(callable $operation):void{try{$operation();}catch(DomainException $error){repairAssert(str_contains($error->getMessage(),'denselben Dateiinhalt'),'Unexpected blocker: '.$error->getMessage());return;}throw new RuntimeException('Duplicate content crossed approval gate');};
$beforeCollision=$service->find(1,$w,$collisionTender);$beforeCollisionAudit=(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_write_audit')->fetchColumn();
$assertCollision(fn()=>$approval->request(1,$w,$collisionTender,$approval->version(1,$w,$collisionTender),bin2hex(random_bytes(16)),'any',[1]));
$assertCollision(fn()=>$approval->confirmNoApproval(1,$w,$collisionTender,$approval->version(1,$w,$collisionTender),bin2hex(random_bytes(16))));
repairAssert($service->find(1,$w,$collisionTender)===$beforeCollision&&$approval->current(1,$w,$collisionTender)===null&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_write_audit')->fetchColumn()===$beforeCollisionAudit,'Blocked approval changed state/audit');
$blocked(fn()=>$docs->contentCheck(1,$g,$collisionTender),'Content inspection crossed tenant');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");
$blocked(fn()=>$docs->contentCheck(1,$w,$collisionTender),'Content inspection bypassed document permission');
$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.documents'");
// Fix through the newly requested result version action; predecessor remains downloadable.
$collisionContext=$docs->versionContext(1,$w,$collisionTender,$collisionResult);
$corrected=$docs->store(1,$w,$collisionTender,$collisionVersion,bin2hex(random_bytes(16)),'renamed.txt','final','Actually edited result',$collisionResult,$collisionContext['expected']);
repairAssert($docs->contentCheck(1,$w,$collisionTender)['blockers']===[],'Superseded result still blocks approval');
repairAssert($docs->download(1,$w,$collisionTender,$collisionResult)['bytes']==='Identical historic contents','Old result destroyed');
$confirmedCollision=$approval->confirmNoApproval(1,$w,$collisionTender,$approval->version(1,$w,$collisionTender),bin2hex(random_bytes(16)));
$collisionManifest=json_decode($pdo->query('SELECT document_manifest FROM tenant_tender_approvals WHERE id='.$confirmedCollision)->fetchColumn(),true);
repairAssert(array_column($collisionManifest,'document_id')===[$corrected],'Approval includes obsolete result');
$collisionZip=$root.'/collision-package.zip';file_put_contents($collisionZip,$approval->packageDownload(1,$w,$collisionTender,$confirmedCollision)['bytes']);$z=new ZipArchive();$z->open($collisionZip);
repairAssert($z->numFiles===1&&$z->getFromIndex(0)==='Actually edited result','Approval package includes obsolete result');$z->close();
// Even in an editable state a documented result remains protected from both actions.
$pdo->exec("UPDATE tenders SET status_code='draft' WHERE id=$collisionTender");
$blocked(fn()=>$docs->versionContext(1,$w,$collisionTender,$corrected),'Used final version editable');
$blocked(fn()=>$docs->removalVersion(1,$w,$collisionTender,$corrected),'Used final removable');
// Unused results can be removed without deleting bytes; removal clears the collision.
$removalTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$removalTenderVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$removalTender));
$docs->store(1,$w,$removalTender,$removalTenderVersion,bin2hex(random_bytes(16)),'original.txt','original','Removal collision');
$removalFinal=$docs->store(1,$w,$removalTender,$removalTenderVersion,bin2hex(random_bytes(16)),'result.txt','working','Removal collision');$pdo->exec("UPDATE tender_documents SET document_group='final' WHERE id=$removalFinal");
$docs->remove(1,$w,$removalTender,$removalFinal,$docs->removalVersion(1,$w,$removalTender,$removalFinal),bin2hex(random_bytes(16)));
repairAssert($docs->contentCheck(1,$w,$removalTender)['blockers']===[]&&count($docs->listing(1,$w,$removalTender))===1,'Removed result remains active');
// A pending historical round with a collision cannot be approved, but can still be rejected.
$pendingTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);$pendingVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$pendingTender));
$pendingFinal=$docs->store(1,$w,$pendingTender,$pendingVersion,bin2hex(random_bytes(16)),'pending.txt','final','Pending result');
$pendingRound=$approval->request(1,$w,$pendingTender,$approval->version(1,$w,$pendingTender),bin2hex(random_bytes(16)),'any',[1]);
$pdo->exec("INSERT INTO tender_documents(tender_id,document_group,original_name,storage_path,mime_type,size_bytes,version_no,uploaded_by,created_at) SELECT tender_id,'original','old-original.txt',storage_path,mime_type,size_bytes,1,uploaded_by,created_at FROM tender_documents WHERE id=$pendingFinal");
$assertCollision(fn()=>$approval->decide(1,$w,$pendingTender,$pendingRound,$approval->version(1,$w,$pendingTender),bin2hex(random_bytes(16)),'approved',''));
repairAssert($approval->current(1,$w,$pendingTender)['status']==='pending','Blocked decision changed round');
repairAssert($approval->decide(1,$w,$pendingTender,$pendingRound,$approval->version(1,$w,$pendingTender),bin2hex(random_bytes(16)),'rejected','Identical documents')==='rejected','Corrective rejection blocked');
echo "Existing content: live workflow warning, approval/confirmation/decision denial, unchanged evidence, current result versions/package, protected used results, removal and corrective rejection passed.\n";
