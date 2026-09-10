<?php
$progress=$job['progress'] ?? null;
$isMatching=$progress && $progress['phase']==='matching' && ($progress['total'] ?? 0)>0;
$percent=$isMatching ? min(100,(int)floor(100*$progress['processed']/$progress['total'])) : null;
?>
<div class="sn-queue-progress-box"<?= $job['status']==='running' ? '' : ' hidden' ?>>
<progress class="uk-progress sn-queue-progress" max="100" aria-label="Fortschritt der aktuellen Prüfphase"<?= $percent!==null ? ' value="'.$percent.'"' : '' ?>></progress>
<p class="sn-queue-timing w-small" role="status"><?= $percent!==null ? 'Zeilenprüfung: '.$percent.' % · ' : '' ?>Laufzeit wird aktualisiert.</p>
<p class="sn-queue-heartbeat w-small"></p>
<p class="sn-queue-counts w-small"<?= !empty($progress['counts']) ? '' : ' hidden' ?>>Zwischenstand:
<?php foreach (\App\Services\ShippingnetAddressResultService::LABELS as $key=>$label): ?><span><?= e($label) ?>: <strong data-progress-count="<?= e($key) ?>"><?= (int)($progress['counts'][$key] ?? 0) ?></strong> · </span><?php endforeach; ?>
</p>
</div>
<p class="sn-queue-live-error uk-text-warning" role="status" hidden></p>
