<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferBlockContextService;
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE offers(id INTEGER PRIMARY KEY,customer_id INTEGER,offer_number TEXT)');
$pdo->exec("INSERT INTO offers VALUES(486,12,'WEL26-00642'),(658,13,NULL),(659,14,'00001')");
foreach ([486=>['customer_id'=>12,'offer_number'=>'WEL26-00642'],658=>['customer_id'=>13,'offer_number'=>''],659=>['customer_id'=>14,'offer_number'=>'00001'],0=>['customer_id'=>0,'offer_number'=>''],999=>['customer_id'=>0,'offer_number'=>'']] as $id=>$expected) {
    if (OfferBlockContextService::load($pdo,$id)!==$expected) throw new RuntimeException('Wrong offer context '.$id);
}
foreach (['WEL26-00642','', 'WEL<&>26-00642',str_repeat('Lange-Nummer-',12)] as $number) {
    putenv('TEST_OFFER_NUMBER='.$number);
    $process=proc_open([PHP_BINARY,__DIR__.'/support/intermodal_fixed_page.php','block-text'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
    if(proc_close($process)!==0 || $error!=='')throw new RuntimeException($error);
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xp=new DOMXPath($dom);
    $subtitle=$xp->evaluate('string(//header//p[contains(@class,"wc-page-header__subtitle")])');
    if($subtitle!=='Angebot '.($number!==''?$number:'ohne Angebotsnummer'))throw new RuntimeException('Official number missing or escaped incorrectly: '.$subtitle);
    if($xp->evaluate('string(//input[@name="offer_id"]/@value)')!=='486')throw new RuntimeException('Technical form reference changed');
    if($xp->query('//header//a[@data-offer-overview-back]')->length!==1)throw new RuntimeException('Header return lost');
}
putenv('TEST_OFFER_NUMBER');
echo "Offer visible number: authorized context, null/missing/leading zeros, real view, escaping, long number and technical references passed.\n";

foreach ([null,'','WEL26-00642'] as $number) {
    ob_start();App\Views\OfferReminderRenderer::table([['id'=>658,'offer_number'=>$number]]);$html=ob_get_clean();
    if(str_contains($html,'#658') || !str_contains($html,$number ?: 'Angebot ohne Angebotsnummer'))throw new RuntimeException('Reminder exposes internal ID or loses number');
}

$source=file_get_contents(__DIR__.'/../app/Views/leads/index.php');
$start=strpos($source,'<?php if ($offerId > 0): ?>');
$fragment=substr($source,$start,strpos($source,'<?php if ($showDeleted): ?>',$start)-$start);
$offerId=658;
foreach(['WEL26-00642','WEL<&>',''] as $number){
    $rows=[['offer_id'=>658,'offer_number'=>$number]];
    ob_start();eval('use App\\Admin\\Ui; ?>'.$fragment);$html=ob_get_clean();
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    if(str_contains($dom->textContent,'#658')||($number!==''&&!str_contains($dom->textContent,$number)))throw new RuntimeException('Invalid filter number');
}
