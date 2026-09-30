<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{UserInvitationSchemaService,UserInvitationAcceptanceService as Acceptance};
$pdo=mailFixture();$pdo->createFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,username TEXT,email TEXT,name TEXT,status TEXT,password_hash TEXT,force_password_change INTEGER,updated_at TEXT,deleted_at TEXT)');
$pdo->exec("INSERT INTO users VALUES(7,'joerg','user@example.test','Jörg Müller','invited','original',1,NULL,NULL)");
UserInvitationSchemaService::ensure($pdo);
$insert=$pdo->prepare('INSERT INTO user_invitation_tokens(user_id,token_hash,expires_at,created_at,updated_at) VALUES(7,?, ?,NOW(),NOW())');
$insert->execute([hash('sha256','test-token'),date('Y-m-d H:i:s',time()+3600)]);
$input=[];
mailSame(false,Acceptance::process($pdo,'wrong')['data']['validInvite'],'Unknown token');
mailSame('Jörg Müller',Acceptance::process($pdo,'test-token')['data']['user']['name'],'Unicode invitation');
mailSame(null,$pdo->query('SELECT used_at FROM user_invitation_tokens')->fetchColumn(),'GET does not consume invitation');
$pdo->exec("CREATE TRIGGER fail_activation BEFORE UPDATE ON users BEGIN SELECT RAISE(ABORT,'test failure'); END");
$failed=Acceptance::process($pdo,'test-token',$input);mailCheck(isset($failed['data']['error']),'Storage failure reported');
mailSame(null,$pdo->query('SELECT used_at FROM user_invitation_tokens')->fetchColumn(),'Failed activation rolls token consumption back');
$pdo->exec('DROP TRIGGER fail_activation');
$result=Acceptance::process($pdo,'test-token',$input);mailSame('/system/login/microsoft/start',$result['redirect'],'Successful activation');
$hash=$pdo->query('SELECT password_hash FROM users')->fetchColumn();mailSame('original',$hash,'Activation never writes a local password');
mailSame(0,(int)$pdo->query('SELECT force_password_change FROM users')->fetchColumn(),'No password change required');
mailSame('active',$pdo->query('SELECT status FROM users')->fetchColumn(),'Account activated');
$again=Acceptance::process($pdo,'test-token',['password'=>'other-password','password2'=>'other-password']);
mailSame(false,$again['data']['validInvite'],'Consumed token cannot reset password');mailSame($hash,$pdo->query('SELECT password_hash FROM users')->fetchColumn(),'Replay leaves password unchanged');
$insert->execute([hash('sha256','expired'),date('Y-m-d H:i:s',time()-1)]);
mailSame(false,Acceptance::process($pdo,'expired',$input)['data']['validInvite'],'Expired token rejected');
$insert->execute([hash('sha256','blocked'),date('Y-m-d H:i:s',time()+3600)]);
foreach (['locked','disabled','archived','deleted'] as $status) {
    $pdo->prepare('UPDATE users SET status=?')->execute([$status]);
    mailSame(false,Acceptance::process($pdo,'blocked',[])['data']['validInvite'],'Blocked account cannot activate: '.$status);
    mailSame($status,$pdo->query('SELECT status FROM users')->fetchColumn(),'Status preserved');
}
$pdo->exec("UPDATE users SET status='active',deleted_at=NOW()");
mailSame(false,Acceptance::process($pdo,'blocked',[])['data']['validInvite'],'Soft deleted account cannot activate');
$pdo->exec("UPDATE users SET deleted_at=NULL");
mailSame('/system/login/microsoft/start',Acceptance::process($pdo,'blocked',['password'=>'must-be-ignored'])['redirect'],'Active account can accept an invitation');
mailSame('original',$pdo->query('SELECT password_hash FROM users')->fetchColumn(),'Legacy POST password ignored');
echo "user invitation acceptance tests passed\n";
