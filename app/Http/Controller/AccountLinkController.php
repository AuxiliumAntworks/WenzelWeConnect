<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\AccountLinkService;
use App\Auth\Auth;
use App\Core\Database;
use DomainException;

/** Verknüpfte Mandantenkonten: Start, Bestätigung auf der Zieldomain, Lösen und Wechselziel. */
final class AccountLinkController extends AbstractController
{
    private const NOTICE = 'account_link_notice';

    public function start(): string
    {
        [$service, $actor, $tenant] = $this->context();
        $targetId = (int)($_POST['tenant_id'] ?? 0);
        $targetName = '';
        foreach ($service->targets($actor, $tenant) as $row) { if ((int)$row['id'] === $targetId) { $targetName = (string)$row['name']; } }
        try {
            $url = $service->start($actor, $tenant, $targetId);
        } catch (DomainException $e) {
            $this->back('danger', $e->getMessage());
        }
        // CSP form-action 'self' verbietet die Weiterleitung eines Formulars auf eine andere Domain:
        // Zwischenseite auf der eigenen Domain, Weiterleitung per Refresh-Header bzw. Button.
        header('Cache-Control: no-store');
        header('Refresh: 1; url='.$url);
        header('Referrer-Policy: no-referrer');
        return $this->render('users/account-link-forward', ['url' => $url, 'targetName' => $targetName]);
    }

    public function confirm(): string
    {
        [$service, $actor, $tenant] = $this->context();
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $service->confirm($actor, $tenant, $token);
            } catch (DomainException $e) {
                $this->back('danger', $e->getMessage());
            }
            $this->back('success', 'Die Konten sind verknüpft. Der Wechsel steht oben in der Kopfzeile zur Verfügung.');
        }
        $pending = $service->pending($token, $tenant);
        $user = Auth::user() ?: [];
        return $this->render('users/account-link-confirm', [
            'pending' => $pending,
            'token' => $token,
            'tenant' => $tenant,
            'currentUsername' => (string)($user['username'] ?? ''),
            'sameAccount' => $pending !== null && (int)$pending['source_user_id'] === $actor,
        ]);
    }

    public function unlink(): void
    {
        [$service, $actor] = $this->context(false);
        try {
            $service->unlink($actor, (int)($_POST['user_id'] ?? 0));
        } catch (DomainException $e) {
            $this->back('danger', $e->getMessage());
        }
        $this->back('success', 'Die Verknüpfung wurde gelöst.');
    }

    /** Ziel des Wechsel-Icons: angemeldet zur Startseite, sonst Anmeldung mit vorausgewähltem Konto. */
    public function open(): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if (Auth::check()) { $this->redirect('/system/', 303); }
        AccountLinkService::rememberLoginHint($_GET, $_SESSION);
        $this->redirect('/system/login', 303);
    }

    /** Daten für den Profilabschnitt; Nachricht wird einmalig angezeigt. */
    public static function profileData(int $actor, array $server, array &$session): array
    {
        $notice = $session[self::NOTICE] ?? null;
        unset($session[self::NOTICE]);
        $data = ['available' => false, 'linked' => [], 'targets' => [], 'hostTenant' => null, 'locked' => false, 'notice' => is_array($notice) ? $notice : null];
        try {
            $service = new AccountLinkService(Database::pdo());
            if (!$service->available()) { return $data; }
            $data['available'] = true;
            $data['locked'] = Auth::isImpersonating() || Auth::isViewAsActive();
            $tenant = $service->hostTenant((string)($server['HTTP_HOST'] ?? ''));
            $data['hostTenant'] = $tenant;
            $data['linked'] = $service->linked($actor, null);
            if ($tenant !== null) { $data['targets'] = $service->targets($actor, $tenant); }
        } catch (\Throwable) {
            $data['available'] = false;
        }
        return $data;
    }

    /** @return array{0:AccountLinkService,1:int,2:array} */
    private function context(bool $requireTenant = true): array
    {
        if (Auth::isImpersonating() || Auth::isViewAsActive()) {
            http_response_code(403);
            exit('Kontoverknüpfungen sind im Ansichtswechsel gesperrt.');
        }
        $service = new AccountLinkService(Database::pdo());
        if (!$service->available()) {
            http_response_code(404);
            exit('Nicht gefunden.');
        }
        $actor = (int)(Auth::user()['id'] ?? 0);
        $tenant = $service->hostTenant((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($requireTenant && $tenant === null) {
            $this->back('danger', 'Auf dieser Domain ist keine Kontoverknüpfung möglich, weil sie keinem einzelnen Mandanten zugeordnet ist.');
        }
        return [$service, $actor, $tenant ?? []];
    }

    private function back(string $status, string $message): never
    {
        $_SESSION[self::NOTICE] = ['status' => $status, 'message' => $message];
        $this->redirect('/system/profile#account-links', 303);
    }
}
