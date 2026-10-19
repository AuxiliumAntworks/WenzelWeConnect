<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Session-bound administrative form; the controller must still enforce login, CSRF and own-role view. */
final class TenantOfferCustomerDocumentRightsForm
{
    public static function sign(int $actor,int $tenant,string $type,int $subject,string $expected,string $secret): array
    {
        self::validate($actor,$tenant,$type,$subject,$expected,$secret);
        return PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'scope'=>'offers',
            'type'=>'document_rights_'.$type,'subject'=>$subject,'expected'=>$expected,'catalog'=>self::catalog()],$secret);
    }

    public static function request(int $actor,string $secret,array $input): array
    {
        if (strlen($secret)<32 || !is_string($input['context']??null) || !is_string($input['signature']??null)
            || !is_array($input['decisions']??null)) throw new DomainException('Ungültiges Dokumentrechteformular.');
        $form=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        if (!in_array($form['type']??null,['document_rights_role','document_rights_user'],true)
            || ($form['scope']??null)!=='offers' || !in_array($form['catalog']??null,[self::catalog(),self::catalog(true)],true)
            || !is_int($form['tenant']??null) || !is_int($form['subject']??null)
            || !is_int($form['expires']??null) || !is_string($form['expected']??null)) {
            throw new DomainException('Falscher Dokumentrechteformularbezug.');
        }
        $keys=array_keys($input['decisions']);sort($keys);
        $catalog=array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS);
        if ($form['catalog']===self::catalog(true)) $catalog=array_values(array_diff($catalog,['documents.delivery.reconcile']));
        sort($catalog);
        if ($keys!==$catalog) throw new \InvalidArgumentException('Unvollständiges Dokumentrechteformular.');
        $type=substr($form['type'],16);
        self::validate($actor,$form['tenant'],$type,$form['subject'],$form['expected'],$secret);
        return ['tenant'=>$form['tenant'],'type'=>$type,'subject'=>$form['subject'],'expected'=>$form['expected'],'decisions'=>$input['decisions']];
    }

    private static function validate(int $actor,int $tenant,string $type,int $subject,string $expected,string $secret): void
    {
        if (min($actor,$tenant,$subject)<1 || !in_array($type,['role','user'],true)
            || !preg_match('/^[a-f0-9]{64}$/D',$expected) || strlen($secret)<32) throw new DomainException('Ungültiger Dokumentrechteformularbezug.');
    }

    private static function catalog(bool $legacy=false): string
    {
        $keys=array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS);
        if ($legacy) $keys=array_values(array_diff($keys,['documents.delivery.reconcile']));
        return hash('sha256',json_encode($keys,JSON_THROW_ON_ERROR));
    }
}
