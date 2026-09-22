<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Audit,Database};
use App\Services\{OfferSalesPotentialEditService,OfferSalesPotentialService,OfferFormValidationException};
use DomainException;
use OutOfBoundsException;

final class OfferSalesPotentialController extends AbstractController
{
    public function edit(): string
    {
        Auth::requireLogin();
        header('Cache-Control: no-store');
        $id = (int)($_GET['id'] ?? 0);
        $service = new OfferSalesPotentialEditService();
        $error = '';
        try {
            $pdo = Database::pdo();
            $offer = $service->offer($pdo, $id);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                try {
                    $service->save($pdo, $id, $_POST);
                    Audit::log('offer.sales_potential.saved', (int)Auth::user()['id'], 'offer', (string)$id);
                    $this->redirect('/system/offers/show?id='.$id.'&sales_potential_saved=1#offer-sales-potential', 303);
                } catch (OfferFormValidationException) {
                    http_response_code(422);
                    $error = 'Bitte einen gültigen Umsatz, Zeitraum und eine gültige Abschlusswahrscheinlichkeit eingeben.';
                }
            }
            $offerSalesPotential = OfferSalesPotentialService::formData($pdo, $offer);
            return $this->render('offers/sales-potential-edit', compact('offer','offerSalesPotential','error'));
        } catch (DomainException $e) {
            http_response_code(403); return \e($e->getMessage());
        } catch (OutOfBoundsException $e) {
            http_response_code(404); return \e($e->getMessage());
        } catch (OfferFormValidationException) {
            http_response_code(503); return 'Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.';
        }
    }
}
