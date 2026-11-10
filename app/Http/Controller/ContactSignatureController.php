<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Services\ContactSignatureAiService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class ContactSignatureController extends AbstractController
{
    public function customer(): string
    {
        \require_login();
        Auth::requirePermission('customers.edit');
        if($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit')){http_response_code(403);return \e($m);}
        return $this->extract();
    }

    public function offer(): string
    {
        \require_login();
        Auth::requirePermission('offers.edit');
        // Decisions W2/W3: in the tenant offer path the same customer right as on the customer page; central AI access.
        if(\App\Tenancy\LegacyOfferTenantGate::active()&&($m=\App\Tenancy\CustomerTenantGuard::denied('action.customers.contacts.edit'))){http_response_code(403);return \e($m);}
        return $this->extract();
    }

    private function extract(): string
    {
        \csrf_check();
        if (!is_string($_POST['text'] ?? null) || strlen($_POST['text']) > ContactSignatureAiService::MAX_TEXT_LENGTH * 4) {
            return $this->json(['ok' => false, 'error' => 'Bitte einen gültigen Signaturtext einfügen.'], 422);
        }
        // Session lock serializes requests; both entry points share this limit.
        $now = time();
        $attempts = array_values(array_filter($_SESSION['contact_signature_ai_attempts'] ?? [], static fn($at): bool => is_int($at) && $at > $now - 60));
        if (count($attempts) >= 5) {
            header('Retry-After: 60');
            return $this->json(['ok' => false, 'error' => 'Bitte kurz warten. Maximal fünf Erkennungen pro Minute sind möglich.'], 429);
        }
        $_SESSION['contact_signature_ai_attempts'] = [...$attempts, $now];
        try {
            return $this->json(['ok' => true, 'fields' => (new ContactSignatureAiService())->extract($_POST['text'])]);
        } catch (InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], in_array($e->getCode(), [422, 429, 502, 503], true) ? $e->getCode() : 502);
        } catch (Throwable) {
            return $this->json(['ok' => false, 'error' => 'Die Erkennung ist derzeit nicht verfügbar. Bitte lokal auslesen oder manuell eintragen.'], 502);
        }
    }

    private function json(array $data, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
