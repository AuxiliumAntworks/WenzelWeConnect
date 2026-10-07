<?php
// Full user-save path against the same guarded, disposable MariaDB fixture.
$pdo->exec('ALTER TABLE users MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT, ADD email VARCHAR(190), ADD first_name VARCHAR(120), ADD last_name VARCHAR(120), ADD password_hash VARCHAR(255), ADD signature_text TEXT, ADD device_pairing_required TINYINT DEFAULT 1, ADD two_factor_enabled TINYINT DEFAULT 0');
$pdo->exec('CREATE TABLE user_webauthn_credentials(id INT UNSIGNED PRIMARY KEY,user_id INT UNSIGNED,revoked_at DATETIME,created_at DATETIME)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$editor=App\Services\UserAccountEditorService::class;
$state=[];
$input=['id'=>0,'username'=>'tenant-editor-test','email'=>'tenant-editor@example.test','first_name'=>'Synthetisch','last_name'=>'Test','status'=>'active','roles'=>[],
    'allowed_tenants'=>['1','2'],'primary_tenant_id'=>'2','tenant_assignment_expected'=>$service::version($service->snapshot(0))];
$saved=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(isset($saved['redirect']),'Full editor failed to create: '.json_encode($saved['data']['formErrors']??$saved));
$id=(int)$pdo->query("SELECT id FROM users WHERE username='tenant-editor-test'")->fetchColumn();
repairAssert($id>0 && $service->page(1,$id)['allowed']===[1,2] && $service->page(1,$id)['primary']===2,'User create lost assignments');
$input['id']=$id;
$input['tenant_assignment_expected']=$service::version($service->snapshot($id));
$input['primary_tenant_id']='1';
$input['last_name']='Gespeichert';
$saved=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(isset($saved['redirect']) && $service->page(1,$id)['primary']===1,'Full editor failed to edit primary');
$loaded=$editor::process($pdo,['id'=>$id],[],['REQUEST_METHOD'=>'GET'],$state,1,false,false);
repairAssert($loaded['data']['u']['last_name']==='Gespeichert','User edit did not survive reload');
// Old open user forms omit new fields and must preserve the assignments.
$old=$input;unset($old['tenant_assignment_expected'],$old['allowed_tenants'],$old['primary_tenant_id']);
$before=$service->snapshot($id);
$saved=$editor::process($pdo,[],$old,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(isset($saved['redirect']) && $service->snapshot($id)===$before,'Old form changed tenant assignments');
// Stale new form rolls back ordinary user fields and role edits with the assignment.
$input['last_name']='Muss zurückrollen';
$rejected=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(!empty($rejected['data']['formErrors']) && str_contains(implode(' ',$rejected['data']['formErrors']),'inzwischen'),'Stale editor save not rejected');
repairAssert($pdo->query('SELECT last_name FROM users WHERE id='.$id)->fetchColumn()==='Gespeichert','Stale tenant save leaked user changes');
repairAssert($rejected['data']['input']['last_name']==='Muss zurückrollen','Failed save lost submitted inputs');
$input['tenant_assignment_expected']=$service::version($service->snapshot($id));
$input['allowed_tenants']=['1'];$input['primary_tenant_id']='2';
$rejected=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(!empty($rejected['data']['formErrors']) && $service->snapshot($id)===$before,'Invalid primary saved through full editor');
// Verify the actual user editor: Graph catalog -> atomic account/calendar save -> reload.
$pdo->prepare("INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,connection_status,granted_scopes,access_token_cipher,token_expires_at) VALUES(20,?,'provider-ui','ui-account','ui@example.test','UI account','connected','Calendars.ReadWrite','synthetic-ui-token',UNIX_TIMESTAMP()+3600)")->execute([$id]);
$input['allowed_tenants']=['1','2'];$input['primary_tenant_id']='2';$input['last_name']='Microsoft gespeichert';
$input['tenant_assignment_expected']=$service::version($service->snapshot($id));
$input['microsoft_assignment_expected']=$service::version($bindings->snapshot($id));
$input['microsoft_assignment']=[2=>['connection_id'=>'20','appointments'=>'ui-appointments','leads'=>'ui-leads','mailbox'=>'']];
$transport->responses=[['value'=>[['id'=>'ui-appointments','name'=>'Global WeConnect','canEdit'=>true],['id'=>'ui-leads','name'=>'Gobal WeLead','canEdit'=>true]]]];
$saved=App\Services\GraphClient::usingTransport($transport,fn()=>$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false));
repairAssert(isset($saved['redirect']),'Full Microsoft editor save failed: '.json_encode($saved['data']['formErrors']??$saved));
$loaded=$editor::process($pdo,['id'=>$id],[],['REQUEST_METHOD'=>'GET'],$state,1,false,false);
$loaded['data']=(new App\Services\UserEditPageService())->data($pdo,$loaded['data'],['id'=>$id],$state,false,1);
repairAssert($loaded['data']['microsoftAssignmentData']['selection'][2]['appointments']==='ui-appointments','Saved Microsoft calendar not restored');
$oldMicrosoft=$bindings->snapshot($id);$before=$service->snapshot($id);
$input['tenant_assignment_expected']=$service::version($before);
$input['last_name']='Darf nicht gespeichert werden';
$rejected=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,false,false);
repairAssert(!empty($rejected['data']['formErrors']) && $bindings->snapshot($id)===$oldMicrosoft,'Stale Microsoft form overwrote mapping');
repairAssert($pdo->query('SELECT last_name FROM users WHERE id='.$id)->fetchColumn()==='Microsoft gespeichert','Stale Microsoft version leaked user change');
$pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
$input['primary_tenant_id']='1';
$rejected=$editor::process($pdo,[],$input,['REQUEST_METHOD'=>'POST'],$state,1,true,true);
repairAssert(!empty($rejected['data']['formErrors']) && $service->snapshot($id)===$before,'Revoked actor passed stale administrator flags');
echo "Full user editor: create, edit, reload, old forms, stale inputs and denied writes passed.\n";
