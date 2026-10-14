<?php
$setupGroups();
$overviewRead=$readGroups('create');
$overviewContext=App\Views\OfferServiceGroupForms::fromOverview(
    ['o'=>$overviewRead['offer'],'serviceGroupUi'=>['canEdit'=>true,'revision'=>$overviewRead['revision']]],
    ['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],str_repeat('k',64));
$fields=App\Views\OfferServiceGroupForms::fields($overviewContext,17000,$overviewRead['revision']);
$doc=new DOMDocument();$doc->loadHTML('<form>'.$fields.'</form>');$payload=[];
foreach($doc->getElementsByTagName('input') as $input)$payload[$input->getAttribute('name')]=$input->getAttribute('value');
$payload+=['offer_id'=>'17000','revision'=>$overviewRead['revision'],'action'=>'move_group','group_id'=>'170101','before_id'=>'170100'];
$verified=App\Tenancy\TenantOfferServiceGroupFormContext::verify($payload,str_repeat('k',64),1);
$writer->mutateForTenant(1,$verified['tenant'],$verified['subject'],$verified['expected'],$payload['action'],$payload);
$reload=$readGroups('move_group',['group_id'=>170101]);
repairAssert($reload['groups'][0]['id']===170101&&$reload['revision']!==$overviewRead['revision'],'Rendered overview payload lost order on reload');
$rejectGroups(fn()=>$writer->mutateForTenant(1,$verified['tenant'],$verified['subject'],$verified['expected'],$payload['action'],$payload),'Old rendered overview committed twice');
$setGroupRight(0);$rejectGroups(fn()=>$writer->mutateForTenant(1,$w,17000,$reload['revision'],$payload['action'],$payload),'Overview form bypassed revoked rights');$setGroupRight(1);
echo "Overview binding native: actual hidden fields -> verifier -> tenant mutation -> reloaded order; stale replay and revoked access rejected.\n";
