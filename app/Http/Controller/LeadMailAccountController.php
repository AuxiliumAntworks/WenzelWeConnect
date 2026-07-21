<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Services\LeadMailAccountService;

final class LeadMailAccountController
{
    public function index(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts'); }
    public function addMailbox(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/add-mailbox'); }
    public function updateMailbox(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/update-mailbox'); }
    public function removeMailbox(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/remove-mailbox'); }
    public function setDefault(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/set-default'); }
    public function setDefaultSender(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/set-default-sender'); }
    public function disconnect(): void { (new LeadMailAccountService())->handle('/admin/leads/mail-accounts/disconnect'); }
}
