<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\LeadPdfFilenameService as Filename;
$lead=['customer_name'=>'Müller & Söhne','subject'=>'Änderung Größe für Österreich'];
$name=Filename::create($lead);
mailSame('leadbericht-Müller-Söhne-Änderung-Größe-für-Österreich.pdf',$name,'Unicode name preserved');
$header=Filename::disposition($name);
mailCheck(str_contains($header,'filename="leadbericht-Mueller-Soehne-Aenderung-Groesse-fuer-Oesterreich.pdf"'),'Portable fallback transliterates umlauts');
preg_match("/filename\\*=UTF-8''(.+)$/",$header,$match);
mailSame($name,rawurldecode($match[1]??''),'Browser receives exact UTF-8 filename');
foreach([false,true] as $combined){
 $suffix=$combined?'-mit-dokumenten.pdf':'.pdf';
 $long=Filename::create(['customer_name'=>str_repeat('ÄÖÜß',70),'subject'=>str_repeat('Größe',100)],$combined);
 mailCheck(strlen($long)<=200 && mb_check_encoding($long,'UTF-8'),'Long filename truncates at valid UTF-8 boundary');
 mailCheck(str_ends_with($long,$suffix),'Suffix retained');
 $unsafe=Filename::create(['customer_name'=>"../Firma\r\nX-Evil: yes",'subject'=>"\"/Pfad\\Datei\x00"],$combined);
 mailCheck(!preg_match('/[\r\n\x00\/\\\\"]/', $unsafe),'Control and path characters removed from generated filename');
 mailCheck(!str_contains(Filename::disposition($unsafe),"\r")&&!str_contains(Filename::disposition($unsafe),"\n"),'No header injection');
}
mailSame('leadbericht.pdf',Filename::create([]),'Empty data uses safe default');
$decomposed=Filename::create(['customer_name'=>"Mu\u{0308}ller",'subject'=>'Größe']);
mailCheck(mb_check_encoding($decomposed,'UTF-8'),'Combining umlauts remain valid');
$controller=file_get_contents(__DIR__.'/../app/Http/Controller/LeadDocumentController.php');
mailSame(2,substr_count($controller,'LeadPdfFilenameService::disposition($filename)'),'Both PDF endpoints send UTF-8 filename');
echo "Lead PDF Unicode filenames, HTTP disposition, length limits and suffix tests passed\n";
