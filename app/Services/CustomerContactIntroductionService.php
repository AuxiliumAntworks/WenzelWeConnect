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
        Auth::requirePermission('newsletters.manage');
        $pdo = Database::pdo();
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) {
            return $this->render(['tablesUnavailable' => true]);
        }

        $contactId = (int)($_GET['id'] ?? $_POST['contact_id'] ?? 0);
        $statement = $pdo->prepare('SELECT cc.*, c.name AS customer_name, c.main_customer_number, c.city AS customer_city FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
        $statement->execute([':id' => $contactId]);
        $contact = $statement->fetch() ?: [];
        if (!$contact) {
            return $this->render(['contactNotFound' => true]);
        }

        $newsletterService=NewsletterService::forRequest($pdo);
        $scope=$newsletterService->tenantScope();$scope?->requireType('presentation');$scope?->customer((int)$contact['customer_id']);
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')$scope?->verifyForm($_POST);
        $templates=$newsletterService->campaignTemplates('presentation');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            $templateId=max(0,(int)($_POST['template_id'] ?? 0));
            try {
                if ($templateId < 1) { throw new \RuntimeException('Bitte eine Vorstellungsvorlage auswählen.'); }
                $newsletterService->companyPresentationTemplatePreset($contact,$templateId);
                redirect('/system/newsletters/campaigns/edit?preset=company_presentation&contact_id='.$contactId.'&template_id='.$templateId);
            } catch (Throwable $e) {
                return $this->render(['contact'=>$contact,'contactId'=>$contactId,'templates'=>$templates,'selectionError'=>$e->getMessage()]);
            }
        }
        return $this->render(['contact'=>$contact,'contactId'=>$contactId,'templates'=>$templates]);
    }

    /** @param array<string,mixed> $data */
    private function render(array $data): string
    {
        return (new \App\Views\ViewRenderer())->render('customer-contacts/introduction', $data);
    }
}
