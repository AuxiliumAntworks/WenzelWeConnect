<?php
require '/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect/app/Database/MigrationRunner.php';
$data = json_decode(file_get_contents('data_migs.json'), true);
$out=[];
foreach ($data as $m) {
  $sql = file_get_contents('/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect/_database/migrations/'.$m);
  foreach (App\Database\MigrationRunner::splitStatements($sql) as $st) {
    $c = trim(preg_replace('~(--[^\n]*\n|/\*.*?\*/)~s','',$st."\n"));
    if (preg_match('~^INSERT\s+(?:IGNORE\s+)?INTO\s+`?(\w+)`?\s*\(([^)]*)\)\s*(VALUES|SELECT)(.*)$~is',$c,$x)) {
      $out[$m][]=['t'=>$x[1],'cols'=>array_map(fn($s)=>trim($s," `\n\t"),explode(',',$x[2])),'mode'=>strtoupper($x[3]),'rest'=>preg_replace('~\s+~',' ',$x[4])];
    } elseif (preg_match('~^(UPDATE|DELETE)~i',$c)) { $out[$m][]=['t'=>'#'.strtoupper(substr($c,0,6)),'sql'=>mb_substr(preg_replace('~\s+~',' ',$c),0,300)]; }
  }
}
file_put_contents('ins.json', json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
