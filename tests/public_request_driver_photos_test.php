<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Services\{PublicRequestDriverPhotoService as Photos, PublicRequestFormatter as Formatter, PublicRequestMailService as Mail};
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function photoCheck(bool $value,string $message): void { if(!$value)throw new RuntimeException($message); }
photoCheck(Photos::fromUploads([])===[], 'Photos are optional');
photoCheck(Photos::fromUploads(['name'=>[''],'tmp_name'=>[''],'error'=>[UPLOAD_ERR_NO_FILE],'size'=>[0]])===[], 'Empty browser file selection');
foreach ([['name'=>'bad'],['name'=>['a.png'],'tmp_name'=>[],'error'=>[0],'size'=>[1]],['name'=>['a.png'],'tmp_name'=>['/etc/passwd'],'error'=>[0],'size'=>[1]],['name'=>['a.png'],'tmp_name'=>[''],'error'=>[UPLOAD_ERR_PARTIAL],'size'=>[1]]] as $upload) {
    try { Photos::fromUploads($upload); throw new RuntimeException('Malformed upload accepted'); } catch(DomainException) {}
}
$data=['goods_return'=>1,'driver_photo_names'=>['Fahrerinstruktion - <Tor>.png'],'package_type'=>'euro_pallet','pickup_country'=>'AT','delivery_country'=>'DE'];
photoCheck(str_contains(Formatter::summary($data),'Warenrückholung: Ja'),'Return included in stored lead summary');
$html=Mail::customerSummaryHtml($data);
photoCheck(str_contains($html,'Warenrückholung')&&str_contains($html,'Fahrerinstruktion - &lt;Tor&gt;.png'),'Both shared mail summaries retain and escape new information');
photoCheck(!str_contains(Mail::customerSummaryHtml([]),'Warenrückholung'),'Historical requests do not gain a return claim');
photoCheck(!str_contains(Formatter::summary([]),'Warenrückholung'),'Legacy lead summary unchanged');
echo "public request driver photo validation and summaries passed\n";
