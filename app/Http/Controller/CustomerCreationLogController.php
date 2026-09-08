<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\Services\CustomerCreationLogService;

final class CustomerCreationLogController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            return 'Das Kunden-Neuanlageprotokoll ist ausschließlich für Superadmins verfügbar.';
        }
        return $this->render('customers/creation-log', (new CustomerCreationLogService())->pageData(
            Database::pdo(), (int)($_GET['page'] ?? 1)
        ));
    }
}
