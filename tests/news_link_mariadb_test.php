<?php
declare(strict_types=1);
require __DIR__.'/support/news_fixture.php';
use App\Services\NewsService;
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function refused(callable $f):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Expected refusal');}
$p=newsTestDb();$db='news_test_'.bin2hex(random_bytes(6));$p->exec('CREATE DATABASE '.$db);$p->exec('USE '.$db);App\Core\Database::$db=$p;
try{
 newsTestSchema($p);$s=new NewsService($p);
 $id=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData());
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/414_system_news_link.sql');
 $started=microtime(true);$p->exec($migration);check(microtime(true)-$started<5,'Instant schema addition');
 check($s->find(1,0,$id)['link_url']===null,'Historical news unchanged');
 $url='https://example.test/news?a=1&b=2#details';$data=newsTestData(['link_url'=>$url]);$key=bin2hex(random_bytes(16));
 $s->save(1,$id,1,$key,$data);check($s->find(2,1,$id)['link_url']===$url,'Save/read link');
 check($s->save(1,$id,1,$key,$data)===$id,'Replay');refused(fn()=>$s->save(1,$id,1,$key,newsTestData(['link_url'=>'https://example.test/other'])));
 // Omitted field (an old open form) must not clear links, even with idempotent replay.
 $oldKey=bin2hex(random_bytes(16));$s->save(1,$id,2,$oldKey,newsTestData());check($s->save(1,$id,2,$oldKey,newsTestData())===$id,'Old replay');check($s->find(1,0,$id)['link_url']===$url,'Old form preserves link');
 $p->exec($migration);check($s->find(1,0,$id)['link_url']===$url,'Repeat migration retains link');
 foreach([2,3,4,5] as $actor)refused(fn()=>$s->save($actor,$id,3,bin2hex(random_bytes(16)),$data));
 $p->exec('DELETE FROM user_roles WHERE user_id=1');refused(fn()=>$s->save(1,$id,3,bin2hex(random_bytes(16)),$data));$p->exec('INSERT INTO user_roles VALUES(1,1)');
 refused(fn()=>$s->save(1,$id,2,bin2hex(random_bytes(16)),$data));
 refused(fn()=>$s->save(1,$id,3,bin2hex(random_bytes(16)),newsTestData(['link_url'=>'javascript:alert(1)'])));
 $p->exec("CREATE TRIGGER news_audit_failure BEFORE INSERT ON system_news_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 try{$s->save(1,$id,3,bin2hex(random_bytes(16)),newsTestData(['link_url'=>'https://example.test/changed']));throw new RuntimeException('Expected audit rollback');}catch(PDOException){}
 check($s->find(1,0,$id)['link_url']===$url,'Link rolled back with failed audit');$p->exec('DROP TRIGGER news_audit_failure');
 $s->save(1,$id,3,bin2hex(random_bytes(16)),newsTestData(['link_url'=>'']));check($s->find(1,0,$id)['link_url']===null,'Clear link');
 $tenant=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['link_url'=>$url,'tenant_id'=>'2']));refused(fn()=>$s->find(2,1,$tenant));check($s->find(5,2,$tenant)['link_url']===$url,'Tenant link access');
 echo "PASS: link storage/reload/clear, old forms, repeatable instant migration, replay, revocation, tenant boundaries and audit rollback\n";
}finally{$p->exec('DROP DATABASE '.$db);}
