<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class NewsImageService
{
    public function __construct(private readonly PDO $pdo,private readonly string $root) {}
    public function upload(int $actor,string $draft,string $bytes): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$draft)||strlen($bytes)<1||strlen($bytes)>8*1024*1024)throw new \InvalidArgumentException('Erlaubt sind Bilder bis 8 MB.');
        $info=@getimagesizefromstring($bytes);$mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if(!$info||!isset($ext[$mime])||($info['mime']??'')!==$mime||$info[0]*$info[1]>40000000)throw new \InvalidArgumentException('Bitte ein gültiges PNG-, JPG- oder WebP-Bild mit maximal 40 Megapixeln einfügen.');
        $service=new NewsService($this->pdo);$path=null;$commitAttempted=false;$this->pdo->beginTransaction();
        try{
            $service->requireManager($actor,true);
            $s=$this->pdo->prepare('SELECT COUNT(*) AS amount,COALESCE(SUM(size_bytes),0) AS bytes FROM system_news_images WHERE uploaded_by=? AND draft_key=?');$s->execute([$actor,$draft]);$quota=$s->fetch(PDO::FETCH_ASSOC);
            if((int)$quota['amount']>=20||(int)$quota['bytes']+strlen($bytes)>32*1024*1024)throw new \InvalidArgumentException('Je Formular sind maximal 20 Bilder und insgesamt 32 MB möglich.');
            if(is_link($this->root)||(!is_dir($this->root)&&!mkdir($this->root,0700,true)))throw new \RuntimeException('Bildablage nicht verfügbar.');
            $name=bin2hex(random_bytes(18)).'.'.$ext[$mime];$path=$this->root.'/'.$name;
            if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,0600))throw new \RuntimeException('Bild konnte nicht gespeichert werden.');
            $hash=hash('sha256',$bytes);$this->pdo->prepare('INSERT INTO system_news_images(uploaded_by,draft_key,storage_name,mime_type,size_bytes,sha256,created_at) VALUES(?,?,?,?,?,?,NOW(6))')->execute([$actor,$draft,$name,$mime,strlen($bytes),$hash]);$id=$service->insertId('system_news_images');
            $service->audit($actor,null,bin2hex(random_bytes(16)),$hash,'news.image_uploaded',['image_id'=>$id,'size_bytes'=>strlen($bytes),'sysadmin'=>true]);$commitAttempted=true;$this->pdo->commit();return $id;
        }catch(\Throwable $e){$rolledBack=false;if($this->pdo->inTransaction()){$this->pdo->rollBack();$rolledBack=true;}if((!$commitAttempted||$rolledBack)&&$path&&is_file($path))unlink($path);throw $e;}
    }
    public function read(int $actor,int $tenant,int $id,bool $admin=true): array
    {
        $s=$this->pdo->prepare('SELECT * FROM system_news_images WHERE id=?');$s->execute([$id]);$image=$s->fetch(PDO::FETCH_ASSOC)?:throw new \DomainException('Bild nicht verfügbar.');$service=new NewsService($this->pdo);
        if($image['news_id']!==null){$news=$service->find($actor,$tenant,(int)$image['news_id'],$admin);if(!in_array($id,NewsContentService::imageIds($news['body_html']),true)&&!($admin&&$service->canManage($actor)))throw new \DomainException('Bild nicht verfügbar.');}
        elseif(!$admin||!$service->canManage($actor))throw new \DomainException('Bild nicht verfügbar.');
        if(!preg_match('/^[a-f0-9]{36}\.(png|jpg|webp)$/D',$image['storage_name']))throw new \DomainException('Bilddatei nicht verfügbar.');
        $path=$this->root.'/'.$image['storage_name'];$root=realpath($this->root);$real=realpath($path);
        if(!$root||!$real||is_link($this->root)||is_link($path)||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)||!is_file($path)||filesize($path)>8*1024*1024)throw new \DomainException('Bilddatei nicht verfügbar.');
        $bytes=file_get_contents($path);if($bytes===false||!hash_equals($image['sha256'],hash('sha256',$bytes))||!in_array($image['mime_type'],['image/png','image/jpeg','image/webp'],true))throw new \DomainException('Bilddatei nicht verfügbar.');return ['bytes'=>$bytes,'mime'=>$image['mime_type']];
    }
}
