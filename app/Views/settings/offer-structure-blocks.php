<?php /** @var array $areaBlocks */ ?>
<ul class="uk-list uk-margin-remove">
<?php foreach ($areaBlocks as $structureBlock): ?>
    <li>
        <strong><?= e((string)$structureBlock['name']) ?></strong>
        <span class="uk-text-meta"><?= e((string)$structureBlock['code']) ?></span>
        <?php if (empty($structureBlock['is_active'])): ?><span class="uk-label">Inaktiv</span><?php endif; ?>
        <?php if (!empty($structureBlock['structure_insert_area_key'])): ?><span class="uk-text-meta">Einfügevorgabe</span><?php endif; ?>
    </li>
<?php endforeach; ?>
</ul>
