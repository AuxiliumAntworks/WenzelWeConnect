<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Views\ViewRenderer;
use PDO;
use Throwable;

final class PriceRequestConversationNotificationService
{
    /** Notify every other participant, without ever loading message contents. */
    public function notify(PDO $pdo, int $requestId, int $authorId): bool
    {
        return $this->send($pdo, $requestId, $authorId, false);
    }

    public function notifyCompleted(PDO $pdo, int $requestId, int $authorId): bool
    {
        $statement = $pdo->prepare('SELECT completed_by FROM spot_price_request_conversation_completion WHERE request_id=?');
        $statement->execute([$requestId]);
        if ((int)$statement->fetchColumn() !== $authorId || $authorId <= 0) {
            return false;
        }
        return $this->send($pdo, $requestId, $authorId, true);
    }

    private function send(PDO $pdo, int $requestId, int $authorId, bool $completed): bool
    {
        $statement = $pdo->prepare('SELECT created_by, (SELECT email FROM users WHERE id=:author_id) AS author_email FROM spot_price_requests WHERE id=:id');
        $statement->execute([':id' => $requestId, ':author_id' => $authorId]);
        $request = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$request) {
            return false;
        }
        $creatorId = (int)($request['created_by'] ?? 0);
        $statement = $pdo->prepare('SELECT u.id, u.email FROM users u WHERE u.id<>? AND (
            u.id=? OR EXISTS(SELECT 1 FROM spot_price_request_dispatchers d WHERE d.request_id=? AND d.user_id=u.id)
            OR EXISTS(SELECT 1 FROM spot_price_request_messages m WHERE m.request_id=? AND m.user_id=u.id))
            ORDER BY u.id');
        $statement->execute([$authorId, $creatorId, $requestId, $requestId]);
        $recipients = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!$recipients) {
            return false;
        }

        // Use the author's existing sender selection so automatic replies reach that mailbox.
        [$fromEmail, $fromName, $replyTo, $m365Sender] = M365SenderService::context($pdo, $authorId, 0, Auth::user() ?: []);
        $subject = ($completed ? 'Rückfragen beantwortet und abgeschlossen – Preisanfrage #' : 'Neue Rückfrage / Antwort zur Preisanfrage #').$requestId;
        $body = (new ViewRenderer())->render('offers/price-request-conversation-mail', [
            'requestId' => $requestId, 'completed' => $completed,
            'link' => ApplicationUrlService::absoluteAdmin($_SERVER,
                '/system/offers/price-requests/show?id='.$requestId.'#rueckfragen'),
        ]);
        // Paket C-II-b2 / GM-5 (28.11.2026): requests of every tenant are mailed through that tenant's own transport, Reply-To = author.
        $mailTenant = \App\Tenancy\TenantPriceRequestMail::tenantOf($pdo, $requestId);
        $success = true;
        $seen = [strtolower(trim((string)($request['author_email'] ?? ''))) => true];
        foreach ($recipients as $recipient) {
            $email = trim((string)($recipient['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $success = false;
                continue;
            }
            $key = strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            try {
                $sent = $mailTenant !== null
                    ? \App\Tenancy\TenantPriceRequestMail::send($pdo, $mailTenant, $email, $subject, $body, Auth::user() ?: [])
                    : MailDeliveryService::text($email, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', true, $m365Sender);
                if (!$sent) {
                    $success = false;
                }
            } catch (Throwable) {
                // Continue with other recipients; neither the message nor transport details belong in the log.
                $success = false;
            }
        }
        return $success;
    }
}
