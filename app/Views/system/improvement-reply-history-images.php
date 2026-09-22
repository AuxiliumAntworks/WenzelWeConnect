<?php declare(strict_types=1); ?>
<?php if (!empty($replyRow['images'])): ?>
<div class="uk-flex uk-flex-wrap uk-margin-small-top" style="gap:12px">
<?php foreach ($replyRow['images'] as $imageIndex => $replyImage):
    $imageUrl = '/system/settings/improvement-suggestions/reply-image?reply_id='.(int)$replyRow['id'].'&image='.(int)$imageIndex;
?>
    <a href="<?= e($imageUrl) ?>" target="_blank" rel="noopener" title="Bild in neuem Fenster öffnen">
        <img src="<?= e($imageUrl) ?>" alt="<?= e((string)$replyImage['name']) ?>" loading="lazy" style="max-width:100%;width:180px;height:130px;object-fit:contain;border-radius:8px">
    </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
