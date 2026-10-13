<?php
declare(strict_types=1);
require __DIR__.'/support/news_fixture.php';
use App\Services\{NewsService,NewsImageService,NewsContentService,NewsContextService};
use App\Auth\Auth;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function refused(callable $f,string $message):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Expected refusal: '.$message);}
$p=newsTestDb();$db='news_test_'.bin2hex(random_bytes(6));$p->exec('CREATE DATABASE '.$db);$p->exec('USE '.$db);App\Core\Database::$db=$p;$root=sys_get_temp_dir().'/'.$db.'-images';$s=new NewsService($p);$im=new NewsImageService($p,$root);
try{
 check(!$s->ready(),'Schema absent');newsTestSchema($p);check($s->ready(),'Schema ready');
 foreach([2,3,4,5] as $actor){check(!$s->canManage($actor),'Manage denied');refused(fn()=>$s->save($actor,0,0,bin2hex(random_bytes(16)),newsTestData()),'Write denied');}
 $key=bin2hex(random_bytes(16));$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6FuoAAAAASUVORK5CYII=');
 $image=$im->upload(1,$key,$png);check($im->read(1,0,$image)['bytes']===$png,'Pending image readable by manager');refused(fn()=>$im->read(2,1,$image),'Pending image hidden');
 $data=newsTestData(['body_html'=>'<p>Nachricht {news.title}</p><img src="evil" data-news-image-id="'.$image.'" onerror="alert(1)">']);
 $global=$s->save(1,0,0,$key,$data);check($s->save(1,0,0,$key,$data)===$global,'Idempotent create');refused(fn()=>$s->save(1,0,0,$key,newsTestData()),'Changed replay');
 $a=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['tenant_id'=>'1']));$b=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['tenant_id'=>'2']));$draft=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['status'=>'draft']));$closed=$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['tenant_id'=>'3']));
 check(count($s->feed(2,1)['rows'])===2&&count($s->feed(5,2)['rows'])===2,'Global plus own tenant');check(count($s->feed(2,2)['rows'])===1,'Cannot change tenant by parameter');check($s->feed(3,1)['rows']===[],'Locked read');
 refused(fn()=>$s->find(2,1,$b),'Other tenant');refused(fn()=>$s->find(2,1,$draft),'Draft');check((int)$s->find(1,0,$closed)['id']===$closed,'Sysadmin without grants');refused(fn()=>$s->find(1,0,$closed,false),'View-as no sysadmin bypass');
 $row=$s->find(2,1,$global);check($row['author_name']==='News Sysadmin'&&str_contains($row['rendered_html'],'Nachricht System-Neuigkeiten')&&!str_contains($row['body_html'],'onerror'),'Saved content and author');check($im->read(2,1,$image)['bytes']===$png,'Published image');
 $next=newsTestData(['tenant_id'=>'2','body_html'=>$row['body_html']]);$s->save(1,$global,1,bin2hex(random_bytes(16)),$next);refused(fn()=>$im->read(2,1,$image),'Image follows changed scope');check($im->read(5,2,$image)['bytes']===$png,'New scope image');
 refused(fn()=>$s->save(1,$global,1,bin2hex(random_bytes(16)),$next),'Optimistic lock');
 refused(fn()=>$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['body_html'=>'<img data-news-image-id="'.$image.'">'])),'Foreign image');
 refused(fn()=>$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['news_date'=>'2026-02-30'])),'Invalid date');
 refused(fn()=>$im->upload(1,bin2hex(random_bytes(16)),'<svg onload="alert(1)"></svg>'),'SVG rejected');refused(fn()=>$im->upload(2,$key,$png),'Upload permission');
 $s->save(1,$global,2,bin2hex(random_bytes(16)),newsTestData(['tenant_id'=>'2','status'=>'archived','body_html'=>$row['body_html']]));refused(fn()=>$im->read(5,2,$image),'Archived image');
 $p->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2");check(count($s->feed(2,1)['rows'])===0,'Revoked membership');
 $p->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=2');check(count($s->feed(5,2)['rows'])===0,'Closed workspace');
 $p->exec('DELETE FROM user_roles WHERE user_id=1');refused(fn()=>$s->save(1,$a,1,bin2hex(random_bytes(16)),newsTestData()),'Revoked sysadmin write');refused(fn()=>$im->upload(1,$key,$png),'Revoked sysadmin upload');$p->exec('INSERT INTO user_roles VALUES(1,1)');
 // A failed audit must roll back the article too.
 $before=$p->query('SELECT COUNT(*) FROM system_news')->fetchColumn();$p->exec("CREATE TRIGGER news_audit_failure BEFORE INSERT ON system_news_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 try{$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData());throw new RuntimeException('Audit did not fail');}catch(PDOException){}
 check($p->query('SELECT COUNT(*) FROM system_news')->fetchColumn()===$before,'Atomic audit rollback');$p->exec('DROP TRIGGER news_audit_failure');
 $_SESSION=[];$fields=NewsContextService::fields(1,$a,1);check(NewsContextService::verify(1,$fields)['id']===$a,'Signed form');refused(fn()=>NewsContextService::verify(2,$fields),'Different actor');$bad=$fields;$bad['context'].='x';refused(fn()=>NewsContextService::verify(1,$bad),'Tampered context');
 Auth::$viewAs=true;refused(fn()=>NewsContextService::requireManagementView(),'View-as');Auth::$viewAs=false;Auth::$impersonating=true;refused(fn()=>NewsContextService::requireManagementView(),'Impersonation');Auth::$impersonating=false;
 $p->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/407_system_news.sql'));check($p->query('SELECT COUNT(*) FROM system_news')->fetchColumn()===$before,'Migration repeat preserves data');
 echo "PASS: native MariaDB create/read/update, tenant/image isolation, Sysadmin/revocation, signed forms, replay, conflict, archive, atomic audit, repeatable schema\n";
}finally{$p->exec('DROP DATABASE '.$db);if(is_dir($root)){foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);}}
