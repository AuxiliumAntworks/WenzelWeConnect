<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Auth\Auth;
use App\Core\Database;
use PDO;
use Throwable;

final class LeadDocumentService
{
    public function upload(): void
    {
        [$pdo, $leadId] = $this->context();
        Auth::requirePermission('customers.edit');
        csrf_check();
        $result = wenzel_lead_store_uploaded_documents($pdo, $leadId, $_FILES['documents'] ?? null, current_user_id());
        if ($result['count'] < 1 && !$result['errors']) {
            redirect('/admin/leads/show?id='.$leadId.'&document_error='.urlencode('Keine Dokumente gewählt.').'#lead-documents');
        }
        Audit::log('lead.documents.uploaded', current_user_id(), 'lead', (string) $leadId, ['count' => $result['count'], 'errors' => $result['errors']]);
        if ($result['count'] > 0) {
            wenzel_lead_notify_responsible($pdo, $leadId, current_user_id(), 'Dokumente ergänzt: '.(int) $result['count'].' Datei(en).');
        }
        $url = '/admin/leads/show?id='.$leadId.'&documents_uploaded='.(int) $result['count'];
        if ($result['errors']) {
            $url .= '&document_error='.urlencode(implode(' | ', $result['errors']));
        }
        redirect($url.'#lead-documents');
    }

    public function download(): void
    {
        [$pdo, $leadId] = $this->context();
        $documentId = (int) ($_GET['document_id'] ?? 0);
        $statement = $pdo->prepare('SELECT * FROM lead_documents WHERE id=:doc_id AND lead_id=:lead_id');
        $statement->execute([':doc_id' => $documentId, ':lead_id' => $leadId]);
        $document = $statement->fetch();
        if (!$document) {
            http_response_code(404);
            exit('Dokument nicht gefunden.');
        }
        $root = realpath(dirname(__DIR__, 2).'/storage/lead_documents');
        $relativePath = ltrim(str_replace('\\\\', '/', (string) $document['storage_path']), '/');
        $file = $root !== false ? realpath($root.'/'.$relativePath) : false;
        if ($root === false || $file === false || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file) || !is_readable($file)) {
            http_response_code(404);
            exit('Datei nicht gefunden.');
        }
        $size = filesize($file);
        if ($size === false) {
            http_response_code(404);
            exit('Dateigröße konnte nicht ermittelt werden.');
        }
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
        $statement = $pdo->prepare('SELECT * FROM lead_documents WHERE id=:doc_id AND lead_id=:lead_id');
        $statement->execute([':doc_id' => $documentId, ':lead_id' => $leadId]);
        $document = $statement->fetch();
        if ($document) {
            $file = wenzel_lead_storage_root().'/'.ltrim((string) $document['storage_path'], '/');
            if (is_file($file)) {
                @unlink($file);
            }
            $pdo->prepare('DELETE FROM lead_documents WHERE id=:doc_id AND lead_id=:lead_id')->execute([':doc_id' => $documentId, ':lead_id' => $leadId]);
            Audit::log('lead.document.deleted', current_user_id(), 'lead', (string) $leadId, ['document_id' => $documentId, 'name' => $document['original_name']]);
            wenzel_lead_notify_responsible($pdo, $leadId, current_user_id(), 'Dokument gelöscht: '.(string) $document['original_name']);
        }
        redirect('/admin/leads/show?id='.$leadId.'&document_deleted=1#lead-documents');
    }

    public function pdf(): void
    {
        [$pdo, $leadId] = $this->context();
        [$filename, $binary] = wenzel_lead_pdf_binary($pdo, $leadId);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="'.$filename.'"');
        header('Content-Length: '.strlen($binary));
        echo $binary;
        exit;
    }

    public function pdfWithDocuments(): void
    {
        [$pdo, $leadId] = $this->context();
        try {
            [$filename, $binary] = wenzel_lead_pdf_with_documents_binary($pdo, $leadId);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="'.$filename.'"');
            header('Content-Length: '.strlen($binary));
            header('X-Content-Type-Options: nosniff');
            echo $binary;
            exit;
        } catch (Throwable $exception) {
            $reference = 'LEADPDF-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log($reference.' '.$exception->getMessage()."\n".$exception->getTraceAsString());
            http_response_code(422);
            page_start('PDF mit Dokumenten konnte nicht erstellt werden', 'Mindestens ein gespeichertes Dokument konnte nicht verarbeitet werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>PDF-Erstellung fehlgeschlagen.</strong><br>'.e($exception->getMessage()).'<div class="w-small uk-margin-small-top">Fehlerreferenz: '.e($reference).'</div></div><p><a class="uk-button uk-button-default" href="/admin/leads/show?id='.(int) $leadId.'"><span uk-icon="arrow-left"></span> Zurück zum Lead</a></p>';
            page_end();
            exit;
        }
    }

    /** @return array{0: PDO, 1: int} */
    private function context(): array
    {
        require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        wenzel_leads_schema_ensure($pdo);
        wenzel_lead_documents_schema_ensure($pdo);
        $leadId = (int) ($_GET['id'] ?? $_POST['lead_id'] ?? 0);
        if ($leadId < 1) {
            http_response_code(400);
            exit('Lead-ID fehlt.');
        }
        wenzel_lead_full($pdo, $leadId);
        return [$pdo, $leadId];
    }
}
