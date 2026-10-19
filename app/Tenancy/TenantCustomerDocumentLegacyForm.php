<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;

/** Unsigned pre-rollout forms are bound only to the explicitly prepared legacy tenant. */
final class TenantCustomerDocumentLegacyForm
{
    public function __construct(private readonly PDO $pdo) {}
    public function context(int $actor,int $document,array $input,array &$session): array
    {
        $c=$this->recoveryContext($actor,$document,$input);$tenant=$c['tenant'];
        if ($document>0) throw new PermissionConflict('Der Ausgangsstand dieses älteren Dokumentformulars ist nicht nachweisbar.');
        $expected=hash('sha256','new-document:'.$tenant);
        $key=$session['document_legacy_request_key']??=bin2hex(random_bytes(32));
        $payload=$input;unset($payload['_csrf'],$payload['csrf_token']);ksort($payload);
        $request=substr(hash_hmac('sha256',json_encode([$actor,$tenant,$document,$payload],JSON_THROW_ON_ERROR),$key),0,32);
        return $c+['document'=>$document,'expected'=>$expected,'request'=>$request];
    }
    /** Read/re-display context only. It deliberately grants no expected version or write request. */
    public function recoveryContext(int $actor,int $document,array $input): array
    {
        // Never downgrade a malformed/tampered new form to the compatibility path.
        if (array_key_exists('context',$input) || array_key_exists('signature',$input) || array_key_exists('decision_forms',$input)) throw new DomainException('Ungültiges Dokumentformular.');
        $q=$this->pdo->query('SELECT tenant_id FROM tenant_document_legacy_binding WHERE id=1 AND is_active=1');$tenant=(int)$q->fetchColumn();
        if (!$tenant) throw new DomainException('Altformular-Kompatibilität ist nicht vorbereitet.');
        $c=TenantCustomerRelation::documentContext($this->pdo,$tenant);
        if ($c['actor']!==$actor) throw new DomainException('Ungültiger Formularbenutzer.');
        if ($document>0) {
            (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document);
        }
        return $c;
    }
}
