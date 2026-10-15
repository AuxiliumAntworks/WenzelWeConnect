<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $viewAs=false;
        public static function requireLogin():void {}
        public static function requirePermission(string $permission):void {
            if($permission!=='offers.view')throw new \RuntimeException('Wrong global permission');
        }
        public static function isViewAsActive():bool{return self::$viewAs;}
        public static function isImpersonating():bool{return false;}
    }
}
namespace App\Core {
    final class Database {
        public static ?\PDO $connection=null;
        public static function pdo():\PDO {
            return self::$connection??throw new \RuntimeException('Synthetic database was not installed');
        }
        public static function optionalPdo():?\PDO {return self::$connection;}
    }
    final class ServerErrorMonitor {
        public static function capture(\Throwable $error):void {}
    }
}
namespace App\Http {
    final class OfferModuleAccess {public static function requireReady():void {}}
    final class PdfResponse {
        public static array $outputs=[];
        public static function stream(string $binary,string $filename,bool $inline=true):void {
            self::$outputs[]=[$binary,$filename,$inline];
        }
    }
}
namespace App\Tenancy {
    final class OfferReadMode {
        public static bool $active=true;
        public static function enabled():bool{return self::$active;}
    }
    final class TenantCustomerRelation {
        public static int $tenant=0;
        public function __construct(private \PDO $pdo) {}
        public static function context(\PDO $pdo):array {
            return ['actor'=>1,'tenant'=>self::$tenant];
        }
        public function row(int $tenant,int $customer):?array {
            $q=$this->pdo->prepare('SELECT * FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=?');
            $q->execute([$tenant,$customer]);return $q->fetch(\PDO::FETCH_ASSOC)?:null;
        }
        public function tiers(int $tenant,int $customer):array {
            $q=$this->pdo->prepare('SELECT days,discount_percent FROM customer_tenant_discount_tiers WHERE tenant_id=? AND customer_id=? ORDER BY sort_order');
            $q->execute([$tenant,$customer]);return $q->fetchAll(\PDO::FETCH_ASSOC);
        }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {
        protected function render(string $view,array $data=[]):string {
            return json_encode(['view'=>$view,'data'=>$data],JSON_THROW_ON_ERROR);
        }
    }
    final class OfferController {
        public static int $legacy=0;
        public function cooperationPdf():void {self::$legacy++;}
    }
}
namespace {
    require dirname(__DIR__,2).'/vendor/autoload.php';
    spl_autoload_register(static function(string $class):void {
        if(!str_starts_with($class,'App\\'))return;
        $path=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    });
    require_once dirname(__DIR__,2).'/app/Helpers/helpers.php';
    $assert=static function(bool $value,string $message):void {if(!$value)throw new \RuntimeException($message);};
    $database=(string)($argv[1]??'');$w=(int)($argv[2]??0);$g=(int)($argv[3]??0);
    $assert(preg_match('/^weconnect_offer_workflow_test_[0-9a-f]{12}$/D',$database)===1 && $w>0 && $g>0,'Invalid fixture arguments');
    $uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
    $assert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1
        && !is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid
        && trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Invalid synthetic socket runtime');
    $user=posix_getpwuid($uid)['name'];
    $pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[
        \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,
        \PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
    $assert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1,'Not the isolated MariaDB');
    \App\Core\Database::$connection=$pdo;
    $controller=new \App\Http\Controller\TenantOfferCooperationPdfController();
    $invoke=static function(array $query,int $tenant)use($controller):?string {
        $_GET=$query;\App\Tenancy\TenantCustomerRelation::$tenant=$tenant;
        http_response_code(200);
        return $controller->open();
    };
    $invoke(['id'=>'700','tenant'=>(string)$w],$w);
    $outputs=\App\Http\PdfResponse::$outputs;
    $assert(count($outputs)===1 && str_starts_with($outputs[0][0],'%PDF-')
        && $outputs[0][1]==='kooperationsvereinbarung-WKV26-00700.pdf' && $outputs[0][2]===true,
        'Wenzel HTTP PDF output changed');
    $invoke(['id'=>'700','number'=>'GKV26-00701','tenant'=>(string)$g],$g);
    $outputs=\App\Http\PdfResponse::$outputs;
    $assert(count($outputs)===2 && str_starts_with($outputs[1][0],'%PDF-')
        && $outputs[1][1]==='kooperationsvereinbarung-GKV26-00701.pdf',
        'Second tenant HTTP PDF or number precedence changed');
    $error=$invoke(['id'=>'701','tenant'=>(string)$w],$w);
    $decoded=json_decode((string)$error,true,512,JSON_THROW_ON_ERROR);
    $assert(http_response_code()===403 && $decoded['view']==='offers/tenant-cooperation-pdf-error'
        && $decoded['data']['backUrl']==='/system/offers?tenant='.$w
        && $decoded['data']['backLabel']==='Zur Angebotsliste'
        && count(\App\Http\PdfResponse::$outputs)===2,'Foreign PDF denial or list return failed');
    $error=$invoke(['tenant'=>(string)$g],$g);
    $decoded=json_decode((string)$error,true,512,JSON_THROW_ON_ERROR);
    $assert(http_response_code()===403 && $decoded['data']['backUrl']==='/system/offers'
        && count(\App\Http\PdfResponse::$outputs)===2,'Missing agreement disclosed a PDF');
    \App\Auth\Auth::$viewAs=true;
    $error=$invoke(['id'=>'701','tenant'=>(string)$g],$g);
    $assert(http_response_code()===403 && count(\App\Http\PdfResponse::$outputs)===2,'View-as opened a PDF');
    \App\Auth\Auth::$viewAs=false;
    \App\Tenancy\OfferReadMode::$active=false;
    $assert($invoke(['id'=>'700','tenant'=>(string)$w],$w)===null
        && \App\Http\Controller\OfferController::$legacy===1,'Inactive route did not preserve legacy PDF');
    echo "KV PDF HTTP/controller: Wenzel and second-tenant output, number precedence, foreign/missing/view-as denial and inactive fallback passed.\n";
}
