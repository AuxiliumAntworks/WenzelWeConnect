<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php');
$view = file_get_contents($root.'/app/Views/system/improvement-suggestion-show.php');
$index = file_get_contents($root.'/public/index.php');
$migration = file_get_contents($root.'/_database/migrations/241_improvement_suggestion_replies.sql');

foreach ([
    'controller'=>$controller,
    'view'=>$view,
    'index'=>$index,
    'migration'=>$migration,
] as $label=>$source) {
    if ($source === false) {
        throw new RuntimeException($label.' missing');
    }
}

$checks = [
    [$migration, 'CREATE TABLE IF NOT EXISTS improvement_suggestion_replies', 'reply table migration'],
    [$migration, "ENUM('pending','sent','failed')", 'reply delivery states'],
    [$index, 'function improvement_suggestion_send_reply', 'central reply sender'],
    [$index, 'filter_var($recipient, FILTER_VALIDATE_EMAIL)', 'fixed recipient validation'],
    [$index, '\App\Services\MailDeliveryService::text($recipient, $subject, $mailBody', 'configured mail delivery'],
    [$index, "'improvement_suggestion.reply_sent'", 'reply audit event'],
    [$controller, "\$action === 'reply'", 'reply form action'],
    [$controller, '$newStatus !== $oldStatus', 'status change deduplication'],
    [$controller, 'status_notified=1', 'status notification success'],
    [$controller, 'status_mail_failed=1', 'status notification failure'],
    [$view, 'id="reply-form"', 'reply form'],
    [$view, 'name="reply_subject"', 'reply subject field'],
    [$view, 'name="reply_message" data-editorjs="off"', 'plain reply message field'],
    [$view, 'Antwortverlauf', 'reply history'],
    [$view, 'Der Absender wurde über die Statusänderung informiert.', 'status notification feedback'],
];

foreach ($checks as [$source, $needle, $label]) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException($label.' missing: '.$needle);
    }
}

echo "improvement suggestion reply test passed\n";
