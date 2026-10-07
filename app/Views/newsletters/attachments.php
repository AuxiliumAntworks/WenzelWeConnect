<?php $newsletterUrl ??= static fn(string $url):string=>$url; use App\Admin\Ui; $presentationOnly=$presentationOnly??false; $ownNewsletterTenant=$ownNewsletterTenant??false; $dispatchTypes=$dispatchTypes??array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES); \page_start('Globale Anhänge', 'Dokumente einmal speichern und in mehreren Kampagnen verwenden'); ?>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=18">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'], $flash['type'] === 'danger' ? 'danger' : 'success') ?><?php endif; ?>
<div class="wc-actions wc-newsletter-page-actions"><?= Ui::button(($presentationOnly?'Zur Übersicht':'Zur Newsletter-Übersicht'),$newsletterUrl('/system/newsletters'),'ghost','arrow-left') ?><?= Ui::button('Kategorien verwalten',$newsletterUrl('/system/settings/newsletters#attachment-categories'),'secondary','settings') ?></div>

<form method="post" action="/system/newsletters/attachments/upload" enctype="multipart/form-data" class="wc-newsletter-list-form">
    <?= \csrf_field() ?><?= $newsletterLeadFields ?? '' ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?>
    <section class="wc-section"><div class="wc-section__header"><div><h2 class="wc-section__title">Anhang hinzufügen</h2><p class="wc-section__subtitle">Zum Beispiel die aktuelle Firmenvorstellung, ein Produktblatt oder Zertifikate.</p></div></div><div class="wc-section__body">
        <?= Ui::textField('display_name','Bezeichnung','',['maxlength'=>190,'placeholder'=>'z. B. Firmenvorstellung 2026'], 'Leer lassen, um den Dateinamen zu übernehmen.') ?>
        <div class="wc-field"><label class="wc-field__label" for="newsletterAttachmentCategory">Kategorie</label><select class="wc-select" id="newsletterAttachmentCategory" name="category_id" required><option value="">Bitte auswählen</option><?php foreach((array)($categories??[]) as $category): ?><option value="<?= (int)$category['id'] ?>"><?= e((string)$category['name']) ?></option><?php endforeach; ?></select><div class="wc-field__help">Kategorien werden in den Newsletter-Einstellungen gepflegt.</div></div>
        <?= Ui::filePicker('attachment','newsletterGlobalAttachment',false,'.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png',['required'=>true]) ?>
        <div class="wc-field__help">PDF, Office-Dokument oder Bild; maximal 15 MB.</div>
        <div class="wc-actions wc-newsletter-form-actions"><?= Ui::button('Zentralen Anhang speichern','','primary','upload',['type'=>'submit']) ?></div>
    </div></section>
</form>

<section class="wc-card"><div class="wc-card__header"><div><h2 class="wc-card__title">Anhangsbibliothek</h2><p class="wc-card__subtitle">Ausgeblendete Dateien bleiben in bestehenden Kampagnen erhalten.</p></div></div>
    <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Kategorie</th><th>Bezeichnung</th><th>Datei</th><th>Größe</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ((array)$attachments as $attachment): $archived=!empty($attachment['archived_at']); ?>
        <tr><td><?= Ui::badge((string)$attachment['category_name'],'neutral') ?></td><td><strong><?= e((string)$attachment['display_name']) ?></strong></td><td><?= e((string)$attachment['original_name']) ?></td><td><?= number_format((int)$attachment['size_bytes']/1024,1,',','.') ?> KB</td><td><?= Ui::badge($archived?'Ausgeblendet':'Aktiv',$archived?'neutral':'success') ?></td><td class="uk-text-right"><?php if (!$archived): ?><form method="post" action="/system/newsletters/attachments/archive" class="uk-display-inline" onsubmit="return confirm('Anhang für neue Kampagnen ausblenden? Bereits verknüpfte Kampagnen bleiben unverändert.');"><?= \csrf_field() ?><?= $newsletterLeadFields ?? '' ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><input type="hidden" name="id" value="<?= (int)$attachment['id'] ?>"><?= Ui::button('Ausblenden','','danger','close',['type'=>'submit','class'=>'wc-button--small']) ?></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($attachments)): ?><tr><td colspan="6"><?= Ui::emptyState('Noch keine globalen Anhänge','Laden Sie ein häufig verwendetes Dokument einmal zentral hoch.','album') ?></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php \page_end(); ?>
