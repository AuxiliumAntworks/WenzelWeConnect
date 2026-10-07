<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\{OfferContactAssignmentService, OfferContactDefaultService, OfferCompanySignatureService, OfferSignatureService, TenantMailTemplateStore, UserSignatureService};
use PDO;

/** Captures signature inputs without schema setup or automatic processor assignment. */
final class TenantOfferMailSignatures
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $actor, int $tenant, int $offerId, string $action): array
    {
        return $this->within($actor, $tenant, $offerId, $action, static fn(array $offer, array $signatures): array => $signatures);
    }

    /** Runs preparation in the same fresh read-only snapshot as its signature inputs. */
    public function within(int $actor, int $tenant, int $offerId, string $action, callable $prepare): mixed
    {
        $pdo = $this->pdo;
        return TenantOfferMailReadSnapshot::run($pdo,$actor,$tenant,$offerId,$action,function () use ($pdo,$actor,$tenant,$offerId,$action,$prepare): mixed {
            $access = new TenantOfferAccess($pdo);
            $offer = $access->offer($actor, $tenant, $offerId, $action);
            $code = $pdo->prepare('SELECT code FROM app_tenants WHERE id=?');
            $code->execute([$tenant]);
            if ($code->fetchColumn() !== 'wenzel' && !(new TenantCompanyContacts($pdo))->ready()) {
                throw new \DomainException('Mandantenbezogene Firmensignaturen sind noch nicht eingerichtet.');
            }
            // Preserve the existing read defaults and explicit non-empty overrides.
            $userValues = TenantMailTemplateStore::within($pdo, $tenant, function () use ($pdo, $actor, $offer): array {
                $values = UserSignatureService::defaults($pdo, $actor);
                if (DatabaseSchema::tableExists($pdo, 'user_signature_values')) {
                    $stmt = $pdo->prepare('SELECT field_key,value_text FROM user_signature_values WHERE user_id=?');
                    $stmt->execute([$actor]);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        if ((string)($row['value_text'] ?? '') !== '') { $values[(string)$row['field_key']] = (string)$row['value_text']; }
                    }
                }
                $values = OfferCompanySignatureService::values($pdo, $offer, $values, $_SERVER);
                return array_intersect_key($values, array_flip(['name','position','company','phone','mobile','email','website','office','extra']));
            });
            $processor = $this->contact($offerId, 'processor');
            $sales = $this->contact($offerId, 'sales') ?? $processor;
            $linkedSignatures = [];
            foreach ([$processor, $sales] as $contact) {
                $id = (int)($contact['id'] ?? 0);
                if ($id <= 0) { continue; } // The existing author fallback may be a virtual contact.
                $access->contact($tenant, $id);
                if (!array_key_exists($id, $linkedSignatures)) { $linkedSignatures[$id] = $this->linkedSignature($id); }
            }
            $signatures = ['actor_id'=>$actor,'tenant_id'=>$tenant,'offer_id'=>$offerId,
                'user_values'=>$userValues,'processor'=>$processor,'sales'=>$sales,'linked_signatures'=>$linkedSignatures,
                'user_signature'=>\App\Views\UserSignatureRenderer::plain($userValues),
                'processor_signature'=>self::plain($processor,$linkedSignatures),
                'sales_signature'=>self::plain($sales,$linkedSignatures)];
            return $prepare($offer, $signatures);
        });
    }

    private function contact(int $offer, string $role): ?array
    {
        $assigned = OfferContactAssignmentService::contactByRole($offer, $role, $this->pdo)
            ?? OfferContactAssignmentService::visibleContactByRole($offer, $role, $this->pdo);
        if ($assigned !== null) { return $assigned; }
        // Same author fallback, explicitly read on this connection; never ensureAuthorProcessor().
        return $role === 'processor' ? OfferContactDefaultService::authorContact($offer, $this->pdo) : null;
    }

    /** Existing plainForRole/displayLines formatting, over captured text only. */
    private static function plain(?array $contact, array $linked): string
    {
        if ($contact === null) { return ''; }
        $custom = trim((string)($linked[(int)($contact['id'] ?? 0)] ?? ''));
        if ($custom === '') { $custom = trim(OfferSignatureService::userPlain(['signature_text'=>(string)($contact['signature_text'] ?? '')])); }
        $lines = [];
        if ($custom !== '') {
            foreach (preg_split('/\R/u', $custom) ?: [] as $line) {
                $line = \App\Views\OfferContactRenderer::normalizeDisplayLine((string)$line);
                if ($line === '' || (!$lines && preg_match('/^Mit\s+freundlichen\s+Gr(?:ü|ue)ßen\s*,?$/iu', $line))) { continue; }
                $lines[] = $line;
            }
        }
        if (!$lines) { $lines = \App\Views\OfferContactRenderer::displayLines($contact); }
        return implode("\n", array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== '')));
    }

    private function linkedSignature(int $contact): string
    {
        if(TenantContactScope::enabled($this->pdo))return TenantContactSignature::text($this->pdo,$contact);
        foreach (['wenzel_contact_id','signature_text'] as $column) {
            if (!DatabaseSchema::hasColumn($this->pdo, 'users', $column)) { return ''; }
        }
        // Preserve the existing priority, including historical stored signature text.
        $stmt = $this->pdo->prepare("SELECT signature_text FROM users WHERE wenzel_contact_id=?
            AND signature_text IS NOT NULL AND TRIM(signature_text)<>''
            ORDER BY FIELD(status,'active','invited','locked','disabled'), name LIMIT 1");
        $stmt->execute([$contact]);
        return OfferSignatureService::userPlain(['signature_text'=>(string)($stmt->fetchColumn() ?: '')]);
    }
}
