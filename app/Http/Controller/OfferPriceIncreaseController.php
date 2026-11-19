<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferPriceIncreasePlan;
use App\Services\OfferPriceIncreaseService;
use App\Tenancy\TenantCustomerRelation;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Nutzerauftrag 11.11.2026: Preiserhöhung je Angebot – Vorschau, Übernehmen, Rückgängig (eigene Seite). */
final class OfferPriceIncreaseController extends AbstractController
{
    public function index(): string
    {
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: no-store');
        $pdo = Database::pdo();
        $offerId = (int)($_GET['id'] ?? $_POST['offer_id'] ?? 0);
        $service = new OfferPriceIncreaseService($pdo);
        if (!OfferPriceIncreaseService::ready($pdo)) {
            http_response_code(503);
            return $this->render('offers/price-increase', ['notReady' => true, 'offerId' => $offerId]);
        }
        try {
            $page = $service->offerForPage($offerId);
        } catch (DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                http_response_code(403);
                return 'Preiserhöhungen sind im Ansichtswechsel gesperrt.';
            }
            $actor = $this->actor($pdo);
            try {
                if (($_POST['action'] ?? '') === 'undo') {
                    $service->undo($offerId, (int)($_POST['run_id'] ?? 0), $actor);
                    $this->redirect('/system/offers/price-increase?id='.$offerId.'&undone=1#price-increase-history', 303);
                }
                $percents = OfferPriceIncreasePlan::percentsFromInput($_POST['percent'] ?? []);
                // Nutzerauftrag 18.11.2026: Kopie nur, wenn in der Maske gewählt (gesperrte Angebote immer mit Kopie); bei Kopie
                // danach die Preiserhöhungsseite der Kopie öffnen (16.11.2026), sonst dieses Angebot.
                $result = $service->apply($offerId, $percents, (string)($_POST['preview_token'] ?? ''), $actor, ($_POST['extend_validity'] ?? '') === '1',
                    $page['locked'] || ($_POST['copy'] ?? '') === '1');
                $this->redirect('/system/offers/price-increase?id='.$result['offer_id'].'&applied='.$result['run_id'].'#price-increase-history', 303);
            } catch (DomainException|InvalidArgumentException $error) {
                http_response_code(409);
                $page['error'] = $error->getMessage();
                $page = $service->offerForPage($offerId) + $page;
            }
        }
        $percents = [];
        $preview = null;
        $inputError = $page['error'] ?? null;
        $percentInput = is_array($_GET['percent'] ?? null) ? $_GET['percent'] : (is_array($_POST['percent'] ?? null) ? $_POST['percent'] : []);
        try {
            $percents = OfferPriceIncreasePlan::percentsFromInput($percentInput);
        } catch (InvalidArgumentException $error) {
            $inputError = $error->getMessage();
        }
        // Nutzerentscheidung 11.11.2026: Gültigkeit +1 Jahr per Häkchen, standardmäßig an.
        $formSent = array_key_exists('percent', $_GET) || array_key_exists('percent', $_POST);
        $extendValidity = $formSent ? (string)($_GET['extend_validity'] ?? $_POST['extend_validity'] ?? '') === '1' : true;
        // Nutzerentscheidung 18.11.2026: Häkchen „Vorher Kopie anlegen“ standardmäßig aus, bei gesperrten Angeboten fest gesetzt.
        $copy = $page['locked'] || (string)($_GET['copy'] ?? $_POST['copy'] ?? '') === '1';
        $state = OfferPriceIncreasePlan::load($pdo, $offerId);
        $arts = OfferPriceIncreasePlan::availableArts($state);
        if ($percents && $inputError === null) {
            $preview = $service->preview($offerId, $percents, $extendValidity);
        }
        return $this->render('offers/price-increase', [
            'offer' => $page['offer'], 'locked' => $page['locked'], 'arts' => $arts, 'percentInput' => $percentInput,
            'percents' => $percents, 'preview' => $preview, 'error' => $inputError, 'history' => $service->history($offerId),
            'extendValidity' => $extendValidity, 'copy' => $copy, 'applied' => isset($_GET['applied']), 'undone' => isset($_GET['undone']), 'offerId' => $offerId,
            'appliedCopy' => $this->appliedCopy($service->history($offerId), (int)($_GET['applied'] ?? 0)),
        ]);
    }

    /** Lauf, der diese Kopie angelegt hat (Meldung „Kopie … angelegt“), sonst false. */
    private function appliedCopy(array $history, int $runId): bool
    {
        foreach ($history as $run) {
            if ((int)$run['id'] === $runId) {
                return (int)((json_decode((string)($run['summary_json'] ?? ''), true) ?: [])['source_offer_id'] ?? 0) > 0;
            }
        }
        return false;
    }

    private function actor(\PDO $pdo): int
    {
        try {
            $context = TenantCustomerRelation::context($pdo);
            if (is_array($context) && (int)($context['actor'] ?? 0) > 0) {
                return (int)$context['actor'];
            }
        } catch (Throwable) {
        }
        return (int)(\current_user_id() ?: 0);
    }
}
