<?php
declare(strict_types=1);
if (count($mailboxChoices ?? []) < 2) {
    return;
}
$assetRoot = dirname(__DIR__, 3).'/public/assets/admin/';
?>
<link rel="stylesheet" href="/assets/admin/wemail-mailbox-switcher.css?v=<?= \e(substr(hash_file('sha256', $assetRoot.'wemail-mailbox-switcher.css'), 0, 16)) ?>">
<div class="wemail-mailbox-switcher">
    <label for="weMailMailboxSwitch">Postfach wechseln</label>
    <select id="weMailMailboxSwitch" class="uk-select" data-wemail-mailbox-switch aria-describedby="weMailMailboxSwitchHint">
        <?php foreach ($mailboxChoices as $choice): ?>
            <option value="<?= \e($choice['url']) ?>"<?= $choice['selected'] ? ' selected' : '' ?>><?= \e($choice['label']) ?></option>
        <?php endforeach; ?>
    </select>
    <span id="weMailMailboxSwitchHint" class="wemail-mailbox-switcher__hint">Auswahl öffnet den Posteingang.</span>
    <noscript>
        <?php foreach ($mailboxChoices as $choice): ?>
            <a href="<?= \e($choice['url']) ?>"<?= $choice['selected'] ? ' aria-current="page"' : '' ?>><?= \e($choice['label']) ?></a>
        <?php endforeach; ?>
    </noscript>
</div>
<script src="/assets/admin/wemail-mailbox-switcher.js?v=<?= \e(substr(hash_file('sha256', $assetRoot.'wemail-mailbox-switcher.js'), 0, 16)) ?>" defer></script>
