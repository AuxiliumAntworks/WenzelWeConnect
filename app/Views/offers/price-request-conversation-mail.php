<?php
declare(strict_types=1);
?>
<?php if (!empty($completed)): ?>
<p>Die Rückfragen zur Preisanfrage <strong>#<?= (int)$requestId ?></strong> wurden als beantwortet bestätigt und abgeschlossen.</p>
<p>Der Gesprächsverlauf bleibt in WeConnect einsehbar.</p>
<?php else: ?>
<p>Zur Preisanfrage <strong>#<?= (int)$requestId ?></strong> liegt eine neue Rückfrage oder Antwort in WeConnect vor.</p>
<p>Bitte öffnen Sie den Gesprächsverlauf in WeConnect, um die Nachricht zu lesen und dort zu beantworten.</p>
<?php endif; ?>
<p><a href="<?= htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Rückfrage in WeConnect öffnen</a></p>
<p>Bitte antworten Sie nicht auf diese E-Mail. Rückfragen und Antworten werden ausschließlich in WeConnect bearbeitet.</p>
