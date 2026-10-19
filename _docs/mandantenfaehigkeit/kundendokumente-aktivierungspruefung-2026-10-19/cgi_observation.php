<?php
declare(strict_types=1);
$root='placeholder';
$started=microtime(true);$rows=[];$samples=0;$failures=0;
preg_match('/^btime (\d+)$/m',(string)file_get_contents('/proc/stat'),$m);$boot=(int)($m[1]??0);$hz=(int)trim((string)shell_exec('/usr/bin/getconf CLK_TCK'));
while(microtime(true)-$started<12){$samples++;
 foreach(glob('/proc/[0-9]*/comm') as $p){$comm=@file_get_contents($p);if(!is_string($comm)||!preg_match('/php|cgi|lsapi/i',$comm))continue;$dir=dirname($p);$pid=(int)basename($dir);if($pid===getmypid())continue;
 $status=@file_get_contents($dir.'/status');$ps=@file_get_contents($dir.'/stat');if(!is_string($status)||!is_string($ps)){if(file_exists($dir))$failures++;continue;}
 preg_match('/^Uid:\s+(\d+)/m',$status,$u);$end=strrpos($ps,')');$fields=preg_split('/\s+/',trim(substr($ps,$end+1)));$epoch=$boot+(float)$fields[19]/$hz;
 $row=$rows[$pid]??['pid'=>$pid,'name'=>trim($comm),'uid'=>(int)($u[1]??-1),'started_at_utc'=>gmdate('c',(int)$epoch),'started_after_package'=>$epoch>strtotime('2026-10-18T08:47:46Z'),'first_seen_utc'=>gmdate('c'),'observations'=>0];
 if(str_contains($comm,'cgi')){$cmd=@file_get_contents($dir.'/cmdline');$row['executable_argument_zero']=is_string($cmd)?explode("\0",$cmd)[0]:null;$cwd=@readlink($dir.'/cwd');$row['cwd_matches_project']=$cwd===false?null:realpath($cwd)===realpath($root);$row['cwd_readable']=$cwd!==false;}
 $row['observations']++;$row['last_seen_utc']=gmdate('c');$rows[$pid]=$row;
 } usleep(100000);
}
echo json_encode(['ok'=>true,'read_only'=>true,'started_at_utc'=>gmdate('c',(int)$started),'finished_at_utc'=>gmdate('c'),'samples'=>$samples,'matching_metadata_failures'=>$failures,'processes'=>array_values($rows),'no_environment_or_request_arguments_read'=>true,'processes_terminated'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
