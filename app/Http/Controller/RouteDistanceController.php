<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\RouteDistanceService;
use PDO;
use Throwable;

final class RouteDistanceController extends AbstractController
{
    public function show(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        $pdo = Database::pdo();
        RouteDistanceService::ensureSchema($pdo);

        return $this->render('tools/route-distance', [
            'initialRelations' => \App\Services\RouteAddressService::initialRelations($pdo, $_GET),
            'countryOptions' => \App\Services\RouteAddressService::countryOptions($pdo),
            'canSaveRoutes' => Auth::can('customers.edit'),
        ]);
    }

    public function addressSearch(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            return $this->json([
                'ok' => true,
                'items' => \App\Services\RouteAddressService::addressSearchItems(
                    Database::pdo(),
                    (string)($_GET['q'] ?? ''),
                    (int)($_GET['customer_id'] ?? 0),
                    40
                ),
            ]);
        } catch (Throwable $e) {
            error_log('Route address search endpoint failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'message' => 'Adresssuche konnte nicht geladen werden.'], 500);
        }
    }

    public function calculate(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            $vehicle = \App\Services\Toll\VehicleProfile::fromPost($_POST);
            $result = RouteDistanceService::calculate(
                Database::pdo(),
                \App\Services\RouteAddressService::postAddress($_POST, 'sender'),
                \App\Services\RouteAddressService::postAddress($_POST, 'recipient'),
                \App\Services\RouteAddressService::osrmBaseUrl(Database::pdo()),
                $vehicle['travel_date'] ?? null
            );
            if ($vehicle !== null) $result['toll_vehicle'] = $vehicle;
            return $this->json($result);
        } catch (\App\Services\Toll\VehicleProfileError $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage(), 'vehicle_errors' => $e->fields], 422);
        } catch (Throwable $e) {
            error_log('Route calculation failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function save(): string
    {
        \require_login();
        Auth::requirePermission('customers.edit');

        try {
            $vehicle = \App\Services\Toll\VehicleProfile::fromPost($_POST);
            $pdo = Database::pdo();
            $sender = \App\Services\RouteAddressService::postAddress($_POST, 'sender');
            $recipient = \App\Services\RouteAddressService::postAddress($_POST, 'recipient');
            $customerId = (int)($sender['customer_id'] ?? 0);
            $calculation = RouteDistanceService::calculate($pdo, $sender, $recipient, \App\Services\RouteAddressService::osrmBaseUrl(Database::pdo()));
            if ($vehicle !== null) $calculation['toll_vehicle'] = $vehicle;
            // Routing can take time: recheck live authority at the actual write.
            $pdo->beginTransaction();
            try {
                if (!Auth::can('customers.edit')) throw new \DomainException('Die Berechtigung zum Speichern wurde geändert.');
                $saved = RouteDistanceService::saveForCustomer($pdo, $customerId, (string)($_POST['route_name'] ?? ''), $calculation, \current_user_id());
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }

            try {
                Audit::log('customer.route.saved', \current_user_id(), 'customer_route', (string)($saved['id'] ?? 0), [
                    'customer_id' => $customerId,
                    'updated' => (bool)($saved['updated'] ?? false),
                    'distance_m' => (int)($calculation['distance_m'] ?? 0),
                ]);
            } catch (Throwable) {
            }

            return $this->json([
                'ok' => true,
                'message' => !empty($saved['updated']) ? 'Bestehende Route wurde aktualisiert.' : 'Route wurde beim Kunden gespeichert.',
                'saved' => $saved,
                'customer_id' => $customerId,
            ]);
        } catch (\App\Services\Toll\VehicleProfileError $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage(), 'vehicle_errors' => $e->fields], 422);
        } catch (\DomainException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 403);
        } catch (Throwable $e) {
            error_log('Customer route save failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function delete(): never
    {
        \require_login();
        Auth::requirePermission('customers.edit');

        $pdo = Database::pdo();
        RouteDistanceService::ensureSchema($pdo);
        $id = max(0, (int)($_POST['id'] ?? 0));
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        if ($id > 0 && $customerId > 0) {
            RouteDistanceService::deleteForCustomer($pdo, $id, $customerId);
            try {
                Audit::log('customer.route.deleted', \current_user_id(), 'customer_route', (string)$id, ['customer_id' => $customerId]);
            } catch (Throwable) {
            }
        }

        $this->redirect('/system/customers/show?id='.$customerId.'&saved=1#customer-routes');
    }

    private function json(array $payload, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
