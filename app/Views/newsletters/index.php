<?php $newsletterUrl ??= static fn(string $url):string=>$url;  use App\Admin\Ui; $presentationOnly=$presentationOnly??false; $ownNewsletterTenant=$ownNewsletterTenant??false; $dispatchTypes=$dispatchTypes??array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES); \page_start($presentationOnly?'Firmenvorstellungen':'Newsletter', 'Zielgruppen, Inhalte und Versandwarteschlange zentral verwalten'); ?>
<div hidden data-newsletter-context><?= $newsletterLeadFields ?? '' ?></div>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=10">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'], $flash['type'] === 'danger' ? 'danger' : 'success') ?><?php endif; ?>
<div class="wc-actions wc-newsletter-page-actions">
    <?php if(!$presentationOnly): ?>    <?= Ui::button('Empfängerliste erstellen', $newsletterUrl('/system/newsletters/lists/create'), 'secondary', 'users') ?><?php endif; ?>
    <?php if(!$presentationOnly): ?>    <?= Ui::button('Kampagne erstellen', $newsletterUrl('/system/newsletters/campaigns/edit'), 'primary', 'plus') ?><?php endif; ?>
    <?= Ui::button('Vorlagen', $newsletterUrl('/system/newsletters/templates'), 'secondary', 'copy') ?>
    <?= Ui::button('Globale Anhänge', $newsletterUrl('/system/newsletters/attachments'), 'secondary', 'album') ?>
    <?php if(in_array('presentation',$dispatchTypes,true)): ?><?= Ui::button('Firmenvorstellung senden', $newsletterUrl('/system/newsletters/campaigns/edit?preset=company_presentation'), 'secondary', 'album') ?><?php endif; ?>
    <?= Ui::button('Versandeinstellungen', $newsletterUrl('/system/settings/newsletters'), 'ghost', 'settings') ?>
</div>

<section class="wc-focus-surface wc-newsletter-queue" data-newsletter-queue>
    <div class="wc-focus-surface__main">
        <div class="wc-focus-surface__content"><span class="wc-focus-surface__eyebrow">Versandwarteschlange</span><h2 class="wc-focus-surface__title"><?= number_format((int)$queue['pending'], 0, ',', '.') ?> E-Mails offen</h2><p class="wc-focus-surface__summary"><strong><?= number_format((int)($queue['ready'] ?? $queue['pending']),0,',','.') ?></strong> aktuell zum Versand freigegeben · <strong data-queue-hour><?= (int)$queue['sent_last_hour'] ?></strong> von <?= (int)$queue['hourly_limit'] ?> E-Mails im aktuellen 60-Minuten-Fenster versendet.<?php if ((int)($queue['scheduled_campaigns'] ?? 0)>0): ?><br><?= (int)$queue['scheduled_campaigns'] ?> Kampagne(n) zeitlich geplant<?php if (!empty($queue['next_scheduled_at'])): ?> · nächste Freigabe <?= e(date('d.m.Y H:i',strtotime((string)$queue['next_scheduled_at']))) ?> Uhr<?php endif; ?>.<?php endif; ?></p></div>
        <div class="wc-focus-surface__actions">
            <?= Ui::button('Queue jetzt verarbeiten', '', 'primary', 'play', ['type'=>'button','data-newsletter-process'=>'1','disabled'=>(int)($queue['ready'] ?? $queue['pending']) < 1]) ?>
        </div>
    </div>
</section>

<section class="wc-card">
    <div class="wc-card__header"><div><h2 class="wc-card__title">Kampagnen</h2><p class="wc-card__subtitle">Entwürfe, laufende und abgeschlossene Aussendungen</p></div></div>
    <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Kampagne</th><th><?= $presentationOnly?'Empfänger':'Empfängerliste' ?></th><th>Versand</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ($campaigns as $campaign): ?>
        <?php $status=(string)$campaign['status']; $isScheduled=$status==='queued'&&!empty($campaign['scheduled_at'])&&strtotime((string)$campaign['scheduled_at'])>time(); $statusLabel=$isScheduled?'Geplant':(['draft'=>'Entwurf','queued'=>'In Queue','sending'=>'Wird versendet','sent'=>'Versendet','failed'=>'Fehlgeschlagen','cancelled'=>'Abgebrochen'][$status] ?? $status); ?>
        <tr><td><strong><?= e((string)$campaign['title']) ?></strong><div class="w-small w-muted"><?= e((string)$campaign['subject']) ?></div><div class="w-small w-muted"><?= e($presentationOnly?'Firmenvorstellung':($campaign['design_style']==='info_mail' ? 'Info-Mail' : ($campaign['design_style']==='newsletter_compact' ? 'Newsletter kompakt' : 'Newsletter klassisch'))) ?></div></td><td><?= e((string)$campaign['recipient_mode']==='system' ? 'System' : ((string)$campaign['recipient_mode']==='direct' ? 'Direkteingabe' : ((string)($campaign['list_name'] ?? '') ?: 'Gelöschte Empfängerliste'))) ?></td><td><?= (int)$campaign['sent_count'] ?> / <?= (int)$campaign['recipient_count'] ?><?php if ((int)$campaign['failed_count'] > 0): ?><div class="w-small w-muted"><?= (int)$campaign['failed_count'] ?> fehlgeschlagen</div><?php endif; ?></td><td class="uk-text-right"><div class="wc-newsletter-campaign-actions"><div class="w-table-actions"><?= Ui::button('Öffnen',$newsletterUrl('/system/newsletters/campaigns/edit?id='.(int)$campaign['id']),'secondary','pencil',['class'=>'wc-button--small']) ?><?php if(in_array($status,['queued','sending'],true)): ?><form method="post" action="/system/newsletters/campaigns/cancel" class="uk-display-inline" onsubmit="return confirm('Versandqueue wirklich abbrechen? Noch nicht versendete E-Mails werden gestoppt. Eine bereits an den Mailserver übergebene E-Mail kann nicht zurückgerufen werden.');"><?= \csrf_field() ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><?= $newsletterLeadFields ?? '' ?><input type="hidden" name="id" value="<?= (int)$campaign['id'] ?>"><?= Ui::button('Abbrechen','','danger','close',['type'=>'submit','class'=>'wc-button--small']) ?></form><?php endif; ?></div><div class="wc-newsletter-campaign-actions__status"><?= Ui::badge($statusLabel, $status === 'sent' ? 'success' : ($status === 'failed' ? 'danger' : ($status === 'draft' || $status === 'cancelled' ? 'neutral' : 'warning'))) ?><?php if ($isScheduled): ?><div class="w-small w-muted"><?= e(date('d.m.Y H:i',strtotime((string)$campaign['scheduled_at']))) ?> Uhr</div><?php endif; ?></div></div></td></tr>
    <?php endforeach; ?>
    <?php if (empty($campaigns)): ?><tr><td colspan="5"><?= Ui::emptyState('Noch keine Kampagne', $presentationOnly?'Wählen Sie „Firmenvorstellung senden“.':'Erstellen Sie einen Entwurf und wählen Sie eine Empfängerliste.', 'mail') ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<?php if(!$presentationOnly): ?>
<section class="wc-card">
    <div class="wc-card__header"><div><h2 class="wc-card__title">Empfängerlisten</h2><p class="wc-card__subtitle">Gespeicherte Momentaufnahmen aus Kundendaten und Excel-Importen</p></div></div>
    <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Liste</th><th>Quelle</th><th>Empfänger</th><th>Kampagnen</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ($lists as $list): ?><tr><td><strong><?= e((string)$list['name']) ?></strong><?php if (!empty($list['source_filename'])): ?><div class="w-small w-muted"><?= e((string)$list['source_filename']) ?></div><?php endif; ?></td><td><?= Ui::badge($list['source_type']==='excel' ? 'Excel' : ($list['source_type']==='budget_editors' ? 'Budget-Bearbeiter' : 'Kundendaten'), 'info', $list['source_type']==='excel' ? 'upload' : ($list['source_type']==='budget_editors' ? 'users' : 'database')) ?></td><td><?= number_format((int)$list['recipient_count'],0,',','.') ?></td><td><?= (int)$list['campaign_count'] ?></td><td class="uk-text-right"><div class="w-table-actions"><?= Ui::button('Ansehen',$newsletterUrl('/system/newsletters/lists/show?id='.(int)$list['id']),'secondary','eye',['class'=>'wc-button--small']) ?><?php if((string)$list['source_type']==='excel'): ?><?= Ui::button('Bearbeiten',$newsletterUrl('/system/newsletters/lists/edit?id='.(int)$list['id']),'secondary','pencil',['class'=>'wc-button--small']) ?><form method="post" action="/system/newsletters/lists/delete" class="uk-display-inline" onsubmit="return confirm('Excel-Empfängerliste aus der Verwaltung entfernen? Verwendete Listen werden sicher ausgeblendet; nur unbenutzte Listen werden dauerhaft gelöscht.');"><?= \csrf_field() ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><?= $newsletterLeadFields ?? '' ?><input type="hidden" name="id" value="<?= (int)$list['id'] ?>"><button class="wc-button wc-button--danger wc-button--small wc-button--icon" type="submit" aria-label="Excel-Liste entfernen" title="Excel-Liste entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></form><?php endif; ?></div></td></tr><?php endforeach; ?>
    <?php if (empty($lists)): ?><tr><td colspan="5"><?= Ui::emptyState('Noch keine Empfängerliste', 'Erstellen Sie eine gefilterte Liste oder importieren Sie eine Excel-Datei.', 'users') ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><?= $newsletterLeadFields ?? '' ?>
<script src="/assets/admin/newsletters.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/newsletters.js'),0,12)) ?>"></script>
<?php \page_end(); ?>
