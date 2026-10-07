<?php
declare(strict_types=1);

namespace App\Http\Controller;
use App\Services\{LeadDocumentService,LeadDocumentStorageService,LeadPdfService};

use App\Core\Audit;
use App\Auth\Auth;
use App\Core\Database;
use PDO;
use Throwable;

final class LeadDocumentController
{
    public function upload(): void
    {
        [$pdo, $leadId] = $this->context();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $result = \App\Services\LeadDocumentStorageService::upload($pdo, $leadId, $_FILES['documents'] ?? null, current_user_id());
        if ($result['count'] < 1 && !$result['errors']) {
            redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&document_error='.urlencode('Keine Dokumente gewählt.').'#lead-documents'));
        }
        Audit::log('lead.documents.uploaded', current_user_id(), 'lead', (string) $leadId, ['count' => $result['count'], 'errors' => $result['errors']]);
        if ($result['count'] > 0) {
            \App\Services\LeadResponsibleNotificationService::notify($pdo, $leadId, current_user_id(), 'Dokumente ergänzt: '.(int) $result['count'].' Datei(en).');
        }
        $url = '/system/leads/show?id='.$leadId.'&documents_uploaded='.(int) $result['count'];
        if ($result['errors']) {
            $url .= '&document_error='.urlencode(implode(' | ', $result['errors']));
        }
        redirect(\App\Tenancy\LeadRequestContext::url($url.'#lead-documents'));
    }

    public function download(): void
    {
        [$pdo, $leadId] = $this->context();
        $documentId = (int) ($_GET['document_id'] ?? 0);
        try { $document=LeadDocumentService::download($pdo,$leadId,$documentId); }
        catch(\RuntimeException $error){http_response_code(404);echo $error->getMessage();return;}
        $file=$document['absolute_path'];$size=$document['actual_size'];
        $originalName = str_replace(["\r", "\n"], '', (string) $document['original_name']);
        $asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalName) ?: 'dokument';
        $stream = fopen($file, 'rb');
        if ($stream === false) {
            http_response_code(404);
            exit('Datei konnte nicht geöffnet werden.');
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        @set_time_limit(0);
        $openInline = (string) ($_GET['disposition'] ?? '') === 'inline';
        header('Content-Type: '.($document['mime_type'] ?: 'application/octet-stream'));
        header('Content-Length: '.$size);
        header('Content-Disposition: '.($openInline ? 'inline' : 'attachment').'; filename="'.$asciiName.'"; filename*=UTF-8\'\''.rawurlencode($originalName));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        flush();
        while (!feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            flush();
        }
        fclose($stream);
        exit;
    }

    public function delete(): void
    {
        [$pdo, $leadId] = $this->context();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $documentId = (int) ($_POST['document_id'] ?? 0);
        LeadDocumentService::delete($pdo,$leadId,$documentId,current_user_id());
        redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&document_deleted=1#lead-documents'));
    }

    public function pdf(): void
    {
        [$pdo, $leadId] = $this->context();
        [$filename, $binary] = \App\Services\LeadPdfService::create($pdo, $leadId);
        header('Content-Type: application/pdf');
        header('Content-Disposition: '.\App\Services\LeadPdfFilenameService::disposition($filename));
        header('Content-Length: '.strlen($binary));
        echo $binary;
        exit;
    }

    public function pdfWithDocuments(): void
    {
        [$pdo, $leadId] = $this->context();
        try {
            [$filename, $binary] = \App\Services\LeadPdfService::withDocuments($pdo, $leadId, current_user_id());
            header('Content-Type: application/pdf');
            header('Content-Disposition: '.\App\Services\LeadPdfFilenameService::disposition($filename));
            header('Content-Length: '.strlen($binary));
            header('X-Content-Type-Options: nosniff');
            echo $binary;
            exit;
        } catch (Throwable $exception) {
            $reference = 'LEADPDF-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($reference.' '.$exception->getMessage()."\n".$exception->getTraceAsString());
            http_response_code(422);
            echo (new \App\Views\ViewRenderer())->render('leads/pdf-error',['backUrl'=>\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId,$pdo),'leadId'=>$leadId,'reference'=>$reference,'message'=>$exception->getMessage()]);
            exit;
        }
    }

    /** @return array{0: PDO, 1: int} */
    private function context(): array
    {
        require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        \App\Services\LeadSchemaService::ensure($pdo);
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }
        \App\Services\LeadDataService::find($pdo, $leadId);
        return [$pdo, $leadId];
    }
}
