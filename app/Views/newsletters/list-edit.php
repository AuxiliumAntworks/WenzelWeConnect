<?php $newsletterUrl ??= static fn(string $url):string=>$url; use App\Admin\Ui; $presentationOnly=$presentationOnly??false; $ownNewsletterTenant=$ownNewsletterTenant??false; $dispatchTypes=$dispatchTypes??array_keys(\App\Tenancy\TenantNewsletterPolicy::TYPES); \page_start('Excel-Liste bearbeiten','Bezeichnung ändern oder Empfänger durch einen neuen Excel-Import ersetzen'); ?>
<link rel="stylesheet" href="/assets/admin/newsletters.css?v=5">
<?php if (!empty($flash)): ?><?= Ui::alert((string)$flash['message'],$flash['type']==='danger'?'danger':'success') ?><?php endif; ?>
<form method="post" action="/system/newsletters/lists/edit" enctype="multipart/form-data" class="wc-newsletter-list-form">
    <?= \csrf_field() ?><?= $newsletterLeadFields ?? '' ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><input type="hidden" name="id" value="<?= (int)$list['id'] ?>">
    <section class="wc-section">
        <div class="wc-section__header"><div><h2 class="wc-section__title">Listendaten</h2><p class="wc-section__subtitle">Die Bezeichnung kann unabhängig von der importierten Datei geändert werden.</p></div></div>
        <div class="wc-section__body">
            <?= Ui::textField('name','Bezeichnung der Liste',(string)$list['name'],['required'=>true,'maxlength'=>190]) ?>
            <div class="wc-field"><span class="wc-field__label">Aktuelle Importdatei</span><div><strong><?= e((string)($list['source_filename'] ?: '—')) ?></strong> · <?= number_format((int)$list['recipient_count'],0,',','.') ?> eindeutige Empfänger</div></div>
        </div>
    </section>
    <section class="wc-section">
        <div class="wc-section__header"><div><h2 class="wc-section__title">Excel-Datei ersetzen</h2><p class="wc-section__subtitle">Optional. Ohne neue Datei werden nur die Listendaten gespeichert.</p></div></div>
        <div class="wc-section__body">
            <?= Ui::filePicker('workbook','newsletterWorkbookReplacement',false,'.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') ?>
            <div class="wc-field__help">Eine neue Datei ersetzt sämtliche aktuellen Empfänger und Personalisierungsfelder dieser Liste. Bereits eingereihte oder versendete E-Mails behalten ihren gespeicherten Empfänger-Snapshot.</div>
        </div>
    </section>
    <div class="wc-actions wc-newsletter-form-actions"><?= Ui::button('Abbrechen',$newsletterUrl('/system/newsletters/lists/show?id='.(int)$list['id']),'ghost','close') ?><?= Ui::button('Excel-Liste speichern','','primary','check',['type'=>'submit']) ?></div>
</form>
<section class="wc-card">
    <div class="wc-card__header"><div><h2 class="wc-card__title">Excel-Liste entfernen</h2><p class="wc-card__subtitle">Verwendete Listen werden lediglich ausgeblendet und bleiben für bestehende Kampagnen vollständig erhalten. Nur unbenutzte Listen werden dauerhaft gelöscht.</p></div></div>
    <div class="wc-card__body"><form method="post" action="/system/newsletters/lists/delete" onsubmit="return confirm('Excel-Empfängerliste aus der Verwaltung entfernen? Verwendete Listen werden sicher ausgeblendet; nur unbenutzte Listen werden dauerhaft gelöscht.');"><?= \csrf_field() ?><?= $newsletterLeadFields ?? '' ?><?= \App\Views\NewsletterViewState::fields($newsletterFormFields??[]) ?><input type="hidden" name="id" value="<?= (int)$list['id'] ?>"><?= Ui::button('Liste entfernen','','danger','trash',['type'=>'submit']) ?></form></div>
</section>
<?php \page_end(); ?>
