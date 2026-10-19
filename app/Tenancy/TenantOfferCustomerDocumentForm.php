<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Integrity binding only. Login, CSRF, live write rights and durable replay checks belong to the caller. */
final class TenantOfferCustomerDocumentForm
{
    public static function sign(int $actor,int $tenant,int $offer,int $document,string $action,string $workspace,string $expected,string $secret,?string $request=null): array
    {
        self::validate($actor,$tenant,$offer,$document,$action,$workspace,$expected,$secret);
        if ($request!==null && !preg_match('/^[a-f0-9]{32}$/D',$request)) throw new DomainException('Ungültiger Dokumentauftrag.');
        return PermissionFormContext::sign(['type'=>'offer_customer_document_action','actor'=>$actor,'tenant'=>$tenant,
            'subject'=>$offer,'document'=>$document,'action'=>$action,'workspace'=>$workspace,'expected'=>$expected,
            'request'=>$request??bin2hex(random_bytes(16))],$secret);
    }

    public static function request(int $actor,int $tenant,int $offer,int $document,string $workspace,string $secret,array $input): array
    {
        foreach(['context','signature','id','document_action'] as $key) {
            if (!is_string($input[$key]??null)) throw new DomainException('Ungültiges Dokumentformular.');
        }
        $form=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        $action=$input['document_action'];
        if (($form['type']??null)!=='offer_customer_document_action' || ($form['tenant']??null)!==$tenant
            || ($form['subject']??null)!==$offer || ($form['document']??null)!==$document
            || $input['id']!==(string)$document || ($form['action']??null)!==$action) {
            throw new DomainException('Falscher Dokumentformularbezug.');
        }
        if (($form['workspace']??null)!==$workspace) throw new PermissionConflict('Arbeitsmandant gewechselt. Bitte neu öffnen.');
        if (!is_string($form['expected']??null) || !is_string($form['request']??null)
            || !preg_match('/^[a-f0-9]{32}$/D',$form['request'])) throw new DomainException('Ungültiger Dokumentstand.');
        self::validate($actor,$tenant,$offer,$document,$action,$workspace,$form['expected'],$secret);
        return ['expected'=>$form['expected'],'request'=>$form['request'],'action'=>$action];
    }

    private static function validate(int $actor,int $tenant,int $offer,int $document,string $action,string $workspace,string $expected,string $secret): void
    {
        TenantOfferCustomerDocumentActionCatalog::forFormAction($action);
        if ((min($actor,$tenant,$document)<1 || $offer<0) || $workspace==='' || strlen($workspace)>128
            || !preg_match('/^[a-f0-9]{64}$/D',$expected) || strlen($secret)<32) {
            throw new DomainException('Ungültiger Dokumentformularbezug.');
        }
    }
}
