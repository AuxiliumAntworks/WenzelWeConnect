<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

final class PublicOfferAssetService
{
    public function contactPhoto(): void
    {
        $token = (string) ($_GET['token'] ?? '');
        $contactId = (int) ($_GET['id'] ?? 0);
        $offer = wenzel_offer_by_public_token($token);
        if (!$offer || $contactId <= 0) {
            $this->notFound();
        }
        $allowed = [];
        foreach (['processor', 'sales'] as $role) {
            $contact = \App\Services\OfferContactAssignmentService::visibleContactByRole((int) $offer['id'], $role);
            if ($contact && (int) ($contact['id'] ?? 0) > 0) {
                $allowed[(int) $contact['id']] = true;
            }
        }
        if (!isset($allowed[$contactId])) {
            $this->notFound();
        }
        try {
            $statement = Database::pdo()->prepare('SELECT photo_path FROM wenzel_contacts WHERE id=:id AND is_active=1 LIMIT 1');
            $statement->execute([':id' => $contactId]);
            $relativePath = (string) ($statement->fetchColumn() ?: '');
            $projectRoot = dirname(__DIR__, 2);
            $file = realpath($projectRoot.'/'.$relativePath);
            $storageRoot = realpath($projectRoot.'/storage/contacts');
            if ($relativePath === '' || !$file || !$storageRoot || !str_starts_with($file, $storageRoot.DIRECTORY_SEPARATOR) || !is_file($file)) {
                $this->notFound();
            }
            $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'application/octet-stream',
            };
            header('Content-Type: '.$mime);
            header('Cache-Control: public, max-age=86400');
            readfile($file);
        } catch (Throwable) {
            $this->notFound();
        }
        exit;
    }

    public function download(): void
    {
        $offer = wenzel_offer_by_public_token((string) ($_GET['token'] ?? ''));
        if (!$offer) {
            http_response_code(404);
            exit('Angebot nicht gefunden oder Link nicht mehr aktiv.');
        }
        try {
            [, $filename, $pdf] = \App\Services\OfferPdfAttachmentService::create(\App\Core\Database::pdo(), \current_user_id(), (int) $offer['id']);
            try {
                wenzel_track_offer_public_pdf_access($offer, $filename, strlen($pdf));
            } catch (Throwable $trackingError) {
                error_log('Offer public PDF access tracking failed for offer '.(int) $offer['id'].': '.$trackingError->getMessage());
            }
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="'.str_replace('"', '', $filename).'"');
            header('Content-Length: '.strlen($pdf));
            echo $pdf;
        } catch (Throwable) {
            http_response_code(500);
            echo 'PDF konnte nicht erzeugt werden.';
        }
        exit;
    }

    private function notFound(): never
    {
        http_response_code(404);
        exit;
    }
}
