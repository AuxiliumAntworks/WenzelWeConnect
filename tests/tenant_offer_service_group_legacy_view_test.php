<?php
declare(strict_types=1);
$cases=[['action'=>'create'],['action'=>'create','empty'=>'1'],['action'=>'create','long'=>'1'],['action'=>'assign'],['action'=>'assign','long'=>'1'],['action'=>'move_group'],['action'=>'delete'],['action'=>'delete','empty'=>'1'],['action'=>'create','error'=>'1'],['error_page'=>'1','error'=>'1']];
foreach($cases as $case){
 $render=static function(array $query):string {
  $p=proc_open([PHP_BINARY,__DIR__.'/support/tenant_offer_service_group_preview.php',json_encode($query,JSON_THROW_ON_ERROR)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);$exit=proc_close($p);
  if($exit!==0||$err!=='')throw new RuntimeException($err.' '.$out);
  return preg_replace('/>\s+</','><',$out);
 };
 $before=$render($case+['baseline'=>'1']);$after=$render($case+['legacy'=>'1']);
 if($before!==$after||str_contains($after,'name="tenant_context"'))throw new RuntimeException('Legacy view changed: '.json_encode($case));
}
echo "10 existing legacy view states render unchanged without tenant fields (inter-tag whitespace normalized).\n";
