<?php

/** @var string $label */
/** @var string $value */
/** @var string $meta */
/** @var string $icon */
?>
<article class="wc-revenue-kpi">
    <span class="wc-revenue-kpi__icon" uk-icon="<?= \e($icon) ?>"></span>
    <div>
        <span><?= \e($label) ?></span>
        <strong><?= \e($value) ?></strong>
        <small><?= \e($meta) ?></small>
    </div>
</article>
