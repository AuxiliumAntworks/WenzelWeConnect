<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerSourceLinks;
use PDO;
use Throwable;

/**
 * „Zuordnen“ einer Systemadresse zu einer vorhandenen Adresse des Unternehmens (Adresspool Paket 3, P3-3, Designfreigabe 23.11.2026).
 * Gleiche Berechtigung und Mandantenprüfung wie die Adressbearbeitung; nur Verknüpfung, keine Änderung der Adresse.
 */
final class CustomerSourceController extends AbstractController
{
    public function assign(): string
    {
        if ($m = \App\Tenancy\CustomerTenantGuard::denied('action.customers.addresses.edit')) { http_response_code(403); return \e($m); }
        \require_login();
        Auth::requirePermission('customers.edit');
        $pdo = Database::pdo();
        $links = new CustomerSourceLinks($pdo);
        $customerId = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
        $poolId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $actor = (int)\current_user_id();
        $tenants = $links->ready() ? $links->visibleTenants($actor) : [];
        $pool = $links->address($poolId, $customerId, $tenants);
        $back = '/system/customers/show?id='.$customerId.'#customer-tab-addresses';
        if ($pool === null) $this->redirect('/system/customers/show?id='.$customerId.'&address_error=source_not_found#customer-tab-addresses');

        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $links->assign($poolId, $customerId, trim((string)($_POST['target'] ?? '')), $actor, $tenants);
                $this->redirect('/system/customers/show?id='.$customerId.'&saved=1#customer-tab-addresses');
            } catch (\RuntimeException $e) {
                $error = $e->getMessage();
            } catch (Throwable $e) {
                $reference = \App\Core\ServerErrorMonitor::capture($e);
                $error = 'Die Zuordnung konnte nicht gespeichert werden.'.($reference ? ' Fehlerreferenz: '.$reference : '');
            }
        }

        $customer = $pdo->prepare('SELECT id, name, street, zip, city, country_code FROM customers WHERE id = ? LIMIT 1');
        $customer->execute([$customerId]);
        $active = \App\Core\DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'is_active') ? ' AND COALESCE(is_active,1)=1' : '';
        $addresses = $pdo->prepare('SELECT id, address_type, label, name, street, zip, city, country_code FROM customer_addresses WHERE customer_id = ?'.$active.' ORDER BY address_type, label, name, city, id');
        $addresses->execute([$customerId]);
        return $this->render('customer-source/assign', [
            'customer' => $customer->fetch(PDO::FETCH_ASSOC) ?: ['id' => $customerId, 'name' => ''],
            'addresses' => $addresses->fetchAll(PDO::FETCH_ASSOC),
            'pool' => $pool,
            'current' => $pool['link_target'] === 'main' ? 'main' : ($pool['link_target'] === 'address' ? (string)(int)$pool['customer_address_id'] : ''),
            'back' => $back,
            'error' => $error,
        ]);
    }

    /** „Prüfung abgeschlossen“ (Paket 4a, P4-1/P4-6): Recht „Kunden bearbeiten“ (Route), Mandantenprüfung wie die Kundenbearbeitung. */
    public function reviewDone(): never
    {
        if ($m = \App\Tenancy\CustomerTenantGuard::denied('action.customers.edit')) { http_response_code(403); exit(\e($m)); }
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $done = (new \App\Services\CustomerSourceReview(Database::pdo()))->complete($customerId, (int)\current_user_id());
            $_SESSION['customer_source_review_flash'] = $done ? 'Prüfung abgeschlossen. Das Unternehmen kann für Angebote verwendet werden.' : 'Für dieses Unternehmen ist keine Prüfung offen.';
        } catch (Throwable $e) {
            $reference = \App\Core\ServerErrorMonitor::capture($e);
            $_SESSION['customer_source_review_flash'] = 'Die Prüfung konnte nicht gespeichert werden.'.($reference ? ' Fehlerreferenz: '.$reference : '');
        }
        $this->redirect('/system/customers/show?id='.$customerId);
    }

    /** „VIES-Adresse übernehmen“ (Paket 4b, Entscheidung 1): Recht „Kunden bearbeiten“ (Route), Mandantenprüfung wie die Kundenbearbeitung. */
    public function viesAdopt(): never
    {
        if ($m = \App\Tenancy\CustomerTenantGuard::denied('action.customers.edit')) { http_response_code(403); exit(\e($m)); }
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        $customerId = (int)($_POST['customer_id'] ?? 0);
        try {
            $done = (new \App\Services\CustomerViesAddressHint(Database::pdo()))->adopt($customerId, (int)($_POST['check_id'] ?? 0), (int)\current_user_id());
            $_SESSION['customer_source_review_flash'] = $done ? 'VIES-Adresse als Hauptadresse übernommen.' : 'Die VIES-Adresse wurde nicht übernommen, weil sich die Daten inzwischen geändert haben. Bitte den aktuellen Stand prüfen.';
        } catch (Throwable $e) {
            $reference = \App\Core\ServerErrorMonitor::capture($e);
            $_SESSION['customer_source_review_flash'] = 'Die VIES-Adresse konnte nicht übernommen werden.'.($reference ? ' Fehlerreferenz: '.$reference : '');
        }
        $this->redirect('/system/customers/show?id='.$customerId.'#customer-tab-addresses');
    }
}
