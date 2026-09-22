<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Audit,Database};
use App\Services\TenderSalesPotentialService;
use DomainException;
use OutOfBoundsException;

final class TenderSalesPotentialController extends AbstractController
{
    public function edit(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        $id = (int)($_GET['id'] ?? 0);
        $service = new TenderSalesPotentialService();
        try {
            $pdo = Database::pdo();
            $tender = $service->tender($pdo, $id);
        } catch (DomainException $e) {
            http_response_code(403); return \e($e->getMessage());
        } catch (OutOfBoundsException $e) {
            http_response_code(404); return \e($e->getMessage());
        } catch (\RuntimeException) {
            http_response_code(503); return 'Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.';
        }
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $service->save($pdo, $id, $_POST);
                Audit::log('tender.sales_potential.saved', (int)Auth::user()['id'], 'tender', (string)$id);
                $this->redirect('/system/tenders/show?id='.$id.'&sales_potential_saved=1#tender-sales-potential', 303);
            } catch (DomainException $e) {
                http_response_code(422); $error = $e->getMessage();
            }
        }
        $tenderSalesPotential = TenderSalesPotentialService::formData($pdo, $error !== '' ? array_replace($tender, array_intersect_key($_POST, array_flip(['tender_sales_potential_present','expected_revenue','expected_revenue_period','closing_probability']))) : $tender);
        return $this->render('tenders/sales-potential-edit', compact('tender','tenderSalesPotential','error'));
    }
}
