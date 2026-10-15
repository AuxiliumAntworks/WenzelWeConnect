<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Services\OfferFormValidationException;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferSalesPotential};
use DomainException;
use RuntimeException;

/** Prepared for the complete offer route switch; the legacy route stays active. */
final class TenantOfferSalesPotentialController extends AbstractController
{
    public function edit(): string
    {
        if (!OfferReadMode::enabled()) return (new OfferSalesPotentialController())->edit();
        Auth::requireLogin();
        header('Cache-Control: private, no-store');
        OfferModuleAccess::requireReady();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($id < 1) { http_response_code(404); return 'Angebot nicht gefunden.'; }
        $error = '';
        try {
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $service = new TenantOfferSalesPotential($pdo);
            $offer = $service->offer((int)$context['actor'], (int)$context['tenant'], $id);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                try {
                    $service->save((int)$context['actor'], (int)$context['tenant'], $id, $_POST,
                        $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
                    $this->redirect('/system/offers/show?tenant='.(int)$context['tenant']
                        .'&id='.$id.'&sales_potential_saved=1#offer-sales-potential', 303);
                } catch (OfferFormValidationException $validation) {
                    if ($validation->getMessage() === 'sales_potential_unavailable') throw $validation;
                    http_response_code(422);
                    $error = 'Bitte einen gültigen Umsatz, Zeitraum und eine gültige Abschlusswahrscheinlichkeit eingeben.';
                }
            }
            $offerSalesPotential = TenantOfferSalesPotential::formData($offer);
            return $this->render('offers/sales-potential-edit', compact('offer','offerSalesPotential','error'));
        } catch (PermissionConflict $exception) {
            http_response_code(409); return \e($exception->getMessage());
        } catch (DomainException $exception) {
            http_response_code(403); return \e($exception->getMessage());
        } catch (OfferFormValidationException) {
            http_response_code(503);
            return 'Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.';
        } catch (RuntimeException $exception) {
            if ($exception->getCode() !== 403) throw $exception;
            http_response_code(403); return \e($exception->getMessage());
        }
    }
}
