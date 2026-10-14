<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\SysadminAccess;
use App\Tenancy\PermissionConflict;
use PDO;

final class NewsService
{
    public function __construct(private readonly PDO $pdo) {}
    public function ready(): bool
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('system_news','system_news_images','system_news_events')")->fetchColumn()===3;
    }
    public function canManage(int $actor,bool $lock=false): bool{return SysadminAccess::allows($this->pdo,$actor,$lock);}
    public function requireManager(int $actor,bool $lock=false): void {if(!$this->canManage($actor,$lock))throw new \DomainException('News dürfen ausschließlich von aktiven globalen Sysadmins gepflegt werden.');}
    public function tenants(int $actor): array
    {
        $s=$this->pdo->prepare('SELECT t.id,t.name,t.code FROM users u JOIN app_tenants t ON 1=1 WHERE u.id=? AND '.SysadminAccess::USER_SQL.' ORDER BY t.name');$s->execute([$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    /** Account, role, membership and technical release in the same statement snapshot. */
    private function readerSql(bool $admin): string
    {
        $sysadmin=$admin?SysadminAccess::USER_SQL:'0=1';
        return "u.status='active' AND ($sysadmin OR (n.status='published' AND (n.tenant_id IS NULL OR (n.tenant_id=:tenant AND EXISTS (
          SELECT 1 FROM app_tenants t JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
          JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id AND m.status='active'
          WHERE t.id=n.tenant_id AND t.access_enabled=1)))))";
    }
    public function feed(int $actor,int $tenant,int $page=1,bool $admin=true,int $perPage=5): array
    {
        $perPage=in_array($perPage,[5,10,25],true)?$perPage:5;
        $count=$this->pdo->prepare("SELECT COUNT(*) FROM system_news n JOIN users u ON u.id=:actor WHERE n.status='published' AND (n.tenant_id IS NULL OR n.tenant_id=:current) AND ".$this->readerSql($admin));$count->execute(['actor'=>$actor,'current'=>$tenant,'tenant'=>$tenant]);$total=(int)$count->fetchColumn();
        $page=max(1,min(max(1,(int)ceil($total/$perPage)),$page));$offset=($page-1)*$perPage;
        $s=$this->pdo->prepare("SELECT n.* FROM system_news n JOIN users u ON u.id=:actor WHERE n.status='published' AND (n.tenant_id IS NULL OR n.tenant_id=:current) AND ".$this->readerSql($admin).' ORDER BY n.news_at DESC,n.id DESC LIMIT '.($perPage+1).' OFFSET '.$offset);
        $s->execute(['actor'=>$actor,'current'=>$tenant,'tenant'=>$tenant]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);return ['rows'=>$this->decorate(array_slice($rows,0,$perPage)),'more'=>count($rows)>$perPage,'page'=>$page,'total'=>$total,'perPage'=>$perPage];
    }
    public function listing(int $actor,int $page=1,int $perPage=25): array
    {
        $this->requireManager($actor);$perPage=in_array($perPage,[5,10,25],true)?$perPage:25;
        $count=$this->pdo->prepare('SELECT COUNT(*) FROM system_news n JOIN users u ON u.id=? WHERE '.SysadminAccess::USER_SQL);$count->execute([$actor]);$total=(int)$count->fetchColumn();
        $page=max(1,min(max(1,(int)ceil($total/$perPage)),$page));$offset=($page-1)*$perPage;
        $s=$this->pdo->prepare('SELECT n.*,t.name AS tenant_name FROM system_news n JOIN users u ON u.id=? LEFT JOIN app_tenants t ON t.id=n.tenant_id WHERE '.SysadminAccess::USER_SQL.' ORDER BY n.news_at DESC,n.id DESC LIMIT '.($perPage+1).' OFFSET '.$offset);$s->execute([$actor]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);return ['rows'=>array_slice($rows,0,$perPage),'more'=>count($rows)>$perPage,'page'=>$page,'total'=>$total,'perPage'=>$perPage];
    }
    public function find(int $actor,int $tenant,int $id,bool $admin=true): array
    {
        $s=$this->pdo->prepare('SELECT n.*,t.name AS tenant_name FROM system_news n JOIN users u ON u.id=:actor LEFT JOIN app_tenants t ON t.id=n.tenant_id WHERE n.id=:id AND '.$this->readerSql($admin));$s->execute(['actor'=>$actor,'tenant'=>$tenant,'id'=>$id]);$row=$s->fetch(PDO::FETCH_ASSOC)?:throw new \DomainException('News nicht verfügbar.');return $this->decorate([$row])[0];
    }
    private function decorate(array $rows): array
    {
        if(!$rows)return [];$ids=array_column($rows,'id');$s=$this->pdo->prepare('SELECT id,news_id FROM system_news_images WHERE news_id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$s->execute($ids);$images=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $image)$images[(int)$image['news_id']][]=(int)$image['id'];
        foreach($rows as &$row){$row['image_ids']=$images[(int)$row['id']]??[];$row['rendered_html']=NewsContentService::render($row,$row['image_ids']);}return $rows;
    }
    public function save(int $actor,int $id,int $expected,string $request,array $data): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||$id<0||$expected<0)throw new \InvalidArgumentException('Ungültiger Formularbezug.');
        foreach(['title','body_html','news_date','news_time','status','tenant_id'] as $f)if(!is_string($data[$f]??null))throw new \InvalidArgumentException('Ungültiges News-Feld: '.$f);
        $hasLink=array_key_exists('link_url',$data);$link=$hasLink?NewsLinkService::normalize($data['link_url']):'';
        $title=trim($data['title']);$status=$data['status'];$html=$data['body_html'];
        if($title===''||mb_strlen($title)>200||!mb_check_encoding($title,'UTF-8')||!in_array($status,['draft','published','archived'],true))throw new \InvalidArgumentException('Bitte Titel (maximal 200 Zeichen) und gültigen Status angeben.');
        if(strlen($html)>1000000||!mb_check_encoding($html,'UTF-8'))throw new \InvalidArgumentException('Der News-Text ist zu groß oder ungültig.');
        $tenant=filter_var($data['tenant_id'],FILTER_VALIDATE_INT);if($tenant===false||$tenant<0)throw new \InvalidArgumentException('Ungültiger Geltungsbereich.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i',$data['news_date'].' '.$data['news_time'],new \DateTimeZone('Europe/Vienna'));
        if(!$date||$date->format('Y-m-d H:i')!==$data['news_date'].' '.$data['news_time'])throw new \InvalidArgumentException('Bitte ein gültiges Datum und eine gültige Uhrzeit angeben.');
        // Exclude transport credentials from the replay digest and all audit metadata.
        $values=array_intersect_key($data,array_flip(['title','body_html','news_date','news_time','status','tenant_id','link_url']));ksort($values);
        $payload=hash('sha256',json_encode([$id,$expected,$values],JSON_THROW_ON_ERROR));$this->pdo->beginTransaction();
        try{
            $this->requireManager($actor,true);
            $s=$this->pdo->prepare('SELECT news_id,actor_id,payload_hash FROM system_news_events WHERE request_key=? FOR UPDATE');$s->execute([$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if((int)$prior['actor_id']!==$actor||!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Dieses Formular wurde bereits anders gespeichert.');$this->pdo->commit();return (int)$prior['news_id'];}
            $old=null;if($id){$s=$this->pdo->prepare('SELECT * FROM system_news WHERE id=? FOR UPDATE');$s->execute([$id]);$old=$s->fetch(PDO::FETCH_ASSOC);if(!$old||(int)$old['revision']!==$expected)throw new PermissionConflict('Die News wurde inzwischen geändert. Ihre Eingaben bleiben erhalten; bitte den aktuellen Stand in einem zweiten Tab vergleichen.');}elseif($expected!==0)throw new PermissionConflict('Ungültige News-Version.');
            if($tenant){$s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new \InvalidArgumentException('Mandant nicht gefunden.');}
            $s=$this->pdo->prepare('SELECT id FROM system_news_images WHERE (news_id=? AND news_id IS NOT NULL) OR (news_id IS NULL AND uploaded_by=? AND draft_key=?) FOR UPDATE');$s->execute([$id,$actor,$request]);$allowed=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
            if(array_diff(NewsContentService::imageIds($html),$allowed))throw new \InvalidArgumentException('Ein Bild gehört nicht zu dieser News oder diesem Formular.');
            $body=NewsContentService::clean($html,$allowed);if(!NewsContentService::hasContent($body))throw new \InvalidArgumentException('Bitte News-Text oder ein Bild einfügen.');
            $used=NewsContentService::imageIds($body);if(count($used)>20)throw new \InvalidArgumentException('Maximal 20 Bilder je News.');
            if($id)$this->pdo->prepare('UPDATE system_news SET tenant_id=?,title=?,body_html=?,news_at=?,status=?,revision=revision+1,updated_at=NOW(6) WHERE id=?')->execute([$tenant?:null,$title,$body,$date->format('Y-m-d H:i:s'),$status,$id]);
            else{
                $s=$this->pdo->prepare('SELECT name,username FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC);$author=mb_substr(trim((string)$user['name'])?:$user['username'],0,200);
                $this->pdo->prepare('INSERT INTO system_news(tenant_id,title,body_html,author_id,author_name,news_at,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,NOW(6),NOW(6))')->execute([$tenant?:null,$title,$body,$actor,$author,$date->format('Y-m-d H:i:s'),$status]);$id=$this->insertId('system_news');
            }
            // Missing field identifies an already open old form: preserve its stored link.
            if($hasLink)$this->pdo->prepare('UPDATE system_news SET link_url=? WHERE id=?')->execute([$link!==''?$link:null,$id]);
            foreach($used as $image)$this->pdo->prepare('UPDATE system_news_images SET news_id=? WHERE id=?')->execute([$id,$image]);
            $this->audit($actor,$id,$request,$payload,$old?'news.updated':'news.created',['tenant'=>$tenant?:null,'status'=>$status,'revision'=>$expected+1,'sysadmin'=>true]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function audit(int $actor,?int $news,string $request,string $payload,string $event,array $metadata): void
    {
        $this->pdo->prepare('INSERT INTO system_news_events(news_id,actor_id,request_key,payload_hash,event_type,metadata_json,created_at) VALUES(?,?,?,?,?,?,NOW(6))')->execute([$news,$actor,$request,$payload,$event,json_encode($metadata,JSON_THROW_ON_ERROR)]);
    }
    public function insertId(string $table): int
    {
        $id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable($table):$this->pdo->lastInsertId());if(!$id)throw new \RuntimeException('Speicherung konnte nicht bestätigt werden.');return $id;
    }
}
