<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;

/** Pure form binding; the controller supplies current workspace and rechecks live authority/CSRF. */
final class TenantAddressMapForm
{
    public static function sign(int $actor,int $tenant,string $workspace,int $customer,int $map,string $version,string $action,string $secret): array
    {
        if(min($actor,$tenant,$customer)<1||$map<0||$workspace===''||strlen($secret)<32||!in_array($action,['save','delete'],true)
            || ($map===0?$version!=='new':!preg_match('/^[a-f0-9]{64}$/D',$version))||($action==='delete'&&$map===0))throw new DomainException('Ungültiger Kartenformularbezug.');
        return PermissionFormContext::sign(['type'=>'address_map','actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,
            'customer'=>$customer,'map'=>$map,'version'=>$version,'action'=>$action,'request'=>bin2hex(random_bytes(16))],$secret);
    }

    public static function needsReview(array $input): bool
    {
        $context=array_key_exists('context',$input);$signature=array_key_exists('signature',$input);
        if($context!==$signature)throw new DomainException('Unvollständiger Kartenformularbezug.');
        return !$context;
    }

    public static function verify(int $actor,int $tenant,string $workspace,string $action,array $input,string $secret): array
    {
        if(strlen($secret)<32||self::needsReview($input)||!is_string($input['context'])||!is_string($input['signature']))throw new DomainException('Kartenformular benötigt eine erneute Prüfung.');
        $form=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        if(($form['type']??null)!=='address_map'||($form['tenant']??null)!==$tenant||($form['workspace']??null)!==$workspace||($form['action']??null)!==$action)throw new DomainException('Kartenformular gehört zu einem anderen Arbeitskontext.');
        foreach(['customer'=>'customer_id','map'=>'map_id']as$key=>$field)if(!is_int($form[$key]??null)||!is_string($input[$field]??null)||$input[$field]!== (string)$form[$key])throw new DomainException('Kundenauswahl oder Karte wurde geändert.');
        if(!is_string($form['request']??null)||!preg_match('/^[a-f0-9]{32}$/D',$form['request'])||!is_string($form['version']??null)
            || ($form['map']===0?$form['version']!=='new':!preg_match('/^[a-f0-9]{64}$/D',$form['version'])))throw new DomainException('Kartenstand ist ungültig.');
        return $form;
    }

    /** Never executes an old unsigned form. Preserve every input, including raw tabs/line endings. */
    public static function review(array $input,int $actor,int $tenant,string $workspace,int $customer,int $map,string $currentVersion,string $secret): array
    {
        if(!self::needsReview($input))throw new DomainException('Signiertes Formular regulär prüfen.');
        return ['requires_review'=>true,'input'=>$input,'form'=>self::sign($actor,$tenant,$workspace,$customer,$map,$currentVersion,'save',$secret)];
    }
}
