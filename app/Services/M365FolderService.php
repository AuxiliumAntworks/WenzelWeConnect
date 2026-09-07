<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class M365FolderService
{
    public static function pageValues(string $url,string $access): array {
        $values=[];$next=$url;$guard=0;
        while($next!==''&&$guard<20){
            $page=\App\Services\GraphClient::request('GET',$next,$access);
            foreach(($page['value']??[]) as $row){if(is_array($row))$values[]=$row;}
            $next=(string)($page['@odata.nextLink']??'');$guard++;
        }
        return $values;
    }

    public static function children(string $base,string $access,string $parentId,string $parentLabel,array &$seen,int $depth=0): array {
        if($parentId===''||$depth>=8||isset($seen[$parentId]))return [];
        $seen[$parentId]=true;
        $url=$base.'/mailFolders/'.rawurlencode($parentId).'/childFolders?%24top=100&%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount';
        try{$children=\App\Services\M365FolderService::pageValues($url,$access);}catch(Throwable){return [];}
        usort($children,static fn(array $a,array $b): int=>strcasecmp((string)($a['displayName']??''),(string)($b['displayName']??'')));
        $out=[];
        foreach($children as $child){
            $id=(string)($child['id']??'');$name=(string)($child['displayName']??'');
            if($id===''||$name==='')continue;
            $label=$parentLabel.' / '.$name;
            $out[]=['id'=>$id,'displayName'=>$label,'totalItemCount'=>(int)($child['totalItemCount']??0),'unreadItemCount'=>(int)($child['unreadItemCount']??0)];
            if((int)($child['childFolderCount']??0)>0)$out=array_merge($out,\App\Services\M365FolderService::children($base,$access,$id,$label,$seen,$depth+1));
        }
        return $out;
    }

    public static function cacheKey(array $mailbox): int {
        return (int)($mailbox['id']??0);
    }

    public static function invalidateCache(int $mailboxId): void {
        if($mailboxId>0 && isset($_SESSION['wemail_folder_cache'][$mailboxId]))unset($_SESSION['wemail_folder_cache'][$mailboxId]);
    }

    public static function folders(PDO $pdo,int $userId,array $mailbox,bool $forceRefresh=false): array {
        $cacheKey=\App\Services\M365FolderService::cacheKey($mailbox);
        $cacheTtl=90;
        if(!$forceRefresh && $cacheKey>0 && isset($_SESSION['wemail_folder_cache'][$cacheKey])){
            $cached=$_SESSION['wemail_folder_cache'][$cacheKey];
            if(is_array($cached) && isset($cached['data']) && is_array($cached['data']) && (time()-(int)($cached['ts']??0))<$cacheTtl){
                return $cached['data'];
            }
            unset($_SESSION['wemail_folder_cache'][$cacheKey]);
        }
        $access=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$mailbox['connection_id']);
        $base=\App\Services\M365MailboxService::graphBase($mailbox);$folders=[];$inboxGraphId='';
        $seen=[];
        try{$inbox=\App\Services\GraphClient::request('GET',$base.'/mailFolders/inbox?%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount',$access);$inboxGraphId=(string)($inbox['id']??'');$inboxLabel=(string)($inbox['displayName']??'Posteingang');$folders[]=['id'=>'inbox','displayName'=>$inboxLabel,'totalItemCount'=>(int)($inbox['totalItemCount']??0),'unreadItemCount'=>(int)($inbox['unreadItemCount']??0)];if($inboxGraphId!=='')$folders=array_merge($folders,\App\Services\M365FolderService::children($base,$access,$inboxGraphId,$inboxLabel,$seen));}catch(Throwable $ignored){$folders[]=['id'=>'inbox','displayName'=>'Posteingang','totalItemCount'=>0,'unreadItemCount'=>0];}
        $topFolders=\App\Services\M365FolderService::pageValues($base.'/mailFolders?%24top=100&%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount',$access);$other=[];
        foreach($topFolders as $f){$id=(string)($f['id']??'');if($id===''||($inboxGraphId!==''&&$id===$inboxGraphId))continue;$other[]=$f;}
        usort($other,static fn(array $a,array $b): int=>strcasecmp((string)($a['displayName']??''),(string)($b['displayName']??'')));
        foreach($other as $folder){
            $id=(string)($folder['id']??'');$name=(string)($folder['displayName']??'');
            if($id===''||$name==='')continue;
            $folders[]=['id'=>$id,'displayName'=>$name,'totalItemCount'=>(int)($folder['totalItemCount']??0),'unreadItemCount'=>(int)($folder['unreadItemCount']??0)];
            if((int)($folder['childFolderCount']??0)>0)$folders=array_merge($folders,\App\Services\M365FolderService::children($base,$access,$id,$name,$seen));
        }
        if($cacheKey>0)$_SESSION['wemail_folder_cache'][$cacheKey]=['ts'=>time(),'data'=>$folders];
        return $folders;
    }
}
