<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class CustomerContactIntroductionService
{
    public function handle(): string
    {
        require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'customers') || !db_table_exists($pdo, 'customer_contacts')) {
            return $this->render(['tablesUnavailable' => true]);
        }

        $contactId = (int)($_GET['id'] ?? $_POST['contact_id'] ?? 0);
        $statement = $pdo->prepare('SELECT cc.*, c.name AS customer_name, c.main_customer_number, c.city AS customer_city FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
        $statement->execute([':id' => $contactId]);
        $contact = $statement->fetch() ?: [];
        if (!$contact) {
            return $this->render(['contactNotFound' => true]);
        }

        $sendError = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Auth::requirePermission('customers.edit');
            csrf_check();
            try {
                $result = wenzel_customer_contact_send_introduction($pdo, $contactId, (string)($_POST['subject'] ?? ''), (string)($_POST['body'] ?? ''));
                redirect('/admin/customer-contacts?introduction_sent=1&lead_id='.(int)$result['lead_id']);
            } catch (Throwable $e) {
                $sendError = $e->getMessage();
            }
        }

        $email = trim((string)($contact['email'] ?? ''));
        $defaults = wenzel_customer_contact_intro_defaults();
        $user = Auth::user() ?: [];
        $subjectValue = wenzel_customer_contact_introduction_subject(offer_setting_value('lead_introduction_subject', $defaults['subject']), $contact, $user);
        $bodyRaw = offer_setting_value('lead_introduction_body', $defaults['body']);
        $bodyValue = wenzel_mail_template_textarea_value(wenzel_editorjs_apply_template_map($bodyRaw, wenzel_customer_contact_introduction_template_map($contact, $user)));

        return $this->render(get_defined_vars());
    }

    /** @param array<string,mixed> $data */
    private function render(array $data): string
    {
        return (new \App\Views\ViewRenderer())->render('customer-contacts/introduction', $data);
    }
}
