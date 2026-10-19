<?php declare(strict_types=1);
page_back_action('/system/offers/show?id='.$offerId, 'Zurück zum Angebot');
page_start('Kooperationsvereinbarung bearbeiten', (string)$editContext['agreement']['agreement_number'].' · '.(string)$editContext['agreement']['original_offer_number']);
?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="w-form-panel">
<?= csrf_field() ?>
<input type="hidden" name="offer_id" value="<?= $offerId ?>">
<input type="hidden" name="agreement_id" value="<?= $agreementId ?>">
<input type="hidden" name="context" value="<?= e($fields['context']) ?>">
<input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
<section class="w-form-section">
<h2 class="w-section-title">Einleitung</h2>
<div class="wc-form-grid">
<div class="wc-field wc-form-grid__full">
<label for="cooperationIntro">Einleitung Kooperationsvereinbarung</label>
<textarea id="cooperationIntro" class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="intro_text" rows="12" data-editorjs="on"<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?>><?= e($introText) ?></textarea>
</div>
</div>
</section>
<div class="w-actions">
<a class="uk-button uk-button-danger" href="/system/offers/show?id=<?= $offerId ?>" title="Ohne Speichern schließen"><span uk-icon="close"></span> Schließen</a>
<button class="uk-button w-primary" type="submit"<?= $blocked ? ' disabled' : '' ?>><span uk-icon="check"></span> Speichern und schließen</button>
<a class="uk-button uk-button-default" href="/system/offers/cooperation-pdf?id=<?= $agreementId ?>&amp;v=<?= time() ?>" target="_blank" rel="noopener noreferrer" title="Gespeicherten Stand als PDF öffnen"><span uk-icon="file-pdf"></span> PDF öffnen</a>
<?php if ($blocked): ?><a class="uk-button uk-button-default" href="/system/offers/cooperation-edit?offer_id=<?= $offerId ?>&amp;agreement_id=<?= $agreementId ?>" target="_blank" rel="noopener noreferrer">Aktuellen Stand neu öffnen</a><?php endif; ?>
</div>
</form>
<?php page_end(); ?>
