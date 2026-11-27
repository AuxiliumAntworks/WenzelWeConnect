<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess,TenantOfferArchive};

final class TenantOfferArchiveController extends AbstractController
{
    public function index(): ?string { return $this->handle(false); }
    public function download(): ?string { return $this->handle(true); }

    private function handle(bool $download): ?string
    {
        if (!OfferReadMode::enabled()) {
            $legacy = new OfferController();
            if ($download) { $legacy->pdfArchiveDownload(); return null; }
            return $legacy->pdfArchives();
        }
        Auth::requireLogin();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) { throw new \DomainException('Im Ansichtswechsel gesperrt.'); }
            $pdo = Database::pdo();
            $c = TenantCustomerRelation::context($pdo);
            $offerId = filter_var($_GET[$download ? 'offer_id' : 'id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $archive = new TenantOfferArchive($pdo, dirname(__DIR__, 3));
            if ($download) {
                $documentId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $result = $archive->download($c['actor'], $c['tenant'], $offerId, $documentId);
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="'.$result['filename'].'"');
                header('X-Content-Type-Options: nosniff');
                header('Content-Length: '.strlen($result['binary']));
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') { echo $result['binary']; }
                return null;
            }
            $data = $archive->listing($c['actor'], $c['tenant'], $offerId);
            $canDownload = false;
            try { (new TenantOfferAccess($pdo))->offer($c['actor'],$c['tenant'],$offerId,'archives.download'); $canDownload = true; } catch (\DomainException) {}
            // Nutzerentscheidung W15 (26.11.2026): Knopf „Aktuelles PDF“ wie im bisherigen Weg, mit dem Recht „PDF öffnen“.
            $canOpenPdf = false;
            try { (new TenantOfferAccess($pdo))->offer($c['actor'],$c['tenant'],$offerId,'pdf.open'); $canOpenPdf = true; } catch (\DomainException) {}
            return $this->render('tenancy/offer-archives', $data + compact('c','canDownload','canOpenPdf'));
        } catch (\DomainException $error) { http_response_code(403); return \e($error->getMessage()); }
        catch (\RuntimeException $error) { if ($error->getCode() !== 403) { throw $error; } http_response_code(403); return \e($error->getMessage()); }
    }
}
