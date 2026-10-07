<?php
declare(strict_types=1);
namespace App\Views;
use App\Services\NewsletterService;
use App\Tenancy\NewsletterTenantScope;
final class NewsletterViewState
{
    public static function data(NewsletterService $service):array
    {
        $scope=$service->tenantScope();$types=$service->dispatchTypes();
        return ['dispatchTypes'=>$types,'presentationOnly'=>$types===['presentation'],'ownNewsletterTenant'=>$scope&&!$scope->legacy(),'newsletterFormFields'=>$scope?->formFields()??[]];
    }
    public static function fields(?array $fields=null):string
    {
        $fields??=NewsletterService::forRequest(\App\Core\Database::pdo())->tenantScope()?->formFields()??[];
        $html='';foreach($fields as $key=>$value)$html.='<input type="hidden" name="'.htmlspecialchars($key,ENT_QUOTES).'" value="'.htmlspecialchars($value,ENT_QUOTES).'">';return $html;
    }
}
