<?php if ($mail): ?>
<p><a href="<?= e($link['url']) ?>" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;border-radius:999px;padding:10px 16px;font-weight:800;">Zeitfenster buchen: <?= e($link['label']) ?></a></p>
<?php else: ?>
<p><strong>Zeitfensterbuchung:</strong> <a href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($link['label']) ?></a></p>
<?php endif ?>
