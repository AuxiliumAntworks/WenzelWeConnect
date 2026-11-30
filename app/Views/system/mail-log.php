<?php
declare(strict_types=1);
use App\Services\MailLogService;
page_back_action('/system/settings/offers', 'Einstellungen');
page_start('Mail-Log', 'Alle über WeConnect versendeten Nachrichten und Versandversuche. Zeitangaben in UTC.');
$pageTenantPath = '/system/settings/mail-log'; include __DIR__.'/../tenancy/page-tenant-tabs.php';
if ($error !== ''): ?>
<div class="uk-alert-warning" uk-alert><?= e($error) ?></div>
<?php else:
    $filters = array_filter(['q'=>$search, 'status'=>$status, 'tenant_id'=>$tenantId], static fn($v): bool => $v !== '' && $v !== 0);
    if (!empty($pageTenantTabs)) $filters['tenant'] = (int)$pageTenant; // Verwaltung (ZM-2b): keep the page tab while paging
    $url = static fn(int $before): string => '/system/settings/mail-log?'.http_build_query($filters + ($before ? ['before_id'=>$before] : []));
?>
<div class="wc-filter-surface uk-margin-bottom">
    <form method="get" class="wc-form-grid uk-width-1-1"><?php if (!empty($pageTenantTabs)): ?><input type="hidden" name="tenant" value="<?= (int)$pageTenant ?>"><?php endif; ?>
        <div class="wc-field"><label for="mail-log-q" class="wc-field__label">Betreff, Absender oder Empfänger</label><input id="mail-log-q" name="q" value="<?= e($search) ?>" class="wc-input" maxlength="200"></div>
        <div class="wc-field"><label for="mail-log-status" class="wc-field__label">Versandstatus</label><select id="mail-log-status" name="status" class="wc-select"><option value="">Alle Versandstatus</option><?php foreach (MailLogService::STATUSES as $value=>$label): ?><option value="<?= e($value) ?>"<?= $status === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="wc-field"><label for="mail-log-tenant" class="wc-field__label">Mandanten-ID</label><input id="mail-log-tenant" name="tenant_id" type="number" min="1" value="<?= $tenantId ?: '' ?>" class="wc-input"></div>
        <div class="wc-field"><span class="wc-field__label" aria-hidden="true">&nbsp;</span><div class="wc-actions wc-filter-surface__actions"><button class="wc-button wc-button--primary">Filtern</button><a class="wc-button wc-button--ghost" href="/system/settings/mail-log">Zurücksetzen</a></div></div>
    </form>
</div>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
    <thead><tr><th scope="col">Zeitpunkt / Versand</th><th scope="col">Betreff / Absender</th><th scope="col">Empfänger (An, Cc, Bcc)</th><th scope="col">Details</th></tr></thead>
    <tbody><?php foreach ($rows as $row): $detail = '/system/settings/mail-log/show?id='.(int)$row['id']; ?>
    <tr data-row-link="<?= e($detail) ?>">
        <td data-label="Zeitpunkt / Versand"><?= e($row['created_at']) ?><div><strong><?= e(MailLogService::STATUSES[$row['status']] ?? $row['status']) ?></strong></div><div class="w-small w-muted"><?= e($row['transport']) ?><?= $row['tenant_id'] ? ' · Mandant #'.(int)$row['tenant_id'] : '' ?></div></td>
        <td data-label="Betreff / Absender"><?= e($row['subject']) ?><div class="w-small w-muted"><?= e($row['from_email']) ?></div></td>
        <td data-label="Empfänger"><?= nl2br(e($row['recipients'])) ?></td>
        <td data-label="Details"><a class="wc-button wc-button--secondary" href="<?= e($detail) ?>">Details</a></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4"><div class="w-empty">Keine Nachrichten für diese Auswahl vorhanden.</div></td></tr><?php endif; ?>
    </tbody>
</table></div>
<nav class="wc-pagination" aria-label="Mail-Log Seiten">
    <span class="wc-pagination__meta"><?= number_format($total, 0, ',', '.') ?> Treffer · <?= count($rows) ?> angezeigt · 50 pro Seite</span>
    <div class="wc-pagination__links"><a class="wc-pagination__link" href="<?= e($url(0)) ?>">Neueste</a><?php if ($hasMore): ?><a class="wc-pagination__link" href="<?= e($url($nextBeforeId)) ?>">Ältere Einträge</a><?php endif; ?></div>
</nav>
<p class="w-small w-muted">„An Mailserver übergeben“ bestätigt die Annahme durch den Transport, nicht die Zustellung. Offene oder ungewisse Versuche vor einem erneuten Versand prüfen. Erfassung ab Aktivierung des Mail-Logs.</p>
<?php endif; page_end(); ?>
