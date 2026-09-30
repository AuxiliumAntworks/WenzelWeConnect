<?php
// Exercise the real delivery/Graph selection; only HTTP is replaced. No external mail.
use App\Services\{GraphClient,GraphHttpTransport,MailLogService};
use App\Tenancy\{TenantMailOAuthSecret,TenantTenderDelivery,TenantTenderSubmission};

$pdo->exec('ALTER TABLE tenant_mail_settings ADD revision INT UNSIGNED NOT NULL DEFAULT 0');
foreach (['/tools/local-test/tenant-mail-m365-connections.sql','/_database/migrations/365_mail_logs.sql'] as $fixture) {
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).$fixture)) as $sql) $pdo->exec($sql);
}
$graphEnvironment = $_ENV;
$databaseProperty = new ReflectionProperty(App\Core\Database::class,'pdo');
$previousDatabase = $databaseProperty->getValue();
try {
    $databaseProperty->setValue(null,$pdo);
    $_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));
    $_ENV['MAIL_LOG_DIRECTORY']=$root.'/graph-mail-log';
    $graphSettings=$mailSettings;
    $graphSettings['transport']='microsoft_graph_system';
    $graphSettings['m365_tenant_id']='11111111-1111-4111-8111-111111111111';
    $graphSettings['m365_client_id']='22222222-2222-4222-8222-222222222222';
    $graphSettings['archive_bcc']='archive@example.invalid';
    $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($graphSettings,JSON_THROW_ON_ERROR),$w]);
    $pdo->prepare('INSERT INTO tenant_mail_m365_connections(tenant_id,client_secret_encrypted,access_token_encrypted,refresh_token_encrypted,token_expires_at,connected_email,granted_scopes) VALUES(?,?,?,?,?,?,?)')->execute([
        $w,TenantMailOAuthSecret::encrypt($w,'client_secret','synthetic-secret'),TenantMailOAuthSecret::encrypt($w,'access_token','synthetic-access'),TenantMailOAuthSecret::encrypt($w,'refresh_token','synthetic-refresh'),time()+3600,$graphSettings['from_email'],'User.Read Mail.Send',
    ]);
    $http=new class($pdo) implements GraphHttpTransport {
        public array $requests=[];
        public bool $fail=false;
        public function __construct(private PDO $pdo) {}
        public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array {
            repairAssert($method==='POST'&&$url==='https://graph.microsoft.com/v1.0/me/sendMail','Unexpected Graph call');
            repairAssert(!$this->pdo->inTransaction(),'External delivery inside transaction');
            repairAssert((int)$this->pdo->query("SELECT COUNT(*) FROM tenant_tender_deliveries WHERE status='sending'")->fetchColumn()===1,'No durable attempt before Graph call');
            repairAssert(in_array('Authorization: Bearer synthetic-access',$headers,true),'Wrong tenant token');
            $this->requests[]=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            if($this->fail)throw new RuntimeException('Synthetic Graph timeout after request');
            return ['status'=>202,'body'=>'','content_type'=>'application/json'];
        }
        public function multiGet(array $urls,array $headers):array {throw new RuntimeException('Unexpected multiGet');}
    };
    $graphDelivery=new TenantTenderDelivery($pdo,$root);
    [$graphTender,$graphRound]=$createApprovedTender('graph');
    $graphVersion=$approval->version(1,$w,$graphTender);$graphKey=bin2hex(random_bytes(16));
    $_ENV['APP_ENV']='local';
    $blocked(fn()=>$graphDelivery->send(1,$w,$graphTender,$graphRound,$graphVersion,$graphKey,1,'Graph package','Approved ZIP'),'Local send guard bypassed');
    GraphClient::usingTransport($http,function()use($graphDelivery,$graphTender,$graphRound,$graphVersion,$graphKey,$w,$pdo,$http,$approval,$createApprovedTender,$root):void {
        $_ENV['APP_ENV']='production'; // Safe only while all Graph HTTP is replaced.
        repairAssert($graphDelivery->send(1,$w,$graphTender,$graphRound,$graphVersion,$graphKey,1,'Graph package','Approved ZIP')==='sent','Graph tender package failed');
        repairAssert($graphDelivery->send(1,$w,$graphTender,$graphRound,$graphVersion,$graphKey,1,'Graph package','Approved ZIP')==='sent'&&count($http->requests)===1,'Graph replay sent twice');
        $request=$http->requests[0];$message=$request['message'];
        repairAssert($request['saveToSentItems']===true&&$message['toRecipients'][0]['emailAddress']['address']==='person@example.invalid'&&$message['bccRecipients'][0]['emailAddress']['address']==='archive@example.invalid','Graph recipients or sent archive changed');
        $bytes=base64_decode($message['attachments'][0]['contentBytes'],true);
        $submission=(new TenantTenderSubmission($pdo,$root))->current(1,$w,$graphTender);
        $submissionHash=$pdo->query('SELECT package_sha256 FROM tenant_tender_submissions WHERE id='.(int)$submission['id'])->fetchColumn();
        repairAssert(count($message['attachments'])===1&&str_starts_with($bytes,'PK')&&$submissionHash===hash('sha256',$bytes),'Graph ZIP differs from submission proof');
        $log=$pdo->query("SELECT * FROM mail_logs WHERE subject='Graph package'")->fetch();
        $archive=(new MailLogService())->read($log['log_key']);
        repairAssert($log['status']==='accepted'&&(int)$log['tenant_id']===$w&&$archive['message']['from_email']==='tender-tenant@example.invalid'&&base64_decode($archive['message']['attachments'][0]['content_base64'],true)===$bytes,'Graph mail archive lost tenant or package');
        [$id,$round]=$createApprovedTender('graph-timeout');$version=$approval->version(1,$w,$id);$key=bin2hex(random_bytes(16));$http->fail=true;
        repairAssert($graphDelivery->send(1,$w,$id,$round,$version,$key,1,'Graph timeout','Approved ZIP')==='uncertain','Graph timeout not retained');
        repairAssert($graphDelivery->send(1,$w,$id,$round,$version,$key,1,'Graph timeout','Approved ZIP')==='uncertain'&&count($http->requests)===2,'Graph timeout replay sent twice');
        repairAssert((new TenantTenderSubmission($pdo,$root))->current(1,$w,$id)===null,'Graph timeout created submission proof');
        repairAssert($pdo->query("SELECT status FROM mail_logs WHERE subject='Graph timeout'")->fetchColumn()==='uncertain','Graph timeout archive missing');
    });
} finally {
    $_ENV=$graphEnvironment;
    $databaseProperty->setValue(null,$previousDatabase);
    $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($mailSettings,JSON_THROW_ON_ERROR),$w]);
}
echo "Tender Graph delivery: real transport selection, approved ZIP, durable attempt, tenant archive, submission hash, local block and timeout/replay passed.\n";
