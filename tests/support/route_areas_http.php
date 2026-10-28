<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$log=getenv('ROUTE_AREAS_HTTP_LOG');if(!$log||is_link($log)){http_response_code(500);exit;}
file_put_contents($log,json_encode(['path'=>parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'query'=>$_GET])."\n",FILE_APPEND|LOCK_EX);
header('Content-Type: application/json');
if(str_starts_with($_SERVER['REQUEST_URI'],'/unavailable/')){http_response_code(503);echo '{}';exit;}
$data=json_decode(file_get_contents(__DIR__.'/../fixtures/route-areas/brussels-city.json'),true);
if(str_starts_with($_SERVER['REQUEST_URI'],'/no-geometry/'))unset($data['routes'][0]['geometry']);
echo json_encode($data);
