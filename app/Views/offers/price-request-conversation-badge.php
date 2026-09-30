<?php
declare(strict_types=1);
$badge = match ($r['conversation_status'] ?? null) {
    'open' => ['is-unanswered', 'Offene Rückfrage'],
    'completed' => ['is-answered', 'Rückfragen abgeschlossen'],
    'empty' => ['is-empty', 'Keine Rückfragen'],
    default => null,
};
?>
<?php if ($badge !== null): ?>
    <div class="w-spot-request-conversation-status">
    <a class="w-pr-conversation__status <?= e($badge[0]) ?>" href="/system/offers/price-requests/show?id=<?= (int)$r['id'] ?>#rueckfragen"><span uk-icon="comments" aria-hidden="true"></span> <?= e($badge[1]) ?></a>
    </div>
<?php endif; ?>
