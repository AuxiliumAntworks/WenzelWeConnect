<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailEditorService, TenantMailTemplateStore};
use PDO;

/** Reads existing mail templates and authorizes their portal variables. Does not render or send. */
final class TenantOfferMailTemplates
{
    public function __construct(private readonly PDO $pdo) {}

    /** Server-side input for form preparation, never a substitute for send-time checks. */
    public function data(int $actor, int $tenant, int $offerId, string $mailMode): array
    {
        $action = match ($mailMode) {
            'pdf' => 'pdf.send', 'link' => 'link.send', 'internal' => 'internal.send',
            default => throw new \DomainException('Unbekannte Versandart.'),
        };
        if (!OfferReadMode::enabled() || min($actor, $tenant, $offerId) <= 0) {
            throw new \DomainException('Ungültiger Kontext für Angebots-Mailvorlagen.');
        }
        if ($this->pdo->inTransaction()) {
            throw new \LogicException('Mail template preparation requires a fresh read snapshot.');
        }
        $pdo = $this->pdo;
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        try {
            $offer = (new TenantOfferAccess($pdo))->offer($actor, $tenant, $offerId, $action);
            [$subjectTemplate, $bodyTemplate] = TenantMailTemplateStore::within($pdo, $tenant, static function () use ($pdo, $tenant, $mailMode): array {
            $subjectTemplate = $mailMode === 'internal' ? TenantMailTemplateStore::read($pdo, 'offer_mail_internal_subject','Interne Prüfung: Angebot {offer.number}', $tenant) : ($mailMode === 'link' ? TenantMailTemplateStore::read($pdo, 'offer_mail_link_subject','Ihr Angebotslink {offer.number}', $tenant) : TenantMailTemplateStore::read($pdo, 'offer_mail_default_subject','Ihr Angebot {offer.number}', $tenant));
            $bodyTemplate = $mailMode === 'internal' ? TenantMailTemplateStore::read($pdo, 'offer_mail_internal_body','Hallo,\n\nbitte das Angebot {offer.number} intern prüfen/freigeben.\n\nKunde: {customer.name}\nAngebot: {offer.title}\n\nAngebot im System: {offer.admin_url}\n\nFreundliche Grüße\n{user.name}', $tenant) : ($mailMode === 'link' ? TenantMailTemplateStore::read($pdo, 'offer_mail_link_body','{{customer_salutation_formal}},\n\nunter folgendem Link können Sie unser Angebot {offer.number} - {offer.title} im Kundenportal abrufen, herunterladen und direkt darauf rückmelden.\n\nAngebot aufrufen unter {offer.portal_url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\n{user.name}', $tenant) : TenantMailTemplateStore::read($pdo, 'offer_mail_default_body','Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFreundliche Grüße\n{user.name}', $tenant));
                return [$subjectTemplate, $bodyTemplate];
            });
            $portalVariablesRequired = self::usesPortal($subjectTemplate) || self::usesPortal($bodyTemplate);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
        // Explicit per-offer authority; no eager global variable/signature resolution.
        $portalUrl = $portalVariablesRequired
            ? TenantOfferMailPortalContext::within($pdo, $actor, $tenant, $offerId, $action,
                static fn(): ?string => TenantOfferMailPortalContext::url($pdo, $offer))
            : null;
        return compact('subjectTemplate', 'bodyTemplate', 'portalVariablesRequired', 'portalUrl');
    }

    private static function usesPortal(string $template): bool
    {
        // Inspect the same plain conversion used by the existing mail form.
        return preg_match('/\{\{?offer[._](?:portal_url|url)\}\}?/', MailEditorService::plain($template)) === 1;
    }
}
