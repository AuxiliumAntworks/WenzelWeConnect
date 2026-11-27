<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use App\Core\Database;
use App\Services\LiveSearchDelaySettings;
use Throwable;

/** Nutzerauftrag 26.11.2026: Einstellungsseite „Livesuche“, nur für aktive globale Sysadmins. */
final class LiveSearchSettingsController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);
            return 'Diese Einstellungen sind im Ansichtswechsel gesperrt.';
        }
        $pdo = Database::pdo();
        $actor = (int)(Auth::user()['id'] ?? 0);
        if (!SysadminAccess::allows($pdo, $actor)) {
            http_response_code(403);
            return 'Zugriff verweigert.';
        }
        $error = '';
        $value = (string)LiveSearchDelaySettings::delay($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $value = is_string($_POST['delay_ms'] ?? null) ? trim($_POST['delay_ms']) : '';
            try {
                LiveSearchDelaySettings::save($pdo, $actor, $value);
                $this->redirect('/system/settings/live-search?saved=1', 303);
            } catch (\InvalidArgumentException $e) {
                http_response_code(422);
                $error = $e->getMessage();
            } catch (\DomainException $e) {
                http_response_code(403);
                $error = $e->getMessage();
            } catch (Throwable) {
                http_response_code(500);
                $error = 'Die Einstellung konnte nicht gespeichert werden.';
            }
        }
        return $this->render('settings/live-search', [
            'value' => $value,
            'error' => $error,
            'min' => LiveSearchDelaySettings::MIN_MS,
            'max' => LiveSearchDelaySettings::MAX_MS,
            'default' => LiveSearchDelaySettings::DEFAULT_MS,
        ]);
    }
}
