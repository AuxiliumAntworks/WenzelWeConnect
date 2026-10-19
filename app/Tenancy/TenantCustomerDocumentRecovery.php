<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;

/** Read-only recovery. Only a later explicit submission of the freshly rendered form may write. */
final class TenantCustomerDocumentRecovery
{
    public const MESSAGE='Es wurde nichts gespeichert, freigegeben oder versendet. Ihre Eingaben sind erhalten. Bitte vergleichen Sie sie mit dem aktuellen Dokumentstand und bestätigen Sie die gewünschte Aktion erneut. Die neue Formularbindung schützt vor weiteren parallelen Änderungen.';
    public function __construct(private readonly PDO $pdo) {}

    public function context(int $actor,int $document,string $action,string $secret,array $input): ?array
    {
        if (!array_key_exists('context',$input) && !array_key_exists('signature',$input) && !array_key_exists('decision_forms',$input)) {
            return (new TenantCustomerDocumentLegacyForm($this->pdo))->recoveryContext($actor,$document,$input);
        }
        if (!is_string($input['context']??null) || !is_string($input['signature']??null) || strlen($secret)<32 || strlen($input['context'])>2048
            || !hash_equals(hash_hmac('sha256',$input['context'],$secret),$input['signature'])) throw new DomainException('Ungültiges Dokumentformular.');
        $f=json_decode(base64_decode($input['context'],true)?:'',true);
        if (!is_array($f) || ($f['actor']??null)!==$actor || !is_int($f['expires']??null)) throw new DomainException('Ungültiger Formularbenutzer.');
        if ($f['expires']>=time()) return null;
        // Authenticate all existing contracts while renewing only an internal validation copy.
        // This copy is never returned to a writer; the displayed page signs the current snapshot.
        $validation=array_replace($input,PermissionFormContext::sign(array_replace($f,['expires'=>time()+60]),$secret));
        if ($action==='edit') $f=TenantCustomerDocumentForm::verify($actor,'edit',$secret,$validation);
        else {
            if (!is_int($f['tenant']??null) || !is_int($f['subject']??null) || !is_int($f['document']??null) || !is_string($f['workspace']??null)) throw new DomainException('Ungültiger Dokumentbezug.');
            TenantOfferCustomerDocumentForm::request($actor,$f['tenant'],$f['subject'],$document,$f['workspace'],$secret,$validation);
        }
        if ($f['document']!==$document) throw new DomainException('Falscher Dokumentbezug.');
        return TenantCustomerRelation::documentContext($this->pdo,$f['tenant'],$f['workspace']);
    }

    public function action(array $context,int $document,string $secret,array $input): array
    {
        $action=$input['document_action'];TenantOfferCustomerDocumentActionCatalog::forFormAction($action);
        $row=(new TenantCustomerDocumentAccess($this->pdo))->document($context['actor'],$context['tenant'],$document);
        $page=(new TenantOfferCustomerDocumentPage($this->pdo))->data($context['actor'],$context['tenant'],(int)($row['offer_id']??0),$document,$context['workspace'],$secret);
        $page['documentRecoveryInput']=$input;
        $page['documentRecoveryMessage']=self::MESSAGE;
        if (!isset($page['documentActionForms'][$action])) $page['documentRecoveryMessage'].=' Diese Aktion ist im aktuellen Status oder mit Ihren aktuellen Rechten nicht verfügbar. Ihre Eingaben bleiben sichtbar; die Aktion ist gesperrt.';
        return $page;
    }
}
