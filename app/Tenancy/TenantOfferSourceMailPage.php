<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use App\Services\{GraphClient, M365ConnectionTokenService, M365MailboxService};
use DomainException;
use PDO;

/** Binds the existing inbox to one authorized offer; leaves other inbox targets untouched. */
final class TenantOfferSourceMailPage
{
    private array $context;
    private int $offer;
    private ?array $binding = null;
    private ?array $resume = null;

    public function __construct(private readonly PDO $pdo) {}

    public function prepare(array $input, array &$session): void
    {
        if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Mailzuordnung ist im Ansichtswechsel gesperrt.');
        $this->context = TenantCustomerRelation::context($this->pdo);
        $this->offer = filter_var($input['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($this->context['actor'], $this->context['tenant'], $this->offer, 'view');
        $access->offer($this->context['actor'], $this->context['tenant'], $this->offer, 'source_mail.attach');
        $key = $input['source_mail_resume'] ?? '';
        if ($key !== '') {
            $resume = is_string($key) ? ($session['tenant_source_mail_resume'][$key] ?? null) : null;
            if (!is_array($resume) || ($resume['expires'] ?? 0) < time() || $resume['actor'] !== $this->context['actor']
                || $resume['tenant'] !== $this->context['tenant'] || $resume['workspace'] !== $this->context['workspace']
                || $resume['offer_id'] !== $this->offer) throw new PermissionConflict('Bitte die Originalmail erneut auswählen.');
            $this->resume = $resume;
        }
    }

    public function bind(array $selection, array $input): void
    {
        // Automatic initial choice remains available; an explicitly chosen pair never silently falls back.
        foreach (['connection_id','mailbox_id'] as $key) {
            if ((int)($input[$key] ?? 0) > 0 && (int)$input[$key] !== (int)$selection[$key]) {
                throw new PermissionConflict('Das ausgewählte Microsoft-Konto oder Postfach ist nicht mehr verfügbar. Bitte erneut auswählen.');
            }
        }
        if ($this->resume !== null) {
            foreach (['connection_id','mailbox_id','folder_id'] as $key) {
                if ((string)$selection[$key] !== (string)$this->resume[$key]) throw new PermissionConflict('Die bisherige Mailauswahl wurde geändert.');
            }
        }
        if ($selection['mailbox']) $this->binding = $this->source($selection);
    }

    public function complete(array $selection, array $rows, string $error, array &$session): array
    {
        $forms = []; $notice = ''; $selected = '';
        if ($this->binding !== null && $error === '') {
            $this->unchanged($selection);
            if ($this->resume !== null) {
                if ((string)$selection['folder_id'] !== (string)$this->resume['folder_id']) throw new PermissionConflict('Der bisherige Mailordner ist nicht mehr verfügbar. Bitte erneut auswählen.');
                $selected = $this->resume['mail_message_id'];
                if (!in_array($selected, array_column($rows, 'id'), true)) {
                    $identity = $this->binding['identity'];
                    $token = M365ConnectionTokenService::pinned($this->pdo, $this->context['actor'], $identity['connection'], $identity['provider_tenant'], $identity['provider_user']);
                    $this->unchanged($selection);
                    $message = GraphClient::request('GET', M365MailboxService::messageUrl($this->binding['mailbox'], $selected)
                        .'?%24select='.rawurlencode('id,internetMessageId,subject,from,receivedDateTime,bodyPreview,hasAttachments,isRead'), $token);
                    if (($message['id'] ?? null) !== $selected) throw new DomainException('Die bisherige Nachricht ist nicht mehr verfügbar.');
                    array_unshift($rows, $message);
                }
                $notice = 'Diese Mailauswahl stammt aus einer bereits geöffneten Seite. Bitte die ausgewählte Nachricht prüfen und „Mail als Dokument speichern“ erneut bestätigen. Bisher wurde nichts gespeichert.';
            }
            $this->unchanged($selection);
            $secret = $session['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            foreach ($rows as $row) {
                $message = (string)($row['id'] ?? '');
                $forms[$message] = TenantOfferSourceMailForm::sign($this->context, $this->binding, $message, (string)$selection['folder_id'], $secret);
            }
        }
        return ['rows'=>$rows, 'tenantSourceMail'=>['tenant'=>$this->context['tenant'], 'forms'=>$forms,
            'notice'=>$notice, 'selected'=>$selected]];
    }

    private function source(array $selection): array
    {
        return (new TenantOfferSourceMailImport($this->pdo, dirname(__DIR__, 2)))->source(
            $this->context['actor'], $this->context['tenant'], $this->offer, (int)$selection['connection_id'], (int)$selection['mailbox_id']);
    }

    private function unchanged(array $selection): void
    {
        if ($this->source($selection)['identity'] !== $this->binding['identity']) throw new PermissionConflict('Die Mailquelle wurde während des Ladens geändert. Bitte erneut auswählen.');
        TenantCustomerRelation::context($this->pdo, $this->context['tenant'], $this->context['workspace']);
    }
}
