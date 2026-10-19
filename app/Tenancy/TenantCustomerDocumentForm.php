<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;

/** Bind edit/create/upload/reconciliation to actor, tenant, workspace and the original record. */
final class TenantCustomerDocumentForm
{
    public static function sign(array $context,string $action,int $document,string $expected,string $secret,array $extra=[]): array
    {
        if (!in_array($action,['edit','upload','reconcile'],true) || $document<0 || strlen($secret)<32 || !preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new DomainException('Ungültiges Dokumentformular.');
        return PermissionFormContext::sign(['type'=>'customer_document_'.$action,'actor'=>$context['actor'],'tenant'=>$context['tenant'],'workspace'=>$context['workspace'],'document'=>$document,'expected'=>$expected,'request'=>bin2hex(random_bytes(16)),'extra'=>$extra],$secret);
    }
    public static function verify(int $actor,string $action,string $secret,array $input): array
    {
        if (!is_string($input['context']??null) || !is_string($input['signature']??null) || strlen($secret)<32) throw new DomainException('Ungültiges Dokumentformular.');
        $f=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        if (($f['type']??null)!=='customer_document_'.$action || !is_int($f['tenant']??null) || $f['tenant']<1 || !is_int($f['document']??null) || $f['document']<0 || !is_string($f['workspace']??null) || $f['workspace']==='' || !is_string($f['expected']??null) || !preg_match('/^[a-f0-9]{64}$/D',$f['expected']) || !is_string($f['request']??null) || !preg_match('/^[a-f0-9]{32}$/D',$f['request']) || !is_array($f['extra']??null)) throw new DomainException('Falscher Dokumentformularbezug.');
        if ($action==='edit' && (!is_string($input['id']??null) || $input['id']!==(string)$f['document'])) throw new DomainException('Falscher Dokumentbezug.');
        return $f;
    }
    public static function fields(?array $form): string
    {
        if (!$form) return '';
        return '<input type="hidden" name="context" value="'.\e($form['context']).'"><input type="hidden" name="signature" value="'.\e($form['signature']).'">';
    }
}
