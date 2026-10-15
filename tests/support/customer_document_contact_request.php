<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!preg_match('/^weconnect_document_contact_test_[a-f0-9]{10}$/D',$argv[1]??''))exit(2);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function current_user_id():int{return 1;}
function csrf_check():void{if(($_POST['csrf']??'')!=='synthetic-only')throw new RuntimeException('CSRF');}
function csrf_field():string{return '';}
function selected($a,$b):string{return (string)$a===(string)$b?' selected':'';}
function page_start(...$args):void{}
function page_end():void{}
function page_back_action(...$args):void{}
function redirect(string $url):never{echo json_encode(['redirect'=>$url]);exit;}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')exit(2);
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$argv[1].';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$pdo->query('SELECT @@datadir d,@@skip_networking n')->fetch();if(realpath($s['d'])!==realpath($runtime.'/data')||(int)$s['n']!==1)exit(2);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_SESSION=['user_id'=>1];$_SERVER['REQUEST_METHOD']='POST';$_POST=json_decode($argv[3],true,512,JSON_THROW_ON_ERROR);$_GET=[];
$controller=new App\Http\Controller\CustomerDocumentController();
$method=$argv[2];if(!in_array($method,['edit','action'],true))exit(2);$controller->$method();
