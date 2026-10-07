<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
$script=(string)file_get_contents(__DIR__.'/../public/assets/admin/leads-form.js');

foreach([
    "['error'=>'contact_selection'",
    "['error'=>'appointment_time'",
    'DateTimeImmutable::createFromFormat',
    'id="leadEditorForm" autocomplete="off"',
    'name="subject" value="\'.e($r[\'subject\']).\'" autocomplete="off"',
    '/assets/admin/leads-form.js?v=',
    "substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/leads-form.js'),0,16)",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Lead-Create-Schutz fehlt: '.$needle);
    }
}

foreach([
    "contactFilter.value.trim()&&!contact.value",
    'Bitte den Ansprechpartner aus der Trefferliste auswählen',
    'end.value<=start.value',
] as $needle){
    if(!str_contains($script,$needle)){
        throw new RuntimeException('Clientseitiger Lead-Create-Schutz fehlt: '.$needle);
    }
}

echo "lead create input integrity test passed\n";
