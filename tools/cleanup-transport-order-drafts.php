<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
$args=array_slice($argv,1);
if (array_diff($args,['--apply'])) {fwrite(STDERR,"Usage: php tools/cleanup-transport-order-drafts.php [--apply]\n");exit(2);}
echo json_encode(App\Services\TransportOrderDraftCleanup::run(in_array('--apply',$args,true)),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
