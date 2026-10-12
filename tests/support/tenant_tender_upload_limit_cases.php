<?php
// Called only from the guarded synthetic MariaDB integration suite.
$limitTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$data);
$limitVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$limitTender));
foreach([20*1024*1024+1,64*1024*1024] as $size){
    $bytes="%PDF-1.4\n".str_repeat('x',$size-9);
    $ids=$docs->storeBatch(1,$w,$limitTender,$limitVersion,bin2hex(random_bytes(16)),'original',[['name'=>'large.pdf','bytes'=>$bytes]],'Grenzwert');
    repairAssert(strlen($bytes)===$size&&$docs->download(1,$w,$limitTender,$ids[0])['bytes']===$bytes,'Large upload/download changed bytes');
    unset($bytes);
}
$before=$docs->listing(1,$w,$limitTender);$beforePaths=glob($root.'/storage/tender_documents/'.$limitTender.'/*');
foreach(['single','batch','total'] as $kind){
    $bytes=str_repeat('x',64*1024*1024+($kind==='total'?0:1));
    try{
        if($kind==='single')$docs->store(1,$w,$limitTender,$limitVersion,bin2hex(random_bytes(16)),'large.txt','original',$bytes);
        else $docs->storeBatch(1,$w,$limitTender,$limitVersion,bin2hex(random_bytes(16)),'original',array_merge([['name'=>'large.txt','bytes'=>$bytes]],$kind==='total'?[['name'=>'extra.txt','bytes'=>'x']]:[]),'');
        throw new RuntimeException('Oversized '.$kind.' accepted');
    }catch(InvalidArgumentException $error){repairAssert(str_contains($error->getMessage(),'64 MiB'),'Wrong size error');}
    unset($bytes);
}
repairAssert($docs->listing(1,$w,$limitTender)===$before&&glob($root.'/storage/tender_documents/'.$limitTender.'/*')===$beforePaths,'Size rejection left rows/files');
echo "Tender upload boundary: >20 MiB and exact 64 MiB stored/downloaded unchanged; 64 MiB+1 and oversized total rejected atomically.\n";
