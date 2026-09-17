<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function e(string $value):string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function page_start(...$args):void {}
function page_end():void {}
function csrf_field():string { return ''; }
$config=[];$configError='';$saveError='';$configPath='/example/.backup.env';$lastReport=[];$backupHistory=[];
foreach ([['mode'=>'600','secure'=>true],['mode'=>'644','secure'=>false],['mode'=>null,'secure'=>false]] as $configPermissions) {
    foreach ([true,false] as $configWritable) {
        ob_start();require dirname(__DIR__).'/app/Views/settings/backups.php';$html=ob_get_clean();
        $expected='w-card-title '.($configPermissions['secure']?'uk-text-success':'uk-text-danger');
        if(!str_contains($html,$expected))throw new RuntimeException('Color must depend on file mode, independently of writability');
        if(!str_contains($html,$configPermissions['mode']===null?'Modus nicht ermittelbar':'Modus '.$configPermissions['mode']))throw new RuntimeException('Mode is visible');
        if(strpos($html,'Backup-Protokolle öffnen')<strpos($html,'Plesk-Cronjob'))throw new RuntimeException('History must be at the bottom');
    }
}
echo "backup settings view test passed\n";
