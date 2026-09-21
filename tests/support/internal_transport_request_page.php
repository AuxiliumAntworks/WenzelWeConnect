<?php
declare(strict_types=1);
require __DIR__.'/internal_transport_request_bootstrap.php';
$pdo=internalRequestFixture();$_SESSION=[];$_POST=[];$_GET=[];$_SERVER['REQUEST_METHOD']='GET';
$controller=new App\Http\Controller\InternalTransportRequestController();
if (($argv[1] ?? '')==='customers') { parse_str($argv[2] ?? '',$_GET);echo $controller->customers(); }
else { echo $controller->create(); }
