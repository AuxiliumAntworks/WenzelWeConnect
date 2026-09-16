<?php
namespace App\Services;
use PDO;
use Throwable;
use App\Core\Env;
use App\Core\Database;
use App\Admin\Layout;

final class MailTestLogService
{
    public static function record(PDO $pdo, ?int $sentBy, string $to, string $subject, string $body, string $replyTo, string $status, string $error = ''): void {
    try {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_mail_log')) { return; }
        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (NULL,:sent_by,:to_email,NULL,NULL,:reply_to,:subject,:body,NULL,:status,:error,NOW())')->execute([
            ':sent_by'=>$sentBy,
            ':to_email'=>$to,
            ':reply_to'=>$replyTo,
            ':subject'=>$subject,
            ':body'=>$body,
            ':status'=>$status,
            ':error'=>$error,
        ]);
    } catch (Throwable) {}
}

    public static function recent(PDO $pdo, int $limit = 10): array {
    try {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_mail_log')) { return []; }
        $limit = max(1, min(25, $limit));
        $stmt = $pdo->query('SELECT * FROM offer_mail_log WHERE offer_id IS NULL ORDER BY created_at DESC LIMIT '.$limit);
        return $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable) {
        return [];
    }
}

}
