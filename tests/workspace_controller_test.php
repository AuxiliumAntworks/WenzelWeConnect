<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static bool $viewAs=false,$impersonating=false;
  public static int $actor=7;
  public static array $grants=['customers.view'=>true,'offers.view'=>true,'tenders.view'=>true];
  public static function requireLogin():void{if(self::$actor<1)throw new \RuntimeException('Login required',403);}
  public static function user():array{return ['id'=>self::$actor];}
  public static function can(string $permission):bool{return self::$grants[$permission]??false;}
  public static function isViewAsActive():bool{return self::$viewAs;}
  public static function isImpersonating():bool{return self::$impersonating;}
 }
}
namespace App\Core {final class Database {public static function pdo():\PDO{return new class extends \PDO{public function __construct(){}};}}}
namespace App\Tenancy {
 final class OfferReadMode {public static bool $enabled=true;public static function enabled():bool{return self::$enabled;}}
 final class TenantTenderInbox {public static int $calls=0;public function __construct(\PDO $pdo){} public function attention(int $actor,int $tenant):array{self::$calls++;return ['items'=>[['type'=>'tender_request','id'=>12,'due_at'=>'2027-01-01 12:00:00','title'=>'Assigned request','url'=>'/system/tenders/requests?tenant=1&id=12&conversation=3']],'more'=>true];}}
 final class TenantCustomerRelation {public static ?array $scope=['tenant'=>1,'workspace'=>'rev'];public static function context(\PDO $pdo):?array{return self::$scope;}}}
namespace App\Services {
 final class WorkspaceEntityService {
  public const TYPES=['lead'=>'Lead','contact'=>'Kontakt','offer'=>'Angebot','tender'=>'Ausschreibung','customer'=>'Kunde'];
  public static array $denied=[],$permissions=[];
  public static int $calls=0;
  public function __construct(\PDO $pdo,array $user,?int $tenant,array $permissions){self::$permissions=$permissions;}
  public function rows(string $type,string $query='',?int $id=null,bool $today=false,?\DateTimeImmutable $now=null):array{self::$calls++;return in_array($id,self::$denied,true)?[]:[['type'=>$type,'id'=>$id??1,'due_at'=>null,'title'=>'Allowed','url'=>['lead'=>'/system/leads/show','contact'=>'/system/customers/show','customer'=>'/system/customers/show','offer'=>'/system/offers/show','tender'=>'/system/customers/show'][$type].'?id='.($id??1)]];}
 }
 final class WorkspacePinService {
  public static array $items=[];
  public function __construct(\PDO $pdo,int $user,int $tenant){}
  public function read():array{return self::$items;}
  public static function validate(mixed $items):array{if(!is_array($items))throw new \InvalidArgumentException('Invalid');return $items;}
  public static function revision(array $items):string{return hash('sha256',json_encode($items));}
  public function save(array $items,string $revision):void{self::$items=$items;}
 }
}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
 function csrf_check():void{if(($_POST['_csrf']??'')!=='token')throw new RuntimeException('CSRF denied',403);}
 function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
 function request(string $action,array $get=[],array $post=[],string $method='GET'):array{$_GET=$get+['workspace'=>'rev'];$_POST=$post;$_SERVER['REQUEST_METHOD']=$method;http_response_code(200);return json_decode((new App\Http\Controller\WorkspaceController())->$action(),true,512,JSON_THROW_ON_ERROR);}
 use App\Services\{WorkspacePinService as Pins,WorkspaceEntityService as Entities};
 use App\Auth\Auth;
 check(request('search',['q'=>'a'])['results']===[]&&Entities::$calls===0,'Short query does not scan');
 request('search',['q'=>['bad']]);check(http_response_code()===422,'Array query rejected');
 request('search',['q'=>str_repeat('a',121)]);check(http_response_code()===422,'Long query rejected');
 check(count(request('search',['q'=>'Muster'])['results'])===5,'All entity types searched');
 foreach(array_keys(Entities::TYPES) as $type){$beforeCalls=Entities::$calls;$result=request('search',['q'=>'Muster','type'=>$type]);check(array_column($result['results'],'type')===[$type]&&Entities::$calls===$beforeCalls+1,'Only selected type queried: '.$type);}
 foreach(['invalid',['contact']] as $type){$beforeCalls=Entities::$calls;request('search',['q'=>'Muster','type'=>$type]);check(http_response_code()===422&&Entities::$calls===$beforeCalls,'Invalid type rejected without queries');}
 request('search',['q'=>'Muster','workspace'=>'old']);check(http_response_code()===409,'Stale workspace rejected');
 $body=['_csrf'=>'token','items'=>'[{"type":"lead","id":1}]','revision'=>Pins::revision([])];
 check(request('pins',[],$body,'POST')['items'][0]['id']===1,'Pin save returns resolved data');
 $before=Pins::$items;
 request('pins',[],array_replace($body,['_csrf'=>'wrong']),'POST');check(http_response_code()===403&&Pins::$items===$before,'CSRF prevents mutation');
 request('pins',[],array_replace($body,['items'=>'{broken']),'POST');check(http_response_code()===422&&Pins::$items===$before,'Invalid JSON prevents mutation');
 Entities::$denied=[1];check(request('pins')['items']===[],'Revoked records disappear');
 request('pins',[],$body,'POST');check(http_response_code()===409&&Pins::$items===$before,'Unauthorized records cannot be pinned');
 $today=request('today');check(count(array_filter($today['items'],fn($item)=>$item['type']==='tender_request'))===1&&$today['more'],'Tender attention merged into agenda');
 $calls=App\Tenancy\TenantTenderInbox::$calls;Auth::$grants['tenders.view']=false;request('today');check(App\Tenancy\TenantTenderInbox::$calls===$calls,'Missing legacy tender grant bypassed');Auth::$grants['tenders.view']=true;
 App\Tenancy\OfferReadMode::$enabled=false;request('today');check(App\Tenancy\TenantTenderInbox::$calls===$calls,'Pilot hints leaked to legacy mode');App\Tenancy\OfferReadMode::$enabled=true;
 request('today',['workspace'=>'old']);check(http_response_code()===409&&App\Tenancy\TenantTenderInbox::$calls===$calls,'Stale workspace queried tender attention');
 Auth::$viewAs=true;request('search',['q'=>'Muster']);check(http_response_code()===403,'View-as denied');Auth::$viewAs=false;
 Auth::$impersonating=true;request('pins');check(http_response_code()===403,'Impersonation denied');Auth::$impersonating=false;
 Auth::$actor=0;request('pins');check(http_response_code()===403,'Anonymous denied');Auth::$actor=7;
 App\Tenancy\TenantCustomerRelation::$scope=null;Auth::$grants=[];
 request('search',['workspace'=>'legacy','q'=>'Muster']);check(Entities::$permissions===['customers.view'=>false,'offers.view'=>false,'tenders.view'=>false],'Legacy module grants passed to row resolver');

 // User decision 09.11.2026: in a further tenant only entries with a released target are queried, shown and pinnable.
 $areas=static fn(bool $customers,bool $offers,bool $tenders):array=>['customers'=>$customers,'offers'=>$offers,'tenders'=>$tenders];
 App\Tenancy\TenantCustomerRelation::$scope=['tenant'=>3,'workspace'=>'rev'];Auth::$grants=['customers.view'=>true,'offers.view'=>true,'tenders.view'=>true];Entities::$denied=[];
 App\Tenancy\TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>$areas(false,false,true)],true);
 $calls=Entities::$calls;$r=request('search',['q'=>'Muster']);
 check($r['ok']===true&&$r['results']===[]&&Entities::$calls===$calls,'Blocked areas must not be queried or shown');
 $r=request('today');check($r['ok']===true&&array_column($r['items'],'type')===['tender_request'],'Only released tender attention remains in the agenda');
 Pins::$items=[['type'=>'offer','id'=>5],['type'=>'lead','id'=>6]];$calls=Entities::$calls;
 $r=request('pins');check($r['items']===[]&&Entities::$calls===$calls,'Pins of blocked areas stay hidden without queries');
 $before=Pins::$items;request('pins',[],['_csrf'=>'token','items'=>'[{"type":"offer","id":5}]','revision'=>Pins::revision($before)],'POST');
 check(http_response_code()===409&&Pins::$items===$before,'Blocked area entries cannot be pinned');
 App\Tenancy\TenantRequestContext::reset(['tenant'=>3,'name'=>'WeCombi','legacy_owner'=>false,'areas'=>$areas(true,true,true)],true);
 $r=request('search',['q'=>'Muster']);check(array_column($r['results'],'type')===['contact','offer','tender','customer'],'Released customers/offers/tenders appear, leads stay hidden');
 check(array_column(request('pins')['items'],'type')===['offer'],'Released offer pin appears, lead pin stays hidden');
 App\Tenancy\TenantRequestContext::reset(['tenant'=>1,'name'=>'Wenzel','legacy_owner'=>true,'areas'=>$areas(false,false,false)],true);
 check(count(request('search',['q'=>'Muster'])['results'])===5,'Legacy owner keeps every entry type');
 App\Tenancy\TenantRequestContext::reset(null,false);
 echo "workspace controller tests passed\n";
}
