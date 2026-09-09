<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\DevicePairingService as Pairing;
use App\Auth\WebAuthn;
$pdo=mailFixture();
$pdo->createFunction('NOW',static fn()=>date('Y-m-d H:i:s'));
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,username TEXT,email TEXT,name TEXT,device_pairing_required INTEGER)');
$pdo->exec("INSERT INTO users VALUES(7,'fixture','fixture@example.test','Jörg Müller',1)");
$pdo->exec('CREATE TABLE user_webauthn_credentials (id INTEGER PRIMARY KEY,user_id INTEGER,credential_id BLOB UNIQUE,public_key TEXT,sign_count INTEGER,name TEXT,device_type TEXT,aaguid TEXT,authenticator_attachment TEXT,transports TEXT,user_agent TEXT,registered_ip TEXT,created_at TEXT,updated_at TEXT,revoked_at TEXT)');
Pairing::invitation($pdo,'');
$insert=$pdo->prepare('INSERT INTO device_pairing_invites(user_id,token_hash,device_label,expires_at,created_at,updated_at) VALUES(7,:hash,:label,:expires,NOW(),NOW())');
foreach (['valid'=>3600,'expired'=>-3600,'rollback'=>3600] as $token=>$seconds) { $insert->execute([':hash'=>hash('sha256',$token),':label'=>'Bürogerät',':expires'=>date('Y-m-d H:i:s',time()+$seconds)]); }
$state=[];
mailSame(410,Pairing::register($pdo,'expired',[],[],$state)['status'],'Expired invitation rejected');
mailSame(400,Pairing::register($pdo,'valid',[],[],$state)['status'],'Missing challenge rejected');
$data=Pairing::pageData($pdo,'valid',$state);$options=json_decode($data['optionsJson'],true,512,JSON_THROW_ON_ERROR);
mailSame('Jörg Müller',$options['user']['displayName'],'UTF-8 registration name');
mailSame($state['device_pairing_challenge'],$options['challenge'],'Challenge belongs to session');
mailSame(400,Pairing::register($pdo,'rollback',[],[],$state)['status'],'Challenge bound to invitation');
// Real WebAuthn parser and OpenSSL EC key, with a minimal attestation=none CBOR fixture.
$bytes=static fn(string $value):string=>(strlen($value)<24?chr(0x40+strlen($value)):(strlen($value)<256?"\x58".chr(strlen($value)):"\x59".pack('n',strlen($value)))).$value;
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
$ec=openssl_pkey_get_details($key)['ec'];
$cose="\xa5\x01\x02\x03\x26\x20\x01\x21".$bytes($ec['x'])."\x22".$bytes($ec['y']);
$credentialId='fixture-credential';
$authData=hash('sha256',WebAuthn::rpId(),true)."\x45".pack('N',0).str_repeat("\0",16).pack('n',strlen($credentialId)).$credentialId.$cose;
$attestation="\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData".$bytes($authData);
$credentialFor=static fn(string $challenge,string $origin='https://weconnect.wenzel-logistics.com'):array=>[
    'authenticatorAttachment'=>'platform','response'=>[
        'clientDataJSON'=>WebAuthn::base64url(json_encode(['type'=>'webauthn.create','challenge'=>$challenge,'origin'=>$origin])),
        'attestationObject'=>WebAuthn::base64url($attestation),'transports'=>['internal'],
    ],
];
$bad=['credential'=>$credentialFor($state['device_pairing_challenge'],'https://invalid.example.test')];
mailSame(400,Pairing::register($pdo,'valid',$bad,[],$state)['status'],'Origin verification remains enforced');
$body=['credential'=>$credentialFor($state['device_pairing_challenge'])];
$result=Pairing::register($pdo,'valid',$body,['HTTP_USER_AGENT'=>'Macintosh','REMOTE_ADDR'=>'127.0.0.1'],$state);
mailSame(true,$result['ok'],'Real registration verified and stored');mailSame([],$state,'Challenge consumed');
$row=$pdo->query('SELECT * FROM user_webauthn_credentials')->fetch();
mailSame('Bürogerät',$row['name'],'Device name preserved');mailSame('laptop',$row['device_type'],'Device metadata');
mailCheck(str_contains($row['public_key'],'BEGIN PUBLIC KEY'),'Public key stored');
mailSame(410,Pairing::register($pdo,'valid',$body,[],$state)['status'],'Replay rejected');
Pairing::pageData($pdo,'rollback',$state);
$result=Pairing::register($pdo,'rollback',['credential'=>$credentialFor($state['device_pairing_challenge'])],[],$state);
mailSame(false,$result['ok'],'Duplicate credential fails');
$check=$pdo->prepare('SELECT used_at FROM device_pairing_invites WHERE token_hash=:hash');$check->execute([':hash'=>hash('sha256','rollback')]);
mailSame(null,$check->fetchColumn(),'Failed credential storage rolls back invitation claim');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM user_webauthn_credentials')->fetchColumn(),'No duplicate device');
echo "device pairing service tests passed\n";
