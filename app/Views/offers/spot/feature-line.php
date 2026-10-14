<?php
declare(strict_types=1);
/** @var list<string> $features */
?>
<tr><td colspan="<?= (int)$columnCount ?>" class="spot-feature-line"><strong>Leistungsmerkmale</strong><br><?= e(implode(' · ', $features)) ?></td></tr>
