<?php declare(strict_types=1); ?>
<?php foreach ($relations as $index=>$relation): ?>
<p><strong>Relation <?= (int)$index+1 ?> · Terminals</strong><br>
Startterminal: <?= e($relation['from_terminal']['name'] ?? '') ?><br>
Zielterminal: <?= e($relation['to_terminal']['name'] ?? '') ?></p>
<?php endforeach; ?>
