<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Binding for the existing customer PDF/link mail form. HTTP login, CSRF and context checks remain the controller's responsibility. */
final class TenantOfferMailForm
{
    public static function sign(int $actor,int $tenant,int $offer,string $workspace,string $expected,string $secret,string $mode='pdf'): array
    {
        return PermissionFormContext::sign(['type'=>self::type($mode),'actor'=>$actor,'tenant'=>$tenant,
            'subject'=>$offer,'action'=>TenantOfferMailMode::action($mode),'workspace'=>$workspace,'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$secret);
    }

    /** A signed PDF form never authorizes a link mail and vice versa. */
    private static function type(string $mode): string
    {
        return match($mode){'pdf'=>'offer_composed_pdf_mail','link'=>'offer_composed_link_mail',default=>throw new \DomainException('Unbekannte Versandart.')};
    }

    /** Do not silently accept older unsigned forms or reuse a pilot/plain-text request. */
    public static function request(int $actor,int $tenant,int $offer,string $workspace,string $secret,array $input,string $mode='pdf'): array
    {
        foreach(['context','signature','to_email','subject','body']as$key)if(!is_string($input[$key]??null))throw new \InvalidArgumentException('Ungültiges Versandformular.');
        $form=PermissionFormContext::verify($input['context'],$input['signature'],$secret,$actor);
        if(($form['type']??null)!==self::type($mode)||($form['tenant']??null)!==$tenant||($form['subject']??null)!==$offer||($form['action']??null)!==TenantOfferMailMode::action($mode))throw new \DomainException('Falscher Formularbezug.');
        if(($form['workspace']??null)!==$workspace)throw new PermissionConflict('Arbeitsmandant gewechselt. Bitte neu öffnen.');
        if(!is_string($form['expected']??null)||!preg_match('/^[a-f0-9]{64}$/D',$form['expected'])||!is_string($form['request']??null)||!preg_match('/^[a-f0-9]{32}$/D',$form['request']))throw new \DomainException('Ungültiger Formularstand.');
        if(isset($input['offer_id'])&&(!is_scalar($input['offer_id'])||(string)$input['offer_id']!==(string)$offer))throw new \DomainException('Falscher Angebotsbezug.');
        $mail=['to'=>$input['to_email'],'subject'=>$input['subject'],'body'=>$input['body']];
        foreach(['cc_email','bcc_email','reply_to_email','sender_mailbox_id']as$key)if(array_key_exists($key,$input))$mail[$key]=$input[$key];
        return ['expected'=>$form['expected'],'request'=>$form['request'],'input'=>$mail];
    }
}
