<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Http/TenderReplyUploads.php';
require dirname(__DIR__).'/app/Tenancy/TenantTenderDocuments.php';
use App\Http\TenderReplyUploads;
function rejectUpload(mixed $input): void {
    try{TenderReplyUploads::read($input);}catch(InvalidArgumentException){return;}
    throw new RuntimeException('Malformed or non-HTTP upload was accepted.');
}
if(TenderReplyUploads::read(null)!==[]||TenderReplyUploads::read(['name'=>[''],'tmp_name'=>[''],'error'=>[UPLOAD_ERR_NO_FILE],'size'=>[0]])!==[])throw new RuntimeException('Optional uploads rejected.');
rejectUpload('invalid');
rejectUpload(['name'=>['a.txt'],'tmp_name'=>[],'error'=>[0],'size'=>[1]]);
rejectUpload(['name'=>[['a.txt']],'tmp_name'=>['/tmp/x'],'error'=>[0],'size'=>[1]]);
rejectUpload(['name'=>['a.txt'],'tmp_name'=>['/tmp/x'],'error'=>[UPLOAD_ERR_PARTIAL],'size'=>[1]]);
rejectUpload(['name'=>array_fill(0,11,'a.txt'),'tmp_name'=>array_fill(0,11,'/tmp/x'),'error'=>array_fill(0,11,0),'size'=>array_fill(0,11,1)]);
$path=tempnam(sys_get_temp_dir(),'reply-upload-test-');
try{file_put_contents($path,'Synthetic file');rejectUpload(['name'=>['a.txt'],'tmp_name'=>[$path],'error'=>[0],'size'=>[14]]);}finally{unlink($path);}
echo "Reply upload boundary: optional empty input, malformed arrays, partial uploads, file count and forged local file rejected.\n";
