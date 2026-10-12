<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static function user():?array { $s=\App\Core\Database::pdo()->prepare("SELECT * FROM users WHERE id=? AND status='active'");$s->execute([(int)($_SESSION['user_id']??0)]);return $s->fetch()?:null; }
        public static function requireLogin():void { if(!self::user()){http_response_code(403);exit('Anmeldung erforderlich');} }
        public static function can(string $permission):bool{return true;}
    }
}
namespace {
    if(PHP_SAPI!=='cli' && (PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))){http_response_code(403);exit;}
    $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'/';
    if(PHP_SAPI==='cli-server' && (str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')))return false;
    require dirname(__DIR__,2).'/vendor/autoload.php';
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-viewsettings';
    if(is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic server required');
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $info=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
    if(realpath($info['d'])!==realpath($runtime.'/data')||(int)$info['n']!==1||$info['e']!=='OFF')throw new RuntimeException('Unsafe server');
    if(PHP_SAPI==='cli') {
        $pdo->exec('CREATE DATABASE IF NOT EXISTS weconnect_view_settings_ui');$pdo->exec('USE weconnect_view_settings_ui');
        $pdo->exec('CREATE TABLE IF NOT EXISTS users(id INT PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB');
        $pdo->exec("INSERT IGNORE INTO users VALUES(1,'active'),(2,'active'),(3,'blocked')");
        $pdo->exec(file_get_contents(dirname(__DIR__,2).'/_database/migrations/299_user_preferences.sql'));
        echo "Synthetic UI database ready\n";exit;
    }
    $pdo->exec('USE weconnect_view_settings_ui');
    (new ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    if(!is_dir($runtime.'/sessions'))mkdir($runtime.'/sessions',0700);
    session_save_path($runtime.'/sessions');session_start();$_SESSION['user_id']=(int)($_GET['actor']??$_SESSION['user_id']??1);
    $_SESSION['csrf']??=bin2hex(random_bytes(24));
    function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
    function csrf_field():string{return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
    function csrf_check():void{if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit('CSRF');}}
    function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
    function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
    function page_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null):void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
        foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css','/assets/admin/navigation-panel.css'] as $asset)echo '<link rel="stylesheet" href="'.$asset.'">';
        echo '<style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-light:#f4f5f7;--w-text:#111429}</style></head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
        $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');
        $subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
        $headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
        $start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
    }
    function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
    if($path==='/menu') {
        page_back_action('/system');page_start('Benutzermenü','Synthetische Layoutprüfung',true,'Mein Profil');
        $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');
        $start=strpos($layout,"\$userItems = [\n");$end=strpos($layout,'];',$start)+2;eval(substr($layout,$start,$end-$start));
        $name='Alexandra Beispiel mit langem Benutzernamen';$initial='AB';$isActive=static fn(string $href):bool=>$href==='/system/view-settings';
        if(isset($_GET['mobile'])) {
            echo '<a href="#w-offcanvas" uk-toggle>Benutzermenü öffnen</a><div id="w-offcanvas" uk-offcanvas="overlay:true; flip:true"><div class="uk-offcanvas-bar"><ul class="uk-nav uk-nav-default">';
            echo (new \App\Views\ViewRenderer())->render('navigation/mobile-groups',['mainItems'=>[],'groups'=>['user'=>['title'=>'Benutzermenü','icon'=>'user','active'=>true,'sections'=>[''=>$userItems],'userName'=>$name]],'isActive'=>$isActive]);
            echo '</ul></div></div>';
        } else {
            echo '<div class="wc-nav-actions">';
            $start=strpos($layout,"echo '<details class=\"w-user-menu\">';");$ending="echo '</div></details></div>';";$end=strpos($layout,$ending,$start)+strlen($ending);
            eval(str_replace('SubmenuLinkRenderer::','\\App\\Views\\SubmenuLinkRenderer::',substr($layout,$start,$end-$start)));
        }
        page_end();exit;
    }
    if($path==='/system/view-settings'){(new \App\Http\Controller\UserViewSettingsController())->index();exit;}
    \App\Http\AdminFilterMiddleware::handle($path);
    header('Content-Type: application/json');echo json_encode(['query'=>$_GET,'pagination'=>\App\Services\PaginationService::state($_GET,501),'preferences'=>\App\Services\UserViewPreferenceService::currentValues()]);
}
