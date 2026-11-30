<?php
require $argv[1].'/app/bootstrap.php';
$src=file_get_contents($argv[1].'/app/Http/routes.php');
preg_match_all("~\\\$router->(get|post)\(\s*'([^']+)'\s*,\s*\[([A-Za-z\\\\]+)::class,\s*'([^']+)'\]\s*,\s*(.*?)\);~s",$src,$m,PREG_SET_ORDER);
$rows=[];
$basic=new ReflectionMethod(App\Http\TenantAreaBoundary::class,'basic');
foreach($m as $r){[$all,$verb,$path,$ctl,$method,$rest]=$r;
  $ready=(bool)preg_match("~tenantReady\\s*:\\s*true~",$rest)||(bool)preg_match("~,\\s*true\\s*\$~",trim($rest));
  $access=trim(preg_replace('~,\s*tenantReady\s*:\s*\w+~','',$rest));
  $p=rtrim($path,'*'); $p=rtrim($p,'/') ?: $p;
  $area=App\Http\TenantAreaBoundary::area($p);
  $isBasic=$basic->invoke(null,$p);
  $cls = $isBasic?'basic':($area===null?'global':($ready?'area-ready':'area-notready'));
  if(str_starts_with($path,'/system')===false && $area===null) $cls='public/other';
  $rows[]=[$cls,$verb,$path,$access,$area??'-',$ctl.'::'.$method];
}
$c=[];foreach($rows as $r)$c[$r[0]]=($c[$r[0]]??0)+1; print_r($c);
file_put_contents($argv[2],implode("\n",array_map(fn($r)=>implode("\t",$r),$rows)));
