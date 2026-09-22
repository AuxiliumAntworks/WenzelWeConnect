<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{CountryCatalogService, CustomerLiveSearchService, InternalTransportRequestService, LeadSchemaService, PublicRequestRepository};

final class InternalTransportRequestController extends AbstractController
{
    private function authorize(): void
    {
        \require_login();
        foreach (['customers.view','customers.edit','offers.mail'] as $permission) { Auth::requirePermission($permission); }
        header('Cache-Control: private, no-store');
    }

    public function customers(): string
    {
        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->customersResponse(), ['data'=>[]]);
    }

    private function customersResponse(): string
    {
        $this->authorize();
        $pdo = Database::pdo();
        $service = new InternalTransportRequestService();
        $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $query = is_string($_GET['q'] ?? '') ? trim($_GET['q'] ?? '') : '';
        $data = $id > 0 ? $service->customer($pdo, $id) : (new CustomerLiveSearchService())->search($pdo, mb_substr($query, 0, 150));
        if ($id > 0 && !$data) { http_response_code(404); }
        header('Content-Type: application/json; charset=utf-8');
        return json_encode(['data'=>$data], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function create(): string
    {
        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->createResponse());
    }

    private function createResponse(): string
    {
        $this->authorize();
        $pdo = Database::pdo();
        $service = new InternalTransportRequestService();
        $errors = []; $input = []; $result = null;
        $_SESSION['internal_request_forms'] ??= [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $input = $_POST;
            $token = is_string($_POST['form_token'] ?? null) ? $_POST['form_token'] : '';
            if ($token === '' || !array_key_exists($token, $_SESSION['internal_request_forms'])) {
                $errors[] = 'Das Formular ist abgelaufen. Bitte die Eingaben prüfen und erneut absenden.';
            } elseif (is_array($_SESSION['internal_request_forms'][$token])) {
                $this->redirect('/system/transport-requests/create?result='.rawurlencode($token));
            } else {
                try {
                    LeadSchemaService::ensure($pdo);
                    PublicRequestRepository::ensureSchema($pdo);
                    $result = $service->create($pdo, $input, (int)\current_user_id());
                    $_SESSION['internal_request_forms'][$token] = $result;
                    $this->redirect('/system/transport-requests/create?result='.rawurlencode($token));
                } catch (\InvalidArgumentException $error) {
                    $errors = explode("\n", $error->getMessage());
                }
            }
            http_response_code(422);
        } elseif (isset($_GET['result']) && is_string($_GET['result'])) {
            $result = $_SESSION['internal_request_forms'][$_GET['result']] ?? null;
        }
        $formToken = isset($token) && array_key_exists($token, $_SESSION['internal_request_forms']) ? $token : bin2hex(random_bytes(24));
        if (!array_key_exists($formToken, $_SESSION['internal_request_forms'])) { $_SESSION['internal_request_forms'][$formToken] = null; }
        while (count($_SESSION['internal_request_forms']) > 20) { array_shift($_SESSION['internal_request_forms']); }
        $customerId = filter_var($input['customer_id'] ?? ($_GET['customer_id'] ?? 0), FILTER_VALIDATE_INT) ?: 0;
        $customer = $service->customer($pdo, $customerId);
        return $this->render('transport-requests/create', [
            'input'=>$input, 'errors'=>$errors, 'result'=>$result, 'formToken'=>$formToken,
            'customer'=>$customer, 'recipients'=>$service->recipients($pdo), 'packages'=>$service->packages($pdo),
            'countries'=>CountryCatalogService::options($pdo, true),
        ]);
    }
}
