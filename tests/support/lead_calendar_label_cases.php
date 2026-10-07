<?php
// Real saved account/calendar names and existing settings; no external Graph calls.
$gContext=App\Services\LeadCalendarContext::forBinding($pdo,2,(int)$globalBinding['id']);
$wContext=App\Services\LeadCalendarContext::forBinding($pdo,2,(int)$wenzelBinding['id']);
$gName=(string)$pdo->query('SELECT name FROM app_tenants WHERE id=2')->fetchColumn();
$pdo->exec("ALTER TABLE app_tenants ADD COLUMN IF NOT EXISTS entry_domain VARCHAR(190); UPDATE app_tenants SET entry_domain='global.example.test' WHERE id=2");
repairAssert(App\Services\LeadCalendarLabels::baseUrl($pdo,2,'https://wenzel.example.test')==='https://global.example.test','Calendar link used another tenant domain');
repairAssert(App\Services\LeadCalendarLabels::baseUrl($pdo,1,'https://wenzel.example.test')==='https://wenzel.example.test','Wenzel calendar URL changed');
$legacyCategory=App\Services\LeadCalendarCategoryService::config($pdo,'appointment',false,1);
$ownCategory=App\Services\LeadCalendarCategoryService::config($pdo,'appointment',false,2);
repairAssert($legacyCategory['name']==='Wenzel – Termin' && $ownCategory['name']===$gName.' – Termin' && $legacyCategory['color']===$ownCategory['color'],'Calendar category lost tenant name or changed color/Wenzel');
repairAssert(App\Services\LeadCalendarSettingsService::followUpCategory($pdo,2)['name']===$gName.' – Wiedervorlage','Reminder category retained Wenzel');
foreach([true,false] as $followUp){
    $body=App\Services\LeadCalendarLabels::intro($pdo,$gContext,$followUp);
    repairAssert(str_starts_with($body,'Systemeintrag aus '.$globalBinding['source_name'].'.') && str_contains($body,$gName.'-System') && !str_contains($body,'Wenzel'),'Calendar body lost explicit calendar/tenant');
    repairAssert(App\Services\LeadCalendarLabels::systemEntry($body),'Generated Global system note would be reimported');
}
repairAssert(App\Services\LeadCalendarLabels::intro($pdo,$wContext,true)==="Systemeintrag aus Wenzel WeLead.\nDiese Wiedervorlage wird im Wenzel-System verwaltet.\n\n",'Wenzel calendar body changed');
repairAssert(App\Services\LeadCalendarLabels::cancellation($pdo,$gContext)==='Der Termin wurde in '.$globalBinding['source_name'].' abgesagt.','Cancellation used another calendar name');
repairAssert(App\Services\LeadCalendarLabels::conflict($pdo,$gContext)==='Termin wurde in Outlook und '.$gName.' geändert.','Conflict retained Wenzel');
repairAssert(App\Services\LeadCalendarLabels::conflict($pdo,$wContext)==='Termin wurde in Outlook und Wenzel geändert.','Wenzel conflict changed');
repairAssert(App\Services\LeadCalendarLabels::calendarName($pdo,$gContext,'leads')===$globalBinding['source_name'],'Calendar error/audit name lost saved name');
repairAssert(App\Services\LeadCalendarLabels::calendarName($pdo,null,'appointments')==='Wenzel WeConnect','Legacy calendar error name changed');
repairAssert(!App\Services\LeadCalendarLabels::systemEntry('Gespräch mit Global Mind am Montag.'),'Ordinary appointment treated as system note');
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value) VALUES('lead_calendar_category_appointment_name','Besonderer Termin')");
repairAssert(App\Services\LeadCalendarCategoryService::config($pdo,'appointment',false,1)['name']==='Besonderer Termin','Customized Wenzel category changed');
repairAssert(App\Services\LeadCalendarCategoryService::config($pdo,'appointment',false,2)['name']===$gName.' – Besonderer Termin','Customized category not bound to tenant');
$pdo->exec("DELETE FROM offer_settings WHERE setting_key='lead_calendar_category_appointment_name'");
echo "Outlook labels: saved calendar/tenant names, unchanged Wenzel wording/colors and system-note exclusion passed.\n";
