<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
$script=(string)file_get_contents(__DIR__.'/../public/assets/admin/leads-form.js');
$detail=(string)file_get_contents(__DIR__.'/../app/Admin/lead_detail_view.php');

foreach([
    'name="complete_parent_lead" id="completeParentLead"',
    'status_code=:status_code,follow_up_at=NULL,completed_at=NOW()',
    "':status_code'=>'completed'",
    'lead.followup.parent_completed',
    '\\App\\Services\\LeadFollowUpCalendarService::sync(\\current_user_id(), $_SERVER, $pdo,$parentLeadId,false)',
    'parent_lead_completed=1',
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Folgelead-Abschlusslogik fehlt: '.$needle);
    }
}

foreach([
    'completeParentLead.value=window.confirm',
    'completeParentLead.dataset.confirmMessage',
    "?'1':'0'",
] as $needle){
    if(!str_contains($script,$needle)){
        throw new RuntimeException('Rückfrage zum Abschluss des Ausgangsleads fehlt: '.$needle);
    }
}

if(!str_contains($detail,'Der Ausgangslead wurde auf „Erledigt“ gesetzt.')){
    throw new RuntimeException('Erfolgsmeldung für erledigten Ausgangslead fehlt.');
}

echo "lead followup parent completion test passed\n";
