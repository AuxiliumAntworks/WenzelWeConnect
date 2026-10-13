<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\Auth;
use App\Tenancy\{TenantWorkspace,PermissionFormContext};
use PDO;

final class NewsContextService
{
    public static function dashboard(PDO $pdo,int $actor): ?array
    {
        $service=new NewsService($pdo);if(!$service->ready())return null;
        $context=self::reader($pdo,$actor);return $service->feed($actor,$context['tenant'],1,$context['admin'])+['canManage'=>$context['admin']&&$service->canManage($actor)];
    }
    public static function reader(PDO $pdo,int $actor): array
    {
        $state=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
        return ['tenant'=>(int)($state['current']['id']??0),'admin'=>!Auth::isViewAsActive()&&!Auth::isImpersonating()];
    }
    public static function requireManagementView(): void
    {
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('News-Pflege ist im Ansichtswechsel gesperrt.');
    }
    public static function fields(int $actor,int $id,int $revision): array
    {
        $_SESSION['news_form_key']??=bin2hex(random_bytes(32));
        return PermissionFormContext::sign(['type'=>'news','actor'=>$actor,'id'=>$id,'revision'=>$revision,'request'=>bin2hex(random_bytes(16))],$_SESSION['news_form_key']);
    }
    public static function verify(int $actor,array $data): array
    {
        if(!is_string($data['context']??null)||!is_string($data['signature']??null)||!is_string($_SESSION['news_form_key']??null))throw new \DomainException('Signierter News-Bezug fehlt.');
        $context=PermissionFormContext::verify($data['context'],$data['signature'],$_SESSION['news_form_key'],$actor);
        if(($context['type']??null)!=='news'||!is_int($context['id']??null)||!is_int($context['revision']??null)||!preg_match('/^[a-f0-9]{32}$/D',(string)($context['request']??'')))throw new \DomainException('Ungültiger News-Bezug.');return $context;
    }
}
