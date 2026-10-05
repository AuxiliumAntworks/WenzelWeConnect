<?php
// Synthetic browser fixture: no live connection, files or user data.
ob_start(); require __DIR__.'/tender_detail_page.php'; ob_end_clean();
$tenant=1;
$rows=isset($_GET['empty'])?[]:[[
    'id'=>125,'title'=>isset($_GET['long'])?str_repeat('Lange Ausschreibung für Transportrelationen ',8):'Beispielausschreibung',
    'customer_name'=>'Beispielunternehmen Logistik GmbH','status_code'=>'draft',
    'deleted_at'=>'2026-10-05 11:00:00','deleted_by_name'=>'Beispiel Sysadmin',
    'fields'=>['context'=>'synthetic-restore-context','signature'=>'synthetic-restore-signature'],
]];
$pagination=App\Services\PaginationService::state([],count($rows));$query='';
echo (new App\Views\ViewRenderer())->render('tenancy/tender-trash',compact('tenant','rows','pagination','query'));
