<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\LeadMailAccountService;
use App\Views\ViewRenderer;
use Throwable;

final class LeadMailAccountController
{
    public function index(): void
    {
        \require_login();
        Auth::requirePermission('customers.edit');
        echo (new ViewRenderer())->render('leads/mail-accounts', LeadMailAccountService::pageData(Database::pdo(), (int)\current_user_id()));
    }

    public function addMailbox(): void { $this->mutate('addMailbox', 'mailbox_added=1'); }

    public function updateMailbox(): void { $this->mutate('updateMailbox', 'mailbox_updated=1'); }

    public function removeMailbox(): void { $this->mutate('removeMailbox', ''); }

    public function setDefault(): void { $this->mutate('setDefault', 'default_saved=1'); }

    public function setDefaultSender(): void { $this->mutate('setDefaultSender', 'sender_default_saved=1'); }

    public function disconnect(): void { $this->mutate('disconnect', 'disconnected=1'); }

    private function mutate(string $operation, string $success): void
    {
        \require_login();
        Auth::requirePermission('customers.edit');
        \csrf_check();
        try {
            LeadMailAccountService::$operation(Database::pdo(), (int)\current_user_id(), $_POST);
        } catch (Throwable $error) {
            \redirect('/system/leads/mail-accounts?error='.urlencode($error->getMessage()));
        }
        \redirect('/system/leads/mail-accounts'.($success !== '' ? '?'.$success : ''));
    }
}
