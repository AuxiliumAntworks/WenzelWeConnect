<?php
declare(strict_types=1);
// Reuse the existing guarded native tenant fixture without modifying the shared workflow test.
$source=file_get_contents(__DIR__.'/tenant_offer_workflow_mariadb_test.php');
$marker="    if(defined('TENANT_OFFER_NOTE_TEST'))";
$at=strpos($source,$marker);
if($at===false)throw new RuntimeException('Fixture anchor changed.');
$source=substr_replace($source,"    require __DIR__.'/support/cooperation_intro_editor_tenant_cases.php';\n    return;\n",$at,0);
eval('?>'.$source);
