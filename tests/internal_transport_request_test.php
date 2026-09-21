<?php
declare(strict_types=1);
require __DIR__.'/support/internal_transport_request_bootstrap.php';
use App\Services\{InternalTransportRequestService as Service, InternalTransportRequestFields as Fields, PublicRequestMailService as Mail, PublicRequestRepository as Repository, PublicRequestDetailRenderer as Renderer};
$pdo=internalRequestFixture();$service=new Service();$input=internalRequestInput();
internalCheck(array_column($service->recipients($pdo),'id')===[5,8],'Recipients require an active uniquely linked account; explicit link and email fallback');
$result=$service->validate($pdo,$input);internalCheck($result['errors']===[],implode('; ',$result['errors']));
$created=$service->create($pdo,$input+['responsible_user_id'=>'1','created_by'=>'999','internal_recipient'=>['user_id'=>1,'email'=>'forged@example.test']],1);
$lead=$pdo->query('SELECT * FROM leads')->fetch();
internalCheck($lead['responsible_user_id']===2 && $lead['created_by']===1 && $lead['customer_id']===1 && $lead['customer_contact_id']===11,'Lead assigned to selected handler, author retained');
internalCheck(str_starts_with($lead['subject'],'Interne Anfrage') && str_starts_with($lead['description'],'Interne Transportanfrage'),'Internal origin visible');
internalCheck(count(Mail::$sent)===1 && Mail::$sent[0][2]==='internal_request' && Mail::$sent[0][3]==='bearbeiter@example.test','Only selected internal recipient receives mail');
internalCheck(App\Services\CustomerActivityNotificationService::$calls===0,'No automatic customer notifications');
$detail=Repository::detail($pdo,$created['lead_id']);internalCheck(count($detail['load_items'])===1 && (float)$detail['weight_kg']===40.0,'Positions and calculated weight stored');
internalCheck(str_contains(Renderer::render($pdo,$created['lead_id']),'Interne Anfrage'),'Lead detail identifies internal origin');
$modeFields=['sea'=>['sea_load'=>'fcl','origin_port'=>'Hamburg','destination_port'=>'Shanghai','container_type'=>'40 HC','container_count'=>'2'],'air'=>['origin_airport'=>'VIE','destination_airport'=>'JFK'],'rail_intermodal'=>['origin_terminal'=>'Graz','destination_terminal'=>'Hamburg'],'warehouse'=>['warehouse_location'=>'Graz','warehouse_services'=>'Kommissionierung']];
foreach (Fields::MODES as $mode=>$label) {
    $data=array_replace($input,['service_type'=>$mode,'goods_description'=>'Maschinenteile'],$modeFields[$mode]??[]);
    $result=$service->validate($pdo,$data);internalCheck($result['errors']===[],$label.': '.implode('; ',$result['errors']));
    $saved=$service->create($pdo,$data,1);$stored=Repository::detail($pdo,$saved['lead_id']);internalCheck(str_contains($stored['notes'],'Transportart: '.$label),'Mode-specific summary retained');
    if ($mode==='sea') { internalCheck(str_contains($stored['notes'],'Bestimmungshafen: Shanghai'),'Sea detail stored'); }
}
$ftl=array_replace($input,['service_type'=>'ftl','goods_description'=>'Maschinenteile','goods_value'=>'12500,50']);
unset($ftl['load_items']);
internalCheck($service->validate($pdo,$ftl)['errors']===[],'FTL accepted without positions');
$ftl['load_items']=[['quantity'=>['stale invalid input']]];
$saved=$service->create($pdo,$ftl,1);$stored=Repository::detail($pdo,$saved['lead_id']);
internalCheck($stored['load_items']===[] && (int)$stored['package_count']===0 && (float)$stored['goods_value']===12500.5,'FTL ignores stale positions and retains goods value');
$html=Renderer::render($pdo,$saved['lead_id']);
internalCheck(str_contains($html,'Maschinenteile') && !str_contains($html,'Lademittel') && !str_contains($html,'Ladungspositionen'),'FTL detail omits package fields');
$description=$pdo->query('SELECT description FROM leads WHERE id='.(int)$saved['lead_id'])->fetchColumn();
internalCheck(!str_contains($description,'Sendung:') && !str_contains($description,'Ladungspositionen'),'FTL lead has no fabricated totals');
internalCheck(!str_contains(end(Mail::$sent)[5],'Ladungspositionen'),'FTL email omits positions');
internalCheck($service->validate($pdo,array_replace($ftl,['goods_description'=>'']))['errors']!==[],'FTL requires content description');
$before=(int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn();$sent=count(Mail::$sent);
$invalid=[['customer_id'=>'999'],['customer_contact_id'=>'22'],['recipient_id'=>'6'],['recipient_id'=>'7'],['service_type'=>'invalid'],['pickup_country'=>'XX'],['pickup_date'=>'2026-02-30'],['pickup_date'=>'2026-10-02','delivery_date'=>'2026-10-01'],['service_type'=>'sea'],['email'=>'bad'],['customer_id'=>[]],['load_items'=>[]],['load_items'=>[['quantity'=>[]]]],['load_items'=>[['quantity'=>'1.5']]],['load_items'=>[['quantity'=>'1','weight_per_colli_kg'=>'-2']]]];
foreach ($invalid as $change) {
    try { $service->create($pdo,array_replace($input,$change),1);throw new RuntimeException('Invalid request accepted'); }
    catch (InvalidArgumentException) {}
}
internalCheck((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()===$before && count(Mail::$sent)===$sent,'Invalid forms neither write nor send');
$pdo->exec("UPDATE users SET status='disabled' WHERE id=2");internalCheck($service->validate($pdo,$input)['errors']!==[],'Disabled handler rejected');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$pdo->exec("INSERT INTO users VALUES(4,'Ambiguous','other@example.test','active',5)");internalCheck($service->validate($pdo,$input)['errors']!==[],'Ambiguous account association rejected');$pdo->exec('DELETE FROM users WHERE id=4');
Mail::$success=false;$failed=$service->create($pdo,$input,1);internalCheck(!$failed['mail_sent'] && Repository::detail($pdo,$failed['lead_id'])!==null,'Mail failure retains saved lead');
$pdo->exec("CREATE TRIGGER fail_entry BEFORE INSERT ON lead_entries BEGIN SELECT RAISE(ABORT,'fixture failure'); END;");
$before=(int)$pdo->query('SELECT COUNT(*) FROM public_lead_requests')->fetchColumn();$sent=count(Mail::$sent);
try { $service->create($pdo,$input,1);throw new RuntimeException('Expected database failure'); } catch (PDOException) {}
internalCheck((int)$pdo->query('SELECT COUNT(*) FROM public_lead_requests')->fetchColumn()===$before && count(Mail::$sent)===$sent,'Database failure rolls back request and prevents mail');
echo "internal transport request tests passed\n";
