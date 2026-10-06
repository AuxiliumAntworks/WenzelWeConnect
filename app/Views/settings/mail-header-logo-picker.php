<?php /** Existing URL entry remains available; choices are limited to this profile's raster logos. */ ?>
<select class="uk-select uk-margin-small-top" data-mail-header-logo-picker aria-label="Hochgeladenes Logo für den Mailkopf"<?= $disabled?' disabled':'' ?>>
    <option value=""><?= $choices?'Hochgeladenes Logo auswählen':'Keine PNG-/JPEG-Logos vorhanden' ?></option>
    <?php foreach($choices as $choice): ?><option value="<?= e($choice['url']) ?>"><?= e($choice['label']) ?></option><?php endforeach; ?>
</select>
