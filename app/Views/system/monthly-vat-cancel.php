<?php /** @var int $cancelRunId Zero cancels the current queue. */ ?>
<form method="post" action="/system/settings/monthly-vat-check/cancel" class="uk-display-inline-block uk-margin-small-left" data-vat-cancel-form>
    <?= csrf_field() ?>
    <?php if ($cancelRunId > 0): ?>
        <input type="hidden" name="run_id" value="<?= (int)$cancelRunId ?>">
    <?php else: ?>
        <input type="hidden" name="scope" value="all">
    <?php endif; ?>
    <button class="uk-button uk-button-danger uk-button-small" type="submit"><?= $cancelRunId > 0 ? 'Prüflauf abbrechen' : 'Gesamte UID-Queue abbrechen' ?></button>
</form>
