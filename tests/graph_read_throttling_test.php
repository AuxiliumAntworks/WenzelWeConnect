<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{GraphClient,GraphReadRetryService as Retry,GraphHttpTransport,WeMailAttachmentService};

$limited=['status'=>429,'body'=>'{"error":{"message":"Application is over its MailboxConcurrency limit."}}','headers'=>['retry-after'=>'2']];
$clock=100.0;$waits=[];$requests=[];
$now=static function()use(&$clock){return $clock;};
$sleep=static function($delay)use(&$clock,&$waits){$waits[]=$delay;$clock+=$delay;};
$retry=static function($timeout)use(&$requests,$limited){$requests[]=$timeout;return count($requests)===1?$limited:['status'=>200,'body'=>'{}'];};
$result=Retry::recover($limited,$retry,108,$sleep,$now);
mailSame(200,$result['status'],'Throttle recovers');mailSame([2.0,2.0],$waits,'Retry-After respected');mailSame([6,4],$requests,'Remaining budget bounds retry timeout');
mailSame(3.0,Retry::delay(['headers'=>['Retry-After'=>gmdate('D, d M Y H:i:s',103).' GMT']],100,0),'HTTP date honored');
mailSame(1.0,Retry::delay([],100,0),'Backoff starts at one second');mailSame(2.0,Retry::delay([],100,1),'Backoff doubles');
$waits=[];$requests=[];
mailSame(429,Retry::recover(array_replace($limited,['headers'=>['retry-after'=>'60']]),$retry,108,$sleep,$now)['status'],'Long Retry-After does not block page');mailSame([],$requests,'No early retry');
foreach([400,401,403,404,500,200] as $status)Retry::recover(array_replace($limited,['status'=>$status]),$retry,108,$sleep,$now);
mailSame([],$requests,'Only throttling/service unavailable retried');
$clock=100;$requests=[];Retry::recover($limited,$retry,100.5,$sleep,$now);mailSame([],$requests,'Deadline prevents retries');
$clock=100;$requests=[];$waits=[];
Retry::recover($limited,static function($timeout)use(&$requests,$limited){$requests[]=$timeout;return $limited;},120,$sleep,$now);mailSame(2,count($requests),'At most two retries');
$clock=100;$waits=[];$result=Retry::recover(['status'=>503,'headers'=>[]],static fn()=>['status'=>200],108,$sleep,$now);mailSame(200,$result['status'],'Service unavailable read recovers');

final class ThrottlingGraphFixture implements GraphHttpTransport {
 public array $calls=[],$batches=[],$attempts=[];
 public bool $persistent=false;
 public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array{
  $this->calls[]=compact('method','url','timeout');$count=$this->attempts[$url]=($this->attempts[$url]??0)+1;
  if(str_contains($url,'throttle')&&($this->persistent||$count===1))return ['status'=>429,'body'=>'{"error":{"message":"MailboxConcurrency limit"}}','headers'=>['retry-after'=>$this->persistent?'60':'0'],'content_type'=>'application/json'];
  if(str_contains($url,'attachments?'))return ['status'=>200,'body'=>json_encode(['value'=>array_map(fn($i)=>['id'=>'image-'.$i,'name'=>'Bild'.$i.'.png','contentType'=>'image/png','isInline'=>true],range(1,9))]),'content_type'=>'application/json'];
  if(preg_match('~/attachments/image-(\d+)$~',$url,$match))return ['status'=>200,'body'=>json_encode(['id'=>'image-'.$match[1],'name'=>'Bild'.$match[1].'.png','contentId'=>'bild'.$match[1].'@mail','contentType'=>'image/png','contentBytes'=>'eA==']),'content_type'=>'application/json'];
  if(str_contains($url,'missing'))return ['status'=>404,'body'=>'{"error":{"message":"missing"}}','content_type'=>'application/json'];
  return ['status'=>200,'body'=>json_encode(['url'=>$url]),'content_type'=>'application/json'];
 }
 public function multiGet(array $urls,array $headers):array{
  $this->batches[]=$urls;$out=[];foreach($urls as $key=>$url)$out[$key]=['ok'=>true,'response'=>$this->request('GET',$url,$headers,null,30)];return $out;
 }
}
$graph=new ThrottlingGraphFixture();
GraphClient::usingTransport($graph,function()use($graph){
 $urls=[7=>'https://graph.test/one','image'=>'https://graph.test/throttle',42=>'https://graph.test/missing','last'=>'https://graph.test/last','tail'=>'https://graph.test/tail'];
 $result=GraphClient::multiGet($urls,'test-token');mailSame(array_keys($urls),array_keys($result),'Result keys and order preserved');
 mailSame([2,2,1],array_map('count',$graph->batches),'Large collections limited to two parallel reads');
 mailCheck($result['image']['ok']&&$result['last']['ok']&&!$result[42]['ok'],'Recovered image and partial failure stay associated');
 mailSame(2,$graph->attempts['https://graph.test/throttle'],'Only throttled image retried');mailSame(1,$graph->attempts['https://graph.test/one'],'Successful data not fetched twice');
 GraphClient::request('GET','https://graph.test/single-throttle','test-token');mailSame(2,$graph->attempts['https://graph.test/single-throttle'],'Attachment-list single GET recovers');
 foreach(['POST','PATCH','DELETE'] as $method){mailThrows(fn()=>GraphClient::request($method,'https://graph.test/'.$method.'-throttle','test-token',[]),'begrenzt');mailSame(1,$graph->attempts['https://graph.test/'.$method.'-throttle'],'Writes are never retried');}
 $graph->persistent=true;$graph->batches=[];
 $result=GraphClient::multiGet(['a'=>'https://graph.test/persistent-throttle','b'=>'https://graph.test/ok','c'=>'https://graph.test/not-issued'],'test-token');
 mailCheck(!$result['a']['ok']&&$result['b']['ok']&&!$result['c']['ok'],'Long throttling keeps successes, reports pending images');mailSame(1,count($graph->batches),'Unrecovered throttle stops subsequent waves');
 GraphClient::setDeadline(microtime(true)-1);
 try{$result=GraphClient::multiGet(['x'=>'https://graph.test/deadline'],'test-token');mailCheck(!$result['x']['ok'],'Expired batch deadline is reported');mailCheck(!isset($graph->attempts['https://graph.test/deadline']),'Expired batch never reaches transport');}finally{GraphClient::setDeadline(null);}
 $graph->persistent=false;$graph->batches=[];
 $html=implode('',array_map(fn($i)=>'<img src="cid:bild'.$i.'@mail">',range(1,9)));
 $preview=WeMailAttachmentService::embedMessageInlineImagesForPreview(['mailbox_type'=>'personal'],'message-1',$html,'test-token');
 mailSame(9,substr_count($preview,'data:image/png;base64,'),'All nine inline images embedded');mailSame([2,2,2,2,1],array_map('count',$graph->batches),'Actual WeMail preview uses bounded waves');
 $pdo=mailFixture();$connectionId=mailConnection($pdo);$mailbox=$pdo->query('SELECT * FROM user_m365_mailboxes LIMIT 1')->fetch();
 $rows=[['id'=>'message-1','subject'=>'Bildertest','body'=>['content'=>$html]]];$graph->batches=[];
 $surface=App\Services\WeMailInboxService::surfaceData($pdo,7,[],[],[],$rows,[],$connectionId,(int)$mailbox['id'],'inbox','Posteingang',$mailbox,'',false,'',[],false);
 mailSame('', $surface['inlineImageLoadError'],'Inbox has no image-loading warning');
 mailSame(9,count($surface['inlineImages']),'Inbox resolves every image');
 mailCheck(max(array_map('count',$graph->batches))<=2,'Inbox body/attachments and image detail requests share bounded transport');

});
echo "Graph read throttling, bounded concurrency, retry budget and WeMail inline image tests passed\n";
