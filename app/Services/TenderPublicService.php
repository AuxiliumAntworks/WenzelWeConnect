<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderPublicService
{
    public static function publicDocumentToken(array $doc, int $expiresAt): string {
        $payload = (int)($doc['id'] ?? 0) . '|' . (int)($doc['tender_id'] ?? 0) . '|' . (string)($doc['storage_path'] ?? '') . '|' . $expiresAt;
        return hash_hmac('sha256', $payload, \App\Services\CustomerAccessCipher::key(\App\Core\Database::pdo()));
    }

    public static function publicDocumentDownloadLink(array $doc, int $expiresAt): string {
        return \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/tender/final-document?document_id='.(int)($doc['id'] ?? 0).'&expires='.$expiresAt.'&token='.rawurlencode(\App\Services\TenderPublicService::publicDocumentToken($doc, $expiresAt)));
    }

    public static function infoDocumentToken(array $doc, int $requestId, int $contactId, int $expiresAt): string {
        $payload='tender-info-document|'.$requestId.'|'.$contactId.'|'.(int)($doc['id'] ?? 0).'|'.(int)($doc['tender_id'] ?? 0).'|'.(string)($doc['storage_path'] ?? '').'|'.$expiresAt;
        return hash_hmac('sha256',$payload,\App\Services\CustomerAccessCipher::key(\App\Core\Database::pdo()));
    }

    public static function infoDocumentDownloadLink(array $doc, int $requestId, int $contactId, int $expiresAt): string {
        return \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/tender/info-document?request_id='.$requestId.'&contact_id='.$contactId.'&document_id='.(int)($doc['id'] ?? 0).'&expires='.$expiresAt.'&token='.rawurlencode(\App\Services\TenderPublicService::infoDocumentToken($doc,$requestId,$contactId,$expiresAt)));
    }

    public static function publicFinalDocumentsToken(int $tenderId, int $expiresAt): string {
        return hash_hmac('sha256', 'tender-final-documents|'.$tenderId.'|'.$expiresAt, \App\Services\CustomerAccessCipher::key(\App\Core\Database::pdo()));
    }

    public static function publicFinalDocumentsPageLink(int $tenderId, int $expiresAt): string {
        return \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/tender/final-documents?tender_id='.$tenderId.'&expires='.$expiresAt.'&token='.rawurlencode(\App\Services\TenderPublicService::publicFinalDocumentsToken($tenderId, $expiresAt)));
    }

    public static function publicTokenIsExpired(int $expiresAt): bool {
        return $expiresAt < time();
    }

    public static function publicFinalDocumentDownload(PDO $pdo, int $docId, int $expiresAt, string $token): void {
        $doc = \App\Services\TenderDocumentService::documentFull($pdo, $docId, 0);
        if ($expiresAt < 1 || \App\Services\TenderPublicService::publicTokenIsExpired($expiresAt) || (string)($doc['document_group'] ?? '') !== 'final' || !hash_equals(\App\Services\TenderPublicService::publicDocumentToken($doc, $expiresAt), $token)) {
            http_response_code(404);
            exit('Dokument nicht gefunden.');
        }
        $full = \App\Services\TenderDocumentService::storageRoot().'/'.ltrim((string)$doc['storage_path'],'/');
        if(!is_file($full)){
            http_response_code(404);
            exit('Datei nicht gefunden.');
        }
        header('Content-Type: '.($doc['mime_type'] ?: 'application/octet-stream'));
        header('Content-Length: '.filesize($full));
        header('Content-Disposition: attachment; filename="'.rawurlencode((string)$doc['original_name']).'"; filename*=UTF-8\'\''.rawurlencode((string)$doc['original_name']));
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }

    public static function publicInfoDocumentDownload(PDO $pdo, int $requestId, int $contactId, int $docId, int $expiresAt, string $token): void {
        if($requestId<1 || $contactId<1 || $docId<1 || $expiresAt<1 || \App\Services\TenderPublicService::publicTokenIsExpired($expiresAt)){
            http_response_code(404);
            exit('Dokument nicht gefunden oder Link abgelaufen.');
        }
        $stmt=$pdo->prepare('SELECT d.* FROM tender_documents d JOIN tender_price_request_documents rd ON rd.document_id=d.id WHERE rd.request_id=:request_id AND d.id=:document_id LIMIT 1');
        $stmt->execute([':request_id'=>$requestId,':document_id'=>$docId]);
        $doc=$stmt->fetch();
        if(!$doc || !hash_equals(\App\Services\TenderPublicService::infoDocumentToken($doc,$requestId,$contactId,$expiresAt),$token)){
            http_response_code(404);
            exit('Dokument nicht gefunden oder Link ungültig.');
        }
        $full=\App\Services\TenderDocumentService::storageRoot().'/'.ltrim((string)$doc['storage_path'],'/');
        if(!is_file($full)){
            http_response_code(404);
            exit('Datei nicht gefunden.');
        }
        $mime=trim((string)($doc['mime_type'] ?? '')) ?: 'application/octet-stream';
        $inline=in_array(strtolower($mime),['application/pdf','image/jpeg','image/png','image/gif','image/webp','text/plain'],true);
        header('Content-Type: '.$mime);
        header('Content-Length: '.filesize($full));
        header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.rawurlencode((string)$doc['original_name']).'"; filename*=UTF-8\'\''.rawurlencode((string)$doc['original_name']));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }
}
