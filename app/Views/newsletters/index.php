<?php use App\Admin\Ui; \page_start('Newsletter', 'Zielgruppen, Inhalte und Versandwarteschlange zentral verwalten', null, 'Kommunikation'); ?>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=1">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'], $flash['type'] === 'danger' ? 'danger' : 'success') ?><?php endif; ?>
<div class="wc-actions wc-newsletter-page-actions">
    <?= Ui::button('Empfängerliste erstellen', '/admin/newsletters/lists/create', 'secondary', 'users') ?>
    <?= Ui::button('Kampagne erstellen', '/admin/newsletters/campaigns/edit', 'primary', 'plus') ?>
    <?= Ui::button('Firmenvorstellung senden', '/admin/newsletters/campaigns/edit?preset=company_presentation', 'secondary', 'album') ?>
    <?= Ui::button('Versandeinstellungen', '/admin/settings/newsletters', 'ghost', 'settings') ?>
</div>

<section class="wc-focus-surface wc-newsletter-queue" data-newsletter-queue>
    <div><span class="wc-focus-surface__eyebrow">Versandwarteschlange</span><h2><?= number_format((int)$queue['pending'], 0, ',', '.') ?> E-Mails offen</h2><p><strong data-queue-hour><?= (int)$queue['sent_last_hour'] ?></strong> von <?= (int)$queue['hourly_limit'] ?> E-Mails im aktuellen 60-Minuten-Fenster versendet.</p></div>
    <div class="wc-actions">
        <?= Ui::button('Queue jetzt verarbeiten', '', 'primary', 'play', ['type'=>'button','data-newsletter-process'=>'1','disabled'=>(int)$queue['pending'] < 1]) ?>
    </div>
</section>

<section class="wc-card">
    <div class="wc-card__header"><div><h2 class="wc-card__title">Kampagnen</h2><p class="wc-card__subtitle">Entwürfe, laufende und abgeschlossene Aussendungen</p></div></div>
    <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Kampagne</th><th>Empfängerliste</th><th>Status</th><th>Versand</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ($campaigns as $campaign): ?>
        <?php $status=(string)$campaign['status']; $statusLabel=['draft'=>'Entwurf','queued'=>'In Queue','sending'=>'Wird versendet','sent'=>'Versendet','failed'=>'Fehlgeschlagen'][$status] ?? $status; ?>
        <tr><td><strong><?= e((string)$campaign['title']) ?></strong><div class="w-small w-muted"><?= e((string)$campaign['subject']) ?></div><div class="w-small w-muted"><?= e($campaign['design_style']==='info_mail' ? 'Info-Mail' : ($campaign['design_style']==='newsletter_compact' ? 'Newsletter kompakt' : 'Newsletter klassisch')) ?></div></td><td><?= e((string)$campaign['recipient_mode']==='direct' ? 'Direkteingabe' : (string)$campaign['list_name']) ?></td><td><?= Ui::badge($statusLabel, $status === 'sent' ? 'success' : ($status === 'failed' ? 'danger' : ($status === 'draft' ? 'neutral' : 'warning'))) ?></td><td><?= (int)$campaign['sent_count'] ?> / <?= (int)$campaign['recipient_count'] ?><?php if ((int)$campaign['failed_count'] > 0): ?><div class="w-small w-muted"><?= (int)$campaign['failed_count'] ?> fehlgeschlagen</div><?php endif; ?></td><td class="uk-text-right"><?= Ui::button('Öffnen', '/admin/newsletters/campaigns/edit?id='.(int)$campaign['id'], 'secondary', 'pencil', ['class'=>'wc-button--small']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($campaigns)): ?><tr><td colspan="5"><?= Ui::emptyState('Noch keine Kampagne', 'Erstellen Sie einen Entwurf und wählen Sie eine Empfängerliste.', 'mail') ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<section class="wc-card">
    <div class="wc-card__header"><div><h2 class="wc-card__title">Empfängerlisten</h2><p class="wc-card__subtitle">Gespeicherte Momentaufnahmen aus Kundendaten und Excel-Importen</p></div></div>
    <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Liste</th><th>Quelle</th><th>Empfänger</th><th>Kampagnen</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ($lists as $list): ?><tr><td><strong><?= e((string)$list['name']) ?></strong><?php if (!empty($list['source_filename'])): ?><div class="w-small w-muted"><?= e((string)$list['source_filename']) ?></div><?php endif; ?></td><td><?= Ui::badge($list['source_type']==='excel' ? 'Excel' : 'Kundendaten', 'info', $list['source_type']==='excel' ? 'upload' : 'database') ?></td><td><?= number_format((int)$list['recipient_count'],0,',','.') ?></td><td><?= (int)$list['campaign_count'] ?></td><td class="uk-text-right"><?= Ui::button('Ansehen', '/admin/newsletters/lists/show?id='.(int)$list['id'], 'secondary', 'eye', ['class'=>'wc-button--small']) ?></td></tr><?php endforeach; ?>
    <?php if (empty($lists)): ?><tr><td colspan="5"><?= Ui::emptyState('Noch keine Empfängerliste', 'Erstellen Sie eine gefilterte Liste oder importieren Sie eine Excel-Datei.', 'users') ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<script src="/assets/admin/newsletters.js?v=1"></script>
<?php \page_end(); ?>
