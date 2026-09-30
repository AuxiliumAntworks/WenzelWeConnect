<?php foreach ($packages as $package): ?>
<p style="border-top:0.35mm solid #111429;padding-top:8px;font-weight:bold;"><?= htmlspecialchars($package['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<?php endforeach; ?>
