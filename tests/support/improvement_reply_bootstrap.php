<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function current_user_id(): int { return 0; }
function branding_asset_path(string $key): ?string { return null; }
function replyFixture(bool $migrated = true): MailTestPdo
{
    $pdo = new MailTestPdo();
    $pdo->exec('CREATE TABLE improvement_suggestion_replies (id INTEGER PRIMARY KEY AUTOINCREMENT,suggestion_id INTEGER,sender_user_id INTEGER,sender_name TEXT,sender_email TEXT,recipient_email TEXT,subject TEXT,body_text TEXT,status TEXT,error_message TEXT,sent_at TEXT,created_at TEXT,updated_at TEXT)');
    if ($migrated) $pdo->exec('ALTER TABLE improvement_suggestion_replies ADD COLUMN attachments_json TEXT NULL');
    return $pdo;
}
function replyTransport(bool $success = true): App\Services\MailTransport
{
    return new class($success) implements App\Services\MailTransport {
        public array $messages = [];
        public function __construct(private bool $success) {}
        public function send(App\Services\MailMessage $message): bool { $this->messages[] = $message; return $this->success; }
    };
}
