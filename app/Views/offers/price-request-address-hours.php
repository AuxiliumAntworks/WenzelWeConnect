<?php declare(strict_types=1); ?>
<div data-spot-address-hours<?= $stop['loading_schedule_hint'] === '' ? ' hidden' : '' ?> class="uk-margin-small-top uk-alert-primary uk-padding-small">
    <strong><?= $side === 'sender' ? 'Ladezeiten' : 'Entladezeiten' ?></strong>
    <div data-spot-address-hours-text style="white-space:pre-line"><?= e($stop['loading_schedule_hint']) ?></div>
    <input type="hidden" name="<?= e($name) ?>[loading_schedule_hint]" value="<?= e($stop['loading_schedule_hint']) ?>">
</div>
