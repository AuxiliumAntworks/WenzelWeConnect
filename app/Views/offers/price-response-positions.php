<?php declare(strict_types=1); ?>
<?php foreach (\App\Services\SpotPriceResponseService::rows($responsePayload) as $row): ?>
    <span><?= e($row['label']) ?>: <?= e((string)$row['quantity']) ?> × <?= e($row['price'] !== '' ? $row['price'] : 'offen') ?></span>
<?php endforeach; ?>
