<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\CustomerDocumentActionText;
use DomainException;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Existing signed forms dispatch to explicit tenant services; no unscoped fallback. */
final class TenantOfferCustomerDocumentSubmission
{
    public function __construct(private readonly PDO $pdo,private readonly ?\App\Services\MailTransport $transport=null) {}

    /** Both decision buttons retain their shared comment form without JavaScript-dependent signatures. */
    public static function input(array $input): array
    {
        $action=$input['document_action']??null;
        if (!is_string($action) || !isset(TenantOfferCustomerDocumentActionCatalog::FORM_ACTIONS[$action])) {
            throw new InvalidArgumentException('Diese Dokumentaktion ist noch nicht mandantenfähig angebunden.');
        }
        if (in_array($action,['approve','reject'],true) && array_key_exists('decision_forms',$input)) {
            if (isset($input['context']) || isset($input['signature']) || !is_array($input['decision_forms'])
                || !is_array($input['decision_forms'][$action]??null)) throw new DomainException('Ungültiges Entscheidungsformular.');
            $selected=$input['decision_forms'][$action];
            $input['context']=$selected['context']??null;$input['signature']=$selected['signature']??null;
        }
        unset($input['decision_forms']);
        return $input;
    }

    public function submit(int $actor,int $tenant,int $offer,int $document,string $workspace,string $secret,array $input,
        ?string $ip=null,?string $userAgent=null): array
    {
        $input=self::input($input);
        $form=TenantOfferCustomerDocumentForm::request($actor,$tenant,$offer,$document,$workspace,$secret,$input);
        if ($form['action']==='request_review') {
            return (new TenantOfferCustomerDocumentReview($this->pdo))->request($actor,$tenant,$offer,$document,$workspace,$secret,$input,$ip,$userAgent);
        }
        if ($form['action']==='restore_version') {
            $version=$input['version_id']??null;
            if (!is_string($version) || !preg_match('/^[1-9][0-9]*$/D',$version) || filter_var($version,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Ungültige Dokumentversion.');
            return (new TenantCustomerDocumentMutation($this->pdo))->restore($actor,$tenant,$document,$form['expected'],$form['request'],(int)$version);
        }
        if (in_array($form['action'],['send_internal','send_contact','release_and_send'],true)) {
            $data=(new TenantOfferCustomerDocumentDetail($this->pdo))->data($actor,$tenant,$offer,$document);
            $input=CustomerDocumentActionText::input($input,$data['document']);
            $released=[];$expected=$form['expected'];$action=$form['action'];
            if ($action==='release_and_send') {
                $released=(new TenantOfferCustomerDocumentActions($this->pdo))->apply($actor,$tenant,$offer,$document,$action,$expected,$form['request'],$ip,$userAgent);
                $expected=$released['delivery_expected'];$action='send_contact';
                $input['mail_message']??='Ihr Dokument steht zum sicheren Abruf bereit.';
            }
            $delivery=new TenantCustomerDocumentDelivery($this->pdo,$this->transport);
            try {$operation=$delivery->plan($actor,$tenant,$document,$action,$expected,$form['request'],$input);}
            catch (\Throwable $error) {
                if (!$released) throw $error;
                return $released+['delivery_error'=>'Das Dokument wurde extern freigegeben. Der Versand konnte nicht gestartet werden.'];
            }
            try {$statuses=$delivery->dispatch($actor,$tenant,$document,$operation);}
            catch (\Throwable) {return $released+['delivery_operation'=>$operation,'delivery_interrupted'=>true];}
            return $released+['delivery_operation'=>$operation,'delivery_statuses'=>$statuses];
        }
        $comment='';
        if (in_array($form['action'],['approve','reject'],true)) {
            if (array_key_exists('comment',$input) && !is_string($input['comment'])) throw new InvalidArgumentException('Ungültiger Dokumenttext.');
            $data=(new TenantOfferCustomerDocumentDetail($this->pdo))->data($actor,$tenant,$offer,$document);
            try {$text=CustomerDocumentActionText::input($input,$data['document']);}
            catch (RuntimeException $error) {throw new InvalidArgumentException('Ungültiger Dokumenttext.',0,$error);}
            $comment=(string)($text['comment']??'');
        }
        return (new TenantOfferCustomerDocumentActions($this->pdo))->apply($actor,$tenant,$offer,$document,$form['action'],
            $form['expected'],$form['request'],$ip,$userAgent,$comment);
    }
}
