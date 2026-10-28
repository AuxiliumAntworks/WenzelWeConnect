<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/toll_tariff_fixture.php';
$file=dirname(__DIR__,2).'/toll-test-fixture.json';
if(($argv[1]??'')==='cleanup'){
    $cfg=json_decode(file_get_contents($file),true,8,JSON_THROW_ON_ERROR);
    $pdo=tollTestConnection($cfg['database']);$pdo->exec('DROP DATABASE `'.$cfg['database'].'`');unlink($file);exit;
}
if(is_file($file))throw new RuntimeException('Existing local fixture must be cleaned first');
$pdo=tollTestConnection();$db=tollTestFixture($pdo);tariffTestMigration($pdo);
file_put_contents($file,json_encode(['database'=>$db],JSON_THROW_ON_ERROR));
echo "Isolated tariff browser fixture prepared.\n";
