<?php
declare(strict_types=1);
use App\Services\CustomerDocumentActionText as Text;
$checks=[];$check=static function(bool $ok,string $label)use(&$checks){repairAssert($ok,$label);$checks[]=$label;};
$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(80),entity_id VARCHAR(100),ip_address VARCHAR(64),user_agent VARCHAR(1000),message TEXT,new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("UPDATE users SET email='synthetic@example.invalid' WHERE id=1;INSERT INTO offer_settings VALUES('app_url','https://documents.example.invalid',1,'text','URL','',NOW(),NOW())");
$invoke=static function(array $input)use($database):array{
 $proc=proc_open([PHP_BINARY,__DIR__.'/customer_document_editor_action_child.php',$database],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 fwrite($pipes[0],json_encode($input));fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($proc);
 repairAssert($exit===0&&$errors==='','Action child failed: '.$errors.' '.$output);return json_decode($output,true,512,JSON_THROW_ON_ERROR);
};
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Freigabe <b>geprüft</b><br>{document.number} &amp; Grüße']]]]);
foreach(['approve','reject'] as $action)foreach([false,true] as $modern){
 $pdo->exec("UPDATE customer_documents SET status='internal_review',approval_mode='any' WHERE id=21;DELETE FROM customer_document_approvals WHERE document_id=21;INSERT INTO customer_document_approvals(document_id,approver_user_id,status,created_at,updated_at) VALUES(21,1,'pending',NOW(),NOW())");
 $input=['id'=>'21','document_action'=>$action,'comment'=>$editor];if($modern)$input['document_text_format']=Text::FORMAT;
 $result=$invoke($input);$check(str_contains($result['redirect'],'action_done='.$action),'controller succeeds '.$action.'/'.$modern);
 $saved=$pdo->query('SELECT comment FROM customer_document_approvals WHERE document_id=21')->fetchColumn();$expected=$modern?"Freigabe geprüft\nDOC-21 & Grüße":$editor;
 $check($saved===$expected,'saved and reloaded comment '.$action.'/'.$modern);
 $event=$pdo->query('SELECT comment FROM customer_document_events WHERE document_id=21 ORDER BY id DESC LIMIT 1')->fetchColumn();$check($event===$expected,'history retains text '.$action.'/'.$modern);
}
foreach(['send_contact','release_and_send','send_internal'] as $action)foreach([false,true] as $modern){
 $pdo->exec("UPDATE customer_documents SET status='".($action==='release_and_send'?'approved':'released')."',public_enabled=1 WHERE id=21");
 $input=['id'=>'21','document_action'=>$action,'mail_subject'=>'Synthetische Nachricht','mail_message'=>$editor,'recipient_email'=>'recipient@example.invalid','internal_user_ids'=>['1']];if($modern)$input['document_text_format']=Text::FORMAT;
 $result=$invoke($input);$check(str_contains($result['redirect'],'action_done='.$action)&&count($result['mails'])===1,'controller and intercepted transport '.$action.'/'.$modern);
 $expected=$modern?"Freigabe geprüft\nDOC-21 & Grüße":$editor;
 $check(str_contains($result['mails'][0][2],nl2br(e($expected))),'actual rendered message '.$action.'/'.$modern);
 $check($result['mails'][0][0]===($action==='send_internal'?'synthetic@example.invalid':'recipient@example.invalid'),'recipient unchanged '.$action.'/'.$modern);
}
$pdo->exec("UPDATE customer_documents SET status='approved',public_enabled=0 WHERE id=21");
foreach(['{"blocks":[]}','{"blocks":[{"type":"image","data":{"url":"https://example.invalid"}}]}'] as $body){
 $before=$state();$result=$invoke(['id'=>'21','document_action'=>'release_and_send','document_text_format'=>Text::FORMAT,'mail_message'=>$body,'recipient_email'=>'recipient@example.invalid']);
 $check(str_contains($result['redirect'],'action_error=')&&$result['mails']===[],'invalid rich message rejected before release/transport');$check($state()===$before,'invalid message leaves all data unchanged');
}
echo json_encode(['count'=>count($checks),'passed'=>$checks,'real_controller'=>true,'mail_transport_intercepted'=>true,'production_tested'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
