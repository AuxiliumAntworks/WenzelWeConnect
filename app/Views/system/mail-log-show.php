<?php
declare(strict_types=1);
use App\Services\MailLogService;
$mail = $entry['message'];
page_back_action('/system/settings/mail-log', 'Mail-Log');
page_start('Maildetails', 'Versand, Empfänger und vollständiger Nachrichteninhalt.');
$values = ['Versandstatus'=>MailLogService::STATUSES[$entry['status']], 'Zeitpunkt (UTC)'=>$entry['created_at'],
    'Absender'=>trim($mail['from_name'].' <'.$mail['from_email'].'>'), 'Antwort an'=>$mail['reply_to'] ?: '—',
    'An'=>$mail['to'], 'Cc'=>$mail['cc'] ?: '—', 'Bcc'=>$mail['bcc'] ?: '—', 'Betreff'=>$mail['subject'],
    'Transport'=>$entry['transport'], 'Ausgelöst durch'=>$entry['user_id'] ? 'Benutzer #'.$entry['user_id'] : 'System',
    'Mandant'=>$entry['tenant_id'] ? 'Mandant #'.$entry['tenant_id'] : 'Kein Arbeitsmandant', 'Quelle'=>$entry['source'] ?: '—'];
?>
<section class="wc-section"><div class="wc-section__header"><h2 class="wc-section__heading">Versand und Empfänger</h2></div><div class="wc-section__body">
    <dl class="wc-form-grid"><?php foreach ($values as $label=>$value): ?><div class="wc-field"><dt class="wc-field__label"><?= e($label) ?></dt><dd class="wc-field__value uk-margin-remove"><?= e($value) ?></dd></div><?php endforeach; ?></dl>
    <?php if (in_array($entry['status'], ['pending','uncertain'], true)): ?><div class="uk-alert-warning" uk-alert>Der Versand ist nicht abschließend bestätigt. Vor erneutem Versand das Absenderpostfach und den Mailserver prüfen.</div><?php endif; ?>
</div></section>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__heading">Nachrichteninhalt</h2></div><div class="wc-section__body">
<?php
    $readable = $mail['html'] ? preg_replace('~<(script|style|head)\b[^>]*>.*?</\1\s*>~is', '', $mail['body']) : $mail['body'];
    $text = $mail['html'] ? html_entity_decode(strip_tags(preg_replace('~<(?:br\s*/?|/p|/div|/tr|/li|/h[1-6])\s*>~i', "$0\n", $readable ?? $mail['body']) ?? $mail['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $mail['body'];
?>
<pre class="wc-code-block"><?= e($text) ?></pre>
<?php if ($mail['html']): ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="code" aria-hidden="true"></span><span class="wc-accordion__title">Vollständiger HTML-Inhalt</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><pre class="wc-code-block"><?= e($mail['body']) ?></pre></div></details>
<?php endif; ?>
</div></section>
<section class="wc-section uk-margin-top"><div class="wc-section__header"><h2 class="wc-section__heading">Anhänge und eingebettete Bilder</h2></div><div class="wc-section__body">
<?php if (!$mail['attachments']): ?><p>Keine Anhänge.</p><?php else: ?>
<ul class="uk-list uk-list-divider"><?php foreach ($mail['attachments'] as $index=>$attachment): ?>
<li class="wc-field"><span class="wc-field__value"><?= e($attachment['name']) ?></span><span class="wc-field__help"><?= e($attachment['mime']) ?><?= $attachment['inline'] ? ' · Eingebettet' : '' ?><?= $attachment['content_base64'] === null ? ' · Outlook-Element/Verweis als JSON' : '' ?></span><div class="wc-actions"><a class="wc-button wc-button--secondary" href="/system/settings/mail-log/attachment?id=<?= (int)$entry['id'] ?>&amp;attachment=<?= (int)$index ?>">Herunterladen</a></div></li>
<?php endforeach; ?></ul><?php endif; ?>
</div></section>
<?php page_end(); ?>
