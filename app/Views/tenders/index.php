<?php
/** @var array<int,array<string,mixed>> $rows */
/** @var string $query */
/** @var string $status */
/** @var int $customerId */
/** @var string $sort */
/** @var array<string,string> $sortOptions */
/** @var array<string,string> $statuses */
/** @var bool $isSuperadmin */

\page_start('Ausschreibungen', 'Tender Management für Fristen, Dokumente, Preisanfragen und interne Preisbeschaffung.');
if (isset($_GET['deleted'])): ?>
    <div class="uk-alert-success" uk-alert>Ausschreibung wurde gelöscht.</div>
<?php endif; ?>
<?php if (isset($_GET['reminders_sent'])): ?>
    <div class="uk-alert-primary" uk-alert>Reminder geprüft: <?= (int)$_GET['reminders_sent'] ?> gesendet, <?= (int)($_GET['reminders_failed'] ?? 0) ?> fehlgeschlagen.</div>
<?php endif; ?>

<div class="w-actionbar">
    <div>
        <h2 class="w-card-title">Ausschreibungs-Cockpit</h2>
        <p class="w-card-subtitle">Offene Ausschreibungen, Fristen und Preisabfragen im Überblick.</p>
    </div>
    <div class="w-actions">
        <a class="uk-button uk-button-default" href="/admin/tenders?send_reminders=1"><span uk-icon="bell"></span> Reminder prüfen</a>
        <a class="uk-button w-primary" href="/admin/tenders/create"><span uk-icon="plus"></span> Neue Ausschreibung</a>
    </div>
</div>

<form method="get" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">
    <?php if ($customerId > 0): ?><input type="hidden" name="customer_id" value="<?= $customerId ?>"><?php endif; ?>
    <div class="uk-grid-small uk-flex-bottom" uk-grid>
        <div class="uk-width-expand">
            <label>Suche</label>
            <input class="uk-input" name="q" value="<?= \e($query) ?>" placeholder="Kunde, Titel, Kundennummer">
        </div>
        <div class="uk-width-1-4@m">
            <label>Status</label>
            <select class="uk-select" name="status"><option value="">Alle</option><?= \wenzel_tender_options_html($statuses, $status) ?></select>
        </div>
        <div class="uk-width-1-4@m">
            <label>Sortierung</label>
            <select class="uk-select" name="sort"><?= \wenzel_tender_options_html($sortOptions, $sort) ?></select>
        </div>
        <div><button class="uk-button uk-button-default"><span uk-icon="search"></span> Filtern</button></div>
    </div>
</form>

<div class="uk-card uk-card-default w-card w-table-card">
    <table class="uk-table uk-table-divider uk-table-hover uk-table-small">
        <thead><tr><th>Ampel</th><th>Erstellt</th><th>Frist</th><th>Kunde / Titel</th><th>Status</th><th>Preisanfragen</th><th>Dokumente</th><th>Innendienst</th><th class="uk-text-right">Aktion</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row):
            $counts = ['docs'=>(int)$row['doc_count'], 'requests'=>(int)$row['request_count'], 'open_requests'=>(int)$row['open_request_count'], 'accepted_requests'=>0, 'messages'=>0];
            [$signal, $signalTitle] = \wenzel_tender_ampel($row, $counts);
        ?>
            <tr>
                <td><span class="w-tender-dot <?= \e($signal) ?>" title="<?= \e($signalTitle) ?>"></span></td>
                <td><?= !empty($row['created_at']) ? \e(date('d.m.Y', strtotime((string)$row['created_at']))) : '—' ?></td>
                <td><?= \wenzel_tender_deadline_break_html($row['submission_deadline'] ?? '') ?></td>
                <td><strong><?= \e((string)$row['title']) ?></strong><div class="w-small w-muted"><?= \e((string)$row['customer_name']) ?></div></td>
                <td><?= \e(\wenzel_tender_status_label((string)$row['status_code'])) ?></td>
                <td><?= (int)$row['open_request_count'] ?> offen / <?= (int)$row['request_count'] ?></td>
                <td><?= (int)$row['doc_count'] ?></td>
                <td><?= \e((string)($row['processor_name'] ?: '—')) ?></td>
                <td class="uk-text-right">
                    <a class="uk-button uk-button-default uk-button-small" href="/admin/tenders/show?id=<?= (int)$row['id'] ?>"><span uk-icon="search"></span> Öffnen</a>
                    <?php if ($isSuperadmin): ?>
                        <form method="post" action="/admin/tenders/delete" style="display:inline;margin-left:4px" onsubmit="return confirm('Ausschreibung endgültig löschen? Diese Aktion kann nicht rückgängig gemacht werden.');">
                            <?= \csrf_field() ?><input type="hidden" name="tender_id" value="<?= (int)$row['id'] ?>">
                            <button class="uk-button uk-button-danger uk-button-small" type="submit" title="Ausschreibung löschen"><span uk-icon="trash"></span></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9"><div class="w-empty">Keine Ausschreibungen gefunden.</div></td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<style>.w-tender-dot{width:12px;height:12px;border-radius:50%;display:inline-block}.w-tender-dot.green{background:#46b450}.w-tender-dot.yellow{background:#f0b429}.w-tender-dot.red{background:#d63638}.w-tender-dot.grey{background:#98a2b3}</style>
<?php \page_end(); ?>
