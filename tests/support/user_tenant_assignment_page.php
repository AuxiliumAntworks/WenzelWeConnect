<?php
declare(strict_types=1);
$case=$argv[1]??'normal';
$tenantAssignmentData=[
    'expected'=>'synthetic-version','allowed'=>$case==='empty'?[]:[1,2],
    'primary'=>$case==='empty'?0:2,'sysadmin'=>$case==='sysadmin',
    'tenants'=>[
        ['id'=>1,'name'=>'Wenzel Logistics GmbH'],
        ['id'=>2,'name'=>$case==='long'?'Global Mind – Gesellschaft mit einem bewusst sehr langen Mandantennamen für die Mobilprüfung':'Global Mind'],
        ['id'=>3,'name'=>'WeCombi'],
    ],
];
$microsoftAssignmentData=[
    'user'=>7,'expected'=>'synthetic-microsoft-version',
    'connections'=>[
        ['id'=>10,'display_name'=>'Global Mind','microsoft_email'=>'anne@global.example.test','connection_status'=>'connected'],
        ['id'=>11,'display_name'=>'Wenzel','microsoft_email'=>'anne@wenzel.example.test','connection_status'=>'connected'],
    ],
    'selection'=>$case==='empty'?[]:[2=>['connection_id'=>10,'appointments'=>'global-appointments','leads'=>'global-leads','mailbox'=>'1']],
    'rows'=>[
        ['tenant_id'=>2,'source_kind'=>'appointments','source_id'=>'global-appointments','source_name'=>'Global WeConnect','mailbox_id'=>null],
        ['tenant_id'=>2,'source_kind'=>'leads','source_id'=>'global-leads','source_name'=>'Gobal WeLead','mailbox_id'=>null],
        ['tenant_id'=>2,'source_kind'=>'mailbox','source_id'=>'anne@global.example.test','source_name'=>'anne@global.example.test','mailbox_id'=>1],
    ],
];
if($case==='long') {
    $microsoftAssignmentData['connections'][0]['display_name']='Global Mind – Konto mit sehr langer Bezeichnung für die Formularprüfung';
    $microsoftAssignmentData['rows'][0]['source_name']='Global WeConnect – Kundentermine und Besprechungen mit einer sehr langen Kalenderbezeichnung';
}
if($case==='error')$microsoftAssignmentData['connections'][]=['id'=>12,'display_name'=>'Testkonto – Abruf gestört','microsoft_email'=>'error@example.test','connection_status'=>'connected'];
$argv[1]=$case==='error'?'error':'edit';
ob_start();
require __DIR__.'/user_onboarding_page.php';
echo str_replace('</body>','<script src="/vendor/uikit/uikit-icons.min.js"></script></body>',ob_get_clean());
