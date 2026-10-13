<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/(assets|vendor)/~',$path)){$file=realpath($root.'/public'.$path);if(!$file||!str_starts_with($file,realpath($root.'/public').'/')){http_response_code(404);exit;}$mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}
require __DIR__.'/news_fixture.php';$p=newsTestDb();$db=trim(file_get_contents($root.'/news-preview-db.txt'));if(!preg_match('/^news_preview_[a-f0-9]{12}$/D',$db))throw new RuntimeException('Invalid test database');$p->exec('USE '.$db);App\Core\Database::$db=$p;
session_name('news_isolated_test');session_start();if(isset($_GET['test_actor']))$_SESSION['test_actor']=(int)$_GET['test_actor'];App\Auth\Auth::$actor=(int)($_SESSION['test_actor']??1);
$_ENV['APP_ENV']='local';$_SERVER['HTTP_HOST']='127.0.0.1:8088';
require $root.'/app/Helpers/helpers.php';
function csrf_check():void{if(!is_string($_POST['_csrf']??null)||!hash_equals(csrf_token(),$_POST['_csrf']))throw new DomainException('CSRF ungültig.');}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['wenzel_page_header_aside_html']=App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);}
function page_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null):void{App\Admin\Layout::pageStart($title,$subtitle,App\Auth\Auth::user(),$kicker,$compact);}
function page_end():void{echo '</main>';App\Admin\Layout::htmlEnd();}
if($path==='/test-tools'){
 page_start('Isolierte Bildprüfung');echo '<button id="copy-test-image" class="wc-button">Testbild kopieren</button><button id="run-news-tests" class="wc-button">Bild-Paste prüfen</button><pre id="test-result"></pre><iframe id="test-editor" src="/system/news/edit" width="100%" height="1200"></iframe><script src="/test-browser.js"></script>';page_end();exit;
}
if($path==='/test-browser.js'){header('Content-Type: text/javascript');readfile($root.'/tests/news_browser_test.js');exit;}
if($path==='/test-image.png'){header('Content-Type: image/png');$im=imagecreatetruecolor(420,140);$bg=imagecolorallocate($im,235,243,231);imagefill($im,0,0,$bg);imagestring($im,5,20,58,'WeConnect News - Testbild',imagecolorallocate($im,30,55,40));imagepng($im);imagedestroy($im);exit;}
if($path==='/system'){
 $title='Dashboard';$scope=['mode'=>'contact','label'=>'Verkauf'];$greetingData=['now'=>new DateTimeImmutable('2026-10-12'),'scopeLabel'=>'Verkauf','greeting'=>'Guten Tag!','quoteText'=>'Persönliche Übersicht'];$ready=true;$stats=['my_offers'=>432,'open_offers'=>17,'sent_offers'=>15,'accepted_offers'=>97,'my_customers'=>69];$offers=$customers=$fuelPriceData=$usdEurRateData=$holidayRows=[];$holidaysReady=true;$isSuperadmin=false;$dataDashboard=null;$isSuperadmin=isset($_GET['test_data_dashboard']);if($isSuperadmin)$dataDashboard=['counts'=>array_fill_keys(['addresses','subaddresses','contacts','offers','price_requests','users','wenzel_contacts','revenue_records'],12345),'available'=>array_fill_keys(['addresses','subaddresses','contacts','offers','price_requests','users','wenzel_contacts','revenue_records'],true),'generated_at'=>'2026-10-12 19:30:00'];$newsData=App\Services\NewsContextService::dashboard($p,App\Auth\Auth::$actor);require $root.'/app/Views/dashboard/index.php';exit;
}
$map=['/system/news'=>'index','/system/news/edit'=>'edit','/system/news/manage'=>'manage','/system/news/show'=>'show','/system/news/save'=>'save','/system/news/image-upload'=>'upload','/system/news/image'=>'image'];
if(isset($map[$path])){echo (new App\Http\Controller\NewsController())->{$map[$path]}();exit;}
http_response_code(404);
