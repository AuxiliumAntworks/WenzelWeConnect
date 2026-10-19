<?php
// Verify cross-table evidence, not only a successful response. Audit IDs deliberately start at 900000.
$eventRefs=0;$resolutionRefs=0;
foreach($pdo->query("SELECT user_id,entity_id,new_data FROM audit_logs WHERE entity_type='customer_document'")->fetchAll() as $audit){
    $data=json_decode((string)$audit['new_data'],true)?:[];
    foreach(['event_id','document_event_id'] as $key)if(isset($data[$key])){
        $q=$pdo->prepare('SELECT document_id,user_id FROM customer_document_events WHERE id=?');$q->execute([$data[$key]]);$event=$q->fetch();
        repairAssert($event&&(int)$event['document_id']===(int)$audit['entity_id']&&(int)$event['user_id']===(int)$audit['user_id'],'Document audit must reference its actual event and actor');$eventRefs++;
    }
    if(isset($data['resolution_id'])){
        $q=$pdo->prepare('SELECT document_id,actor_id FROM tenant_document_delivery_resolutions WHERE id=?');$q->execute([$data['resolution_id']]);$row=$q->fetch();
        repairAssert($row&&(int)$row['document_id']===(int)$audit['entity_id']&&(int)$row['actor_id']===(int)$audit['user_id'],'Reconciliation audit must reference actual evidence');$resolutionRefs++;
    }
}
$check($eventRefs>0,'audited save/restore/approval records reference real document events and actors');
$check($resolutionRefs>0,'audited reconciliation records reference real evidence');
$bad=(int)$pdo->query('SELECT COUNT(*) FROM tenant_document_review_notifications n LEFT JOIN customer_document_events e ON e.id=n.review_event_id AND e.document_id=n.document_id WHERE e.id IS NULL')->fetchColumn();
$check($bad===0&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_document_review_notifications')->fetchColumn()>0,'review queue references real document events');
$bad=(int)$pdo->query("SELECT COUNT(*) FROM tenant_document_operations o LEFT JOIN customer_documents d ON d.id=o.document_id AND d.tenant_id=o.tenant_id WHERE o.action_code IN('create','upload','mail_attachment') AND d.id IS NULL")->fetchColumn();
$check($bad===0,'creation/upload/import operations retain real document links for retries');
$internalRefs=0;foreach($pdo->query("SELECT document_id,result_json FROM tenant_document_operations WHERE action_code='send_internal'")->fetchAll() as $operation){$data=json_decode((string)$operation['result_json'],true)?:[];if(!isset($data['event_id']))continue;$q=$pdo->prepare('SELECT document_id,event_type FROM customer_document_events WHERE id=?');$q->execute([$data['event_id']]);$event=$q->fetch();repairAssert($event&&(int)$event['document_id']===(int)$operation['document_id']&&$event['event_type']==='sent_internal','Internal completion must point to actual send event');$internalRefs++;}
$check($internalRefs>0,'internal send completion retains real event id');
