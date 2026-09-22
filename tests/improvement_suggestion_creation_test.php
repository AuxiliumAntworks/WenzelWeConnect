<?php
declare(strict_types=1);
require __DIR__.'/support/improvement_creation_bootstrap.php';
use App\Services\ImprovementSuggestionCreateService as Create;
use App\Services\ImprovementSuggestionScreenshotService as Screenshots;
use App\Services\ImprovementSuggestionUrlService as Url;
$pdo=new ImprovementCreationTestPdo();improvementCreationSchema($pdo);
$root=sys_get_temp_dir().'/weconnect-improvement-'.bin2hex(random_bytes(6));mkdir($root,0700,true);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
$source=$root.'/input.png';file_put_contents($source,$png);
$files=new Screenshots($root,static fn(string $path):bool=>is_file($path),static fn(string $from,string $to):bool=>copy($from,$to));
$input=['subject'=>"Überblick\r\nÄnderung",'suggestion_description'=>'Grüße <Test>','description_payload'=>'fallback','description'=>'legacy','page_url'=>'https://example.test/system/offers?id=4','page_path'=>'/system/offers','referrer_url'=>'https://external.test/previous','client_metadata'=>json_encode(['title'=>'Übersicht','viewport_width'=>1400,'password'=>'not retained','platform'=>['bad']])];
$user=['id'=>7,'name'=>'Jörg Müller','email'=>'joerg@example.test'];$context=['host'=>'EXAMPLE.TEST:443','actor_id'=>7,'client_ip'=>'127.0.0.1'];
$events=[];
$notify=static function(string $kind,PDO $db,array $suggestion) use (&$events):array {
    improvementAssert(!$db->inTransaction(),'Notifications after commit');
    improvementAssert((int)$db->query('SELECT COUNT(*) FROM improvement_suggestions WHERE id='.(int)$suggestion['id'])->fetchColumn()===1,'Notification ID belongs to saved suggestion');
    $events[]=$kind;return ['sent'=>true];
};
$service=new Create($files,$notify,static function(int $id,?int $actor) use($pdo):void {$pdo->exec('CREATE TABLE IF NOT EXISTS audit_test(id INTEGER PRIMARY KEY)');$pdo->exec('INSERT INTO audit_test VALUES(999)');improvementAssert($actor===7,'Explicit actor');});
try {
    $result=$service->create($pdo,$input,['error'=>0,'tmp_name'=>$source,'size'=>1,'type'=>'text/plain'],$user,$context,new DateTimeImmutable('2026-09-15'));
    improvementAssert($result['id']===1 && $result['flags']===['improvement_saved'=>1] && $pdo->auditBypasses===1,'Creation ID isolated from audit insert');
    improvementAssert($events===['sysadmins','submitter'],'Independent notification sequence');
    $row=$pdo->query('SELECT * FROM improvement_suggestions')->fetch();
    improvementAssert($row['description']==='Grüße <Test>' && $row['subject']==='Überblick Änderung','Unicode, field priority and newline normalization');
    $meta=json_decode($row['client_metadata_json'],true);improvementAssert(!isset($meta['password'],$meta['platform']) && $meta['title']==='Übersicht','Metadata allowlist');
    $image=$files->find($pdo,1);improvementAssert(file_get_contents($image['path'])===$png && $row['screenshot_sha256']===hash('sha256',$png) && $row['screenshot_size']===strlen($png),'Exact upload bytes, actual size, detected MIME and hash');
    improvementAssert($image['mime']==='image/png' && str_contains($row['screenshot_path'],'/2026/09/'),'Storage contract preserved');
    $badInput=$input;$badInput['suggestion_description']='';
    improvementAssert(Create::prepare($badInput,$user,$context)['description']==='fallback','Mirror description');
    $badInput['description_payload']='';improvementAssert(Create::prepare($badInput,$user,$context)['description']==='legacy','Legacy description');
    foreach ([['page_url'=>'https://foreign.test/system'],['subject'=>'a'],['suggestion_description'=>[]],['subject'=>'']] as $bad) {
        try {$service->create($pdo,array_replace($input,$bad),[],$user,$context);throw new RuntimeException('Invalid input accepted');}catch(InvalidArgumentException){}
    }
    $failure=new Create($files,static function(string $kind) use(&$events):array {$events[]=$kind;throw new RuntimeException('mail unavailable');},static fn()=>throw new RuntimeException('audit unavailable'));
    $r=$failure->create($pdo,$input,['error'=>UPLOAD_ERR_INI_SIZE],$user,$context);
    improvementAssert($r['flags']===['improvement_saved'=>1,'improvement_mail_failed'=>1,'improvement_confirmation_failed'=>1,'improvement_screenshot_failed'=>1],'Committed record remains successful after optional failures');
    improvementAssert((int)$pdo->query('SELECT COUNT(*) FROM improvement_suggestions')->fetchColumn()===2,'Post-save failure never rolls back or inserts twice');
    $before=glob($root.'/storage/improvement_suggestions/*/*/*');
    $pdo->exec("CREATE TRIGGER fail_create BEFORE INSERT ON improvement_suggestions BEGIN SELECT RAISE(ABORT,'insert failed'); END");
    try {$service->create($pdo,$input,['error'=>0,'tmp_name'=>$source],$user,$context);throw new RuntimeException('Insert unexpectedly succeeded');}catch(PDOException){}
    improvementAssert(!$pdo->inTransaction() && glob($root.'/storage/improvement_suggestions/*/*/*')===$before,'Rollback removes only new screenshot');
    $pdo->exec('DROP TRIGGER fail_create');
    $pdo->exec('CREATE TRIGGER lose_create AFTER INSERT ON improvement_suggestions BEGIN DELETE FROM improvement_suggestions WHERE id=NEW.id; END');
    try {$service->create($pdo,$input,['error'=>0,'tmp_name'=>$source],$user,$context);throw new RuntimeException('Missing inserted record accepted');}
    catch(RuntimeException $e){improvementAssert(str_contains($e->getMessage(),'bestätigt'),'Verify insert failure');}
    improvementAssert(!$pdo->inTransaction() && glob($root.'/storage/improvement_suggestions/*/*/*')===$before,'Verification failure rolls back and removes new file');
    $pdo->exec('DROP TRIGGER lose_create');
    $large=$root.'/large.png';$handle=fopen($large,'wb');ftruncate($handle,10*1024*1024+1);fclose($handle);
    try {$files->store(['error'=>0,'tmp_name'=>$large,'size'=>1],new DateTimeImmutable());throw new RuntimeException('Oversized upload accepted');}
    catch(RuntimeException $e){improvementAssert(str_contains($e->getMessage(),'10 MB'),'Actual upload size limit');}
    try {(new Create($files,$notify))->create(new ImprovementCreationTestPdo(),$input,[],$user,$context);throw new RuntimeException('Missing schema accepted');}
    catch(RuntimeException $e){improvementAssert(str_contains($e->getMessage(),'Migration 215'),'Missing schema guidance');}
    $legacy=new ImprovementCreationTestPdo();improvementCreationSchema($legacy,false);
    (new Create($files,$notify,static fn()=>null))->create($legacy,$input,[],$user,$context);
    improvementAssert((int)$legacy->query('SELECT COUNT(*) FROM improvement_suggestions')->fetchColumn()===1,'Schema without referrer columns');
    foreach (['storage/improvement_suggestions/../../input.png','/etc/passwd','storage/improvement_suggestions/missing.png'] as $path) {
        $st=$pdo->prepare('UPDATE improvement_suggestions SET screenshot_path=? WHERE id=1');$st->execute([$path]);
        try {$files->find($pdo,1);throw new RuntimeException('Unsafe screenshot accepted');}catch(DomainException){}
    }
    symlink($source,$root.'/storage/improvement_suggestions/escape.png');
    $pdo->exec("UPDATE improvement_suggestions SET screenshot_path='storage/improvement_suggestions/escape.png' WHERE id=1");
    try {$files->find($pdo,1);throw new RuntimeException('Symlink escape accepted');}catch(DomainException){}
    improvementAssert(Url::returnUrl('/system/offers?scope=all#details',['improvement_saved'=>1])==='/system/offers?scope=all&improvement_saved=1#details','Query and fragment preserved');
    foreach (['//evil.test','https://evil.test','/administrator',"/system\r\nLocation: evil",'/system\\evil'] as $bad) { improvementAssert(Url::returnUrl($bad)==='/system','Unsafe return URL'); }
    improvementAssert(Url::page('https://example.test.evil/system','example.test')==='' && Url::referrer('javascript:alert(1)')==='','URL boundaries');
    foreach (['ImprovementSuggestionCreateService','ImprovementSuggestionRepository','ImprovementSuggestionScreenshotService','ImprovementSuggestionUrlService','ImprovementSuggestionNotificationService'] as $class) {
        $sourceCode=file_get_contents(__DIR__.'/../app/Services/'.$class.'.php');
        improvementAssert(!preg_match('/\$_(?:POST|GET|FILES|SERVER|SESSION)|\bexit\b/',$sourceCode),'Services have explicit request context: '.$class);
    }
    $controller=file_get_contents(__DIR__.'/../app/Http/Controller/ImprovementSuggestionController.php');
    improvementAssert(!str_contains($controller,'RouteHandlerService') && !str_contains($controller,'SELECT '),'Controller coordinates without legacy dispatch or SQL');
    echo "improvement suggestion creation tests passed\n";
} finally {
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file){$file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($root);
}
