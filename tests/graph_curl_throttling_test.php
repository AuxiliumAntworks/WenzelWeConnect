<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{CurlGraphHttpTransport,GraphClient};
$server=proc_open(['python3',__DIR__.'/support/graph_throttling_http_server.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($server))throw new RuntimeException('Local HTTP fixture failed to start');
try{
 stream_set_timeout($pipes[1],5);$port=(int)trim((string)fgets($pipes[1]));mailCheck($port>0,'Local server port available');$base='http://127.0.0.1:'.$port;
 $transport=new CurlGraphHttpTransport();
 $response=$transport->request('GET',$base.'/throttled/3',[],null,5);mailSame(429,$response['status'],'HTTP status captured');mailSame('3',$response['headers']['retry-after'],'Single response retains Retry-After');
 mailSame([],$transport->request('GET',$base.'/ok',[],null,5)['headers'],'Reused handle resets response headers');
 $responses=$transport->multiGet(['one'=>$base.'/throttled/2','two'=>$base.'/throttled/5'],[]);
 mailSame('2',$responses['one']['response']['headers']['retry-after'],'First parallel header associated correctly');mailSame('5',$responses['two']['response']['headers']['retry-after'],'Second parallel header associated correctly');
 GraphClient::usingTransport($transport,function()use($base){
  $urls=[];for($i=0;$i<9;$i++)$urls['image-'.$i]=$base.'/image/'.$i;
  $results=GraphClient::multiGet($urls,'fixture-token');mailSame(9,count($results),'All actual HTTP image responses returned');
  foreach($results as $key=>$result){mailCheck($result['ok'],'Image loaded '.$key);mailCheck($result['data']['peak']<=2,'Actual parallel HTTP requests bounded');}
 });
 echo "Real cURL Retry-After capture, handle reuse and bounded parallel HTTP tests passed\n";
}finally{proc_terminate($server);foreach($pipes as $pipe)fclose($pipe);proc_close($server);}
