<?php
declare(strict_types=1);
foreach(['','&standalone=1'] as $view){
 foreach(['removed=1','removed=1&sysadmin=1','removed=1&sysadmin=1&mixed=1','long=1','empty=1','locked=1'] as $query){
  $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_hidden_documents_page.php',$query.$view],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
  if(proc_close($p)!==0||$error!=='')throw new RuntimeException($error);
  $admin=str_contains($query,'sysadmin');$removed=str_contains($query,'removed');$mixed=str_contains($query,'mixed');
  if(str_contains($html,'Ausgeblendet')!==$admin)throw new RuntimeException('Incorrect hidden badge');
  if($removed&&!$admin&&str_contains($html,'Einladung_Druck'))throw new RuntimeException('Normal user sees hidden filename');
  if($removed&&str_contains($html,'data-tender-document-remove'))throw new RuntimeException('Hidden row still offers removal');
  if($removed&&(str_contains($html,'document-group-download')!==$mixed))throw new RuntimeException('ZIP available without active documents');
  if($removed&&!$admin&&str_contains($html,'blendet'))throw new RuntimeException('Implementation detail in normal removal feedback');
 }
}
echo "Document views: normal/sysadmin visibility, badge, current ZIP, empty, long, locked and both views passed.\n";
