<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\{NewsService,NewsContentService,NewsContextService,NewsImageService};
use App\Tenancy\PermissionConflict;

final class NewsController extends AbstractController
{
    public function index(): string{return $this->handle('index');}
    public function manage(): string{return $this->handle('manage');}
    public function edit(): string{return $this->handle('edit');}
    public function save(): string{return $this->handle('save');}
    public function show(): string{return $this->handle('show');}
    public function upload(): string{return $this->handle('upload');}
    public function image(): string{return $this->handle('image');}
    private function handle(string $action): string
    {
        Auth::requireLogin();header('Cache-Control: private, no-store');$json=$action==='upload';if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            $pdo=Database::pdo();$actor=(int)(Auth::user()['id']??0);$service=new NewsService($pdo);
            if(in_array($action,['manage','edit','save','upload'],true)){NewsContextService::requireManagementView();$service->requireManager($actor);}
            if(!$service->ready()){http_response_code(503);return $json?json_encode(['ok'=>false,'error'=>'News sind noch nicht eingerichtet.'],JSON_THROW_ON_ERROR):$this->render('news/unavailable');}
            if($action==='manage')return $this->render('news/manage',$service->listing($actor,self::page(),(int)($_GET['per_page']??25)));
            if($action==='edit'){
                $id=isset($_GET['id'])?self::id($_GET['id']):0;$news=$id?$service->find($actor,0,$id):['id'=>0,'revision'=>0,'title'=>'','body_html'=>'','tenant_id'=>null,'status'=>'draft','author_name'=>(string)(Auth::user()['name']??''),'news_at'=>(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format('Y-m-d H:i:s')];
                return $this->form($service,$actor,$news,NewsContextService::fields($actor,$id,(int)$news['revision']));
            }
            if($action==='save'||$action==='upload'){
                if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \InvalidArgumentException('POST erforderlich.');\csrf_check();$context=NewsContextService::verify($actor,$_POST);
                if($action==='upload'){
                    $file=$_FILES['image']??[];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||filesize($file['tmp_name'])>8*1024*1024)throw new \InvalidArgumentException('Ungültiger Bild-Upload (maximal 8 MB).');
                    $id=(new NewsImageService($pdo,self::storageRoot()))->upload($actor,$context['request'],(string)file_get_contents($file['tmp_name']));return json_encode(['ok'=>true,'id'=>$id,'url'=>'/system/news/image?id='.$id],JSON_THROW_ON_ERROR);
                }
                try{$id=$service->save($actor,$context['id'],$context['revision'],$context['request'],$_POST);}
                catch(\InvalidArgumentException|PermissionConflict $e){
                    http_response_code($e instanceof PermissionConflict?409:422);
                    $original=$context['id']?$service->find($actor,0,$context['id']):[];
                    $news=['id'=>$context['id'],'revision'=>$context['revision'],'author_name'=>(string)($original['author_name']??Auth::user()['name']??'')];
                    foreach(['title','body_html','tenant_id','status','news_date','news_time'] as $f)$news[$f]=is_string($_POST[$f]??null)?$_POST[$f]:'';
                    $news['link_url']=array_key_exists('link_url',$_POST)?(is_string($_POST['link_url'])?$_POST['link_url']:''):($original['link_url']??'');
                    return $this->form($service,$actor,$news,['context'=>$_POST['context'],'signature'=>$_POST['signature']],$e->getMessage());
                }
                $this->redirect('/system/news/edit?id='.$id.'&saved=1',303);
            }
            $context=NewsContextService::reader($pdo,$actor);
            if($action==='image'){$image=(new NewsImageService($pdo,self::storageRoot()))->read($actor,$context['tenant'],self::id($_GET['id']??null),$context['admin']);header('Content-Type: '.$image['mime']);header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($image['bytes']));return $image['bytes'];}
            $canManage=NewsContextService::canManageHere($service,$actor,$context['admin']);
            if($action==='show')return $this->render('news/show',['news'=>$service->find($actor,$context['tenant'],self::id($_GET['id']??null),$context['admin']),'canManage'=>$canManage]);
            return $this->render('news/index',$service->feed($actor,$context['tenant'],self::page(),$context['admin'],(int)($_GET['per_page']??5))+['canManage'=>$canManage]);
        }catch(\DomainException|\InvalidArgumentException $e){http_response_code($e instanceof \DomainException?403:422);return $json?json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_THROW_ON_ERROR):$this->render('news/unavailable',['error'=>$e->getMessage()]);}
    }
    private function form(NewsService $service,int $actor,array $news,array $fields,string $error=''): string {return $this->render('news/form',['news'=>$news,'fields'=>$fields,'tenants'=>$service->tenants($actor),'variables'=>NewsContentService::variables(),'error'=>$error]);}
    private static function page(): int{return max(1,(int)($_GET['page']??1));}
    private static function id(mixed $value): int{$id=filter_var($value,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige News-Kennung.');return $id;}
    private static function storageRoot(): string{return dirname(__DIR__,3).'/storage/news-images';}
}
