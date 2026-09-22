<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\CustomerTagService;
use Throwable;

final class CustomerTagController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('customer_tags.manage');
        $service = new CustomerTagService(Database::pdo());
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $id = $service->save($_POST, (int)($_SESSION['user_id'] ?? 0));
                Audit::log('customer_tag.saved', (int)($_SESSION['user_id'] ?? 0), 'customer_tag', (string)$id, ['name' => trim((string)($_POST['name'] ?? ''))]);
                $_SESSION['customer_tag_saved'] = true;
                $this->redirect('/system/settings/customer-tags');
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }
        $edit = isset($_GET['edit']) ? $service->get((int)$_GET['edit']) : null;
        $saved = !empty($_SESSION['customer_tag_saved']);
        unset($_SESSION['customer_tag_saved']);
        return $this->render('settings/customer-tags', ['tags' => $service->all(), 'edit' => $edit, 'error' => $error, 'saved' => $saved]);
    }
}
