<?php
declare(strict_types=1);

use App\Services\PriceRequestConversationService;

$conversationState = $conversationState ?? [];
$hasConversation = !$loadError && ($conversationState['status'] ?? 'empty') !== 'empty';
$isCompleted = ($conversationState['status'] ?? '') === 'completed';
?>
<link rel="stylesheet" href="/assets/admin/price-request-conversation.css?v=2">
<section class="w-pr-panel w-pr-conversation uk-margin-top" id="rueckfragen" aria-labelledby="rueckfragen-title">
    <div class="w-pr-panel-head">
        <div>
            <h3 id="rueckfragen-title"><span uk-icon="comments" aria-hidden="true"></span> Rückfragen an den Innendienst</h3>
            <p>Interner Austausch zwischen Innendienst und Disponenten zu dieser Anfrage.</p>
            <?php if ($hasConversation): ?>
                <span class="w-pr-conversation__status <?= $isCompleted ? 'is-answered' : 'is-unanswered' ?>" aria-label="Rückfragestatus"><?= $isCompleted ? 'Abgeschlossen' : 'Offen' ?></span>
                <p class="uk-text-small">Der Austausch bleibt offen, bis ein Bearbeiter die Rückfrage ausdrücklich abschließt.</p>
                <?php if ($isCompleted): ?>
                    <p class="uk-text-small">Abgeschlossen von <?= e((string)$conversationState['completed_by_name']) ?> am <?= e(date('d.m.Y H:i', strtotime((string)$conversationState['completed_at']))) ?>.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <a class="uk-button uk-button-default uk-button-small" href="/system/offers/price-requests/show?id=<?= (int)$requestId ?>#rueckfragen">Aktualisieren</a>
    </div>
    <?php if (!empty($flash['status_saved'])): ?>
        <div class="uk-alert-success" role="status"><?= e((string)$flash['status_saved']) ?></div>
    <?php endif; ?>
    <?php if (!empty($flash['saved'])): ?>
        <div class="uk-alert-success" role="status">Nachricht gespeichert.</div>
    <?php endif; ?>
    <?php if (!empty($flash['error'])): ?>
        <div class="uk-alert-danger" role="alert"><?= e((string)$flash['error']) ?></div>
    <?php endif; ?>
    <?php if (!empty($flash['warning'])): ?>
        <div class="uk-alert-warning" role="alert"><?= e((string)$flash['warning']) ?></div>
    <?php endif; ?>
    <?php if ($loadError): ?>
        <div class="uk-alert-danger" role="alert">Der Gesprächsverlauf konnte nicht geladen werden. Bitte erneut versuchen.</div>
    <?php elseif (!$messages): ?>
        <p class="uk-text-muted">Noch keine Nachrichten. Hier können Rückfragen und Antworten zur Anfrage festgehalten werden.</p>
    <?php else: ?>
        <ol class="w-pr-conversation__messages" aria-label="Gesprächsverlauf">
            <?php foreach ($messages as $messageIndex => $message): ?>
                <li class="w-pr-conversation__message<?= (int)$message['user_id'] === $currentUserId ? ' is-own' : '' ?>">
                    <div class="w-pr-conversation__meta">
                        <strong><?= e((string)$message['author_name']) ?><?= (int)$message['user_id'] === $currentUserId ? ' · Sie' : '' ?></strong>
                        <time datetime="<?= e(str_replace(' ', 'T', (string)$message['created_at'])) ?>"><?= e(date('d.m.Y H:i', strtotime((string)$message['created_at']))) ?></time>
                    </div>

                    <div class="w-pr-conversation__text"><?= e((string)$message['message_text']) ?></div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if ($canWrite && !$loadError && (!empty($conversationState['can_complete']) || !empty($conversationState['can_reopen']))): ?>
        <form method="post" action="/system/offers/price-requests/conversation-status" class="uk-margin-bottom" data-conversation-status>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$requestId ?>">
            <input type="hidden" name="last_message_id" value="<?= (int)$conversationState['last_message_id'] ?>">
            <input type="hidden" name="action" value="<?= $isCompleted ? 'reopen' : 'complete' ?>">
            <button class="uk-button <?= $isCompleted ? 'uk-button-default' : 'w-primary' ?>" type="submit"><?= $isCompleted ? 'Rückfrage erneut öffnen' : 'Rückfrage abschließen' ?></button>
            <?php if (!$isCompleted): ?><p class="uk-text-small uk-text-muted">Bestätigt alle Rückfragen dieses Gesprächs als beantwortet und informiert die anderen Beteiligten per E-Mail.</p><?php endif; ?>
        </form>
    <?php endif; ?>
    <?php if ($canWrite && !$isCompleted): ?>
        <form method="post" action="/system/offers/price-requests/messages" class="uk-form-stacked w-pr-conversation__form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$requestId ?>">
            <label class="uk-form-label" for="price-request-message">Rückfrage oder Antwort</label>
            <textarea class="uk-textarea" data-editorjs="off" id="price-request-message" name="message" rows="4" required maxlength="<?= PriceRequestConversationService::MAX_LENGTH ?>" aria-describedby="price-request-message-hint" placeholder="Nachricht zu dieser Anfrage schreiben …"><?= e((string)($flash['message'] ?? '')) ?></textarea>
            <div class="w-pr-conversation__footer">
                <small id="price-request-message-hint" class="uk-text-muted">Intern · maximal <?= PriceRequestConversationService::MAX_LENGTH ?> Zeichen</small>
                <button class="uk-button w-primary" type="submit"><span uk-icon="comment" aria-hidden="true"></span> Nachricht senden</button>
            </div>
        </form>
    <?php elseif (!$canWrite): ?>
        <p class="uk-text-muted">Zum Schreiben einer Nachricht ist die Berechtigung „Angebote bearbeiten“ erforderlich.</p>
    <?php endif; ?>
</section>
