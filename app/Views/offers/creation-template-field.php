<?php declare(strict_types=1);
$creationTemplateId=(int)($offer['template_id']??0);
$creationTemplateRequired=$id<=0 || $creationTemplateId>0 || (int)($creationTemplatePrevious??0)>0;
?>
<div class="wc-field wc-form-grid__third">
    <label for="offer-pdf-template">Vorlage<?= $creationTemplateRequired?' *':'' ?></label>
    <select class="uk-select" id="offer-pdf-template" name="template_id" aria-describedby="offer-pdf-template-hint"<?= $creationTemplateRequired?' required':'' ?>>
        <option value=""><?= !$creationTemplateRequired?'Bisherige Zuordnung beibehalten':'Bitte wählen' ?></option>
        <?php foreach ($creationTemplateChoices as $choice): ?>
        <?php if (empty($choice['is_active']) && (int)$choice['id']!==$creationTemplateId) continue; ?>
        <option value="<?= (int)$choice['id'] ?>"<?= selected($creationTemplateId,$choice['id']) ?>><?= e($choice['label'].(empty($choice['is_active'])?' (inaktiv)':'')) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="w-small w-muted" id="offer-pdf-template-hint">PDF-Vorlage. Alle Bausteine sind zulässig; ein Wechsel verändert keine Angebotsbausteine.</div>
    <input type="hidden" name="pdf_template_previous" value="<?= (int)($creationTemplatePrevious??$creationTemplateId) ?>">
</div>
