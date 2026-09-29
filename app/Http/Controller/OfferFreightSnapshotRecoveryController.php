<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use App\Core\ServerErrorMonitor;
use App\Services\OfferFreightSnapshotRecoveryService;
use App\Services\OfferFreightSnapshotReviewDisplayService;
use DomainException;
use Throwable;

final class OfferFreightSnapshotRecoveryController extends AbstractController
{
    public function index(): void
    {
        \require_login();
        if (!\current_user_is_sysadmin()) {
            http_response_code(403);
            echo 'Die Prüfung historischer Angebots-Frachtstände ist nur für Sysadmins verfügbar.';
            return;
        }

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');

        $requested = (string) ($_GET['run'] ?? '') === '1';
        $offerInput = trim((string) ($_GET['offer_id'] ?? ''));
        $offerId = null;
        $report = null;
        $offerDetails = [];
        $error = '';

        if ($offerInput !== '') {
            $validated = filter_var($offerInput, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($validated === false) {
                http_response_code(422);
                $error = 'Bitte eine gültige positive Angebots-ID eingeben.';
            } else {
                $offerId = (int) $validated;
            }
        }

        if ($requested && $error === '') {
            try {
                $pdo = Database::pdo();
                $report = (new OfferFreightSnapshotRecoveryService($pdo))->run(false, $offerId);
                $offerDetails = (new OfferFreightSnapshotReviewDisplayService($pdo))->detailsForReport($report);
            } catch (DomainException $exception) {
                http_response_code(404);
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                ServerErrorMonitor::capture($exception);
                http_response_code(500);
                $error = 'Die Prüfung konnte nicht abgeschlossen werden. Der technische Fehler wurde protokolliert.';
            }
        }

        echo $this->render('system/offer-freight-snapshot-recovery', compact(
            'requested',
            'offerInput',
            'offerId',
            'report',
            'offerDetails',
            'error'
        ));
    }
}
