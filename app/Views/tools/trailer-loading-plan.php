<?php
$maxLayers = 1;
foreach ($best['placements'] as $placement) { $maxLayers = max($maxLayers, count($placement['stack'])); }
?>
<h4>Ladeplan – Draufsicht</h4>
<p class="w-small w-muted">Zwischenabstand: <?= e($value($form, 'gap_cm', '0')) ?> cm · Randabstand: <?= e($value($form, 'margin_cm', '0')) ?> cm. Freie Restflächen durch unterschiedliche Maße sind keine zusätzliche Abstandsvorgabe.</p>
<p class="w-small w-muted">Links: Stirnwand · rechts: Heck. Nummer = Bodenplatz, P = Ladungsposition laut Legende. In der Übersicht zeigen Farbbänder die Stapelfolge von unten nach oben (im Bild von oben nach unten). Die Bänder sind schematisch; in der einzelnen Lage wird die tatsächliche Grundfläche angezeigt.</p>
<label class="uk-margin-small-bottom">Angezeigte Lage
    <select class="uk-select" data-plan-layer-select>
        <option value="overview">Übersicht – alle Lademittel im Stapel</option>
        <?php for ($layer = 0; $layer < $maxLayers; $layer++): ?>
            <option value="<?= $layer ?>">Lage <?= $layer + 1 ?><?= $layer === 0 ? ' – unten / Boden' : '' ?></option>
        <?php endfor; ?>
    </select>
</label>
<svg class="tl-plan" viewBox="0 0 <?= (float)$result['vehicle']['length_cm'] ?> <?= (float)$result['vehicle']['width_cm'] ?>" role="img" aria-label="Ladeplan mit nummerierten Stellplätzen">
    <title>Ladeplan mit Mischstapeln und einzeln auswählbaren Lagen</title>
    <defs><pattern id="tl-open-space" width="10" height="10" patternUnits="userSpaceOnUse"><rect width="10" height="10" fill="#fff5e6"/><path d="M-2 2L2-2M0 10L10 0M8 12L12 8" stroke="#e7ac54" stroke-width="1"/></pattern></defs>
    <?php foreach ($best['securing']['gaps'] as $gapArea): ?>
        <rect data-securing-gap x="<?= $gapArea['x'] ?>" y="<?= $gapArea['y'] ?>" width="<?= $gapArea['length'] ?>" height="<?= $gapArea['width'] ?>" fill="url(#tl-open-space)"><title><?= e($gapArea['kind'].' · '.$fmt($gapArea['length'],2).' × '.$fmt($gapArea['width'],2).' cm · Sicherung offen') ?></title></rect>
    <?php endforeach; ?>
    <?php foreach ($best['placements'] as $n => $p):
        $x = $p['x'] / 100; $y = $p['y'] / 100;
        $length = $p['length'] / 100; $width = $p['width'] / 100;
        $font = min(14, $width / 5, $length / 5);
        $sequence = array_map(static fn(array $s): string => 'P'.($s['item'] + 1), $p['stack']);
    ?>
        <g data-stack-pick="<?= $n ?>" role="button" tabindex="0" aria-label="Stapel auf Platz <?= $n+1 ?> anzeigen">
        <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $length ?>" height="<?= $width ?>" fill="#eef1f5" stroke="#98a2b3" stroke-width="0.7"/>
        <g data-plan-layer="overview">
            <title><?= e('Platz '.($n+1).' · unten → oben: '.implode(' → ', array_map(static fn(array $s): string => 'P'.($s['item']+1).' '.$result['items'][$s['item']]['name'], $p['stack'])).' · Höhe '.$fmt($p['height']/100,2).' cm') ?></title>
            <?php foreach ($p['stack'] as $layer => $s): ?>
                <rect x="<?= $x ?>" y="<?= $y + $width * $layer / count($p['stack']) ?>" width="<?= $length ?>" height="<?= $width / count($p['stack']) ?>" fill="<?= $colors[$s['item'] % count($colors)] ?>" stroke="#344054" stroke-width="0.5"/>
            <?php endforeach; ?>
            <text x="<?= $x + $length/2 ?>" y="<?= $y + $width/2 - $font/2 ?>" text-anchor="middle" font-size="<?= $font ?>" fill="#15202b" stroke="#fff" stroke-width="0.6" paint-order="stroke"><?= $n+1 ?></text>
            <text x="<?= $x + $length/2 ?>" y="<?= $y + $width/2 + $font ?>" text-anchor="middle" font-size="<?= $font * 0.8 ?>" fill="#15202b" stroke="#fff" stroke-width="0.6" paint-order="stroke"><?= e(count($sequence) <= 3 ? implode(' → ', $sequence) : count($sequence).' Lagen') ?></text>
        </g>
        <?php foreach ($p['stack'] as $layer => $s): ?>
            <g data-plan-layer="<?= $layer ?>" style="display:none">
                <title><?= e('Platz '.($n+1).' · Lage '.($layer+1).' · P'.($s['item']+1).' '.$result['items'][$s['item']]['name'].' · '.$fmt($s['length']/100,2).' × '.$fmt($s['width']/100,2).' cm · Höhe '.$fmt($s['height']/100,2).' cm') ?></title>
                <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $s['length']/100 ?>" height="<?= $s['width']/100 ?>" fill="<?= $colors[$s['item'] % count($colors)] ?>" stroke="#344054" stroke-width="0.7"/>
                <text x="<?= $x + $s['length']/200 ?>" y="<?= $y + $s['width']/200 ?>" text-anchor="middle" dominant-baseline="middle" font-size="<?= min(14, $s['width']/500, $s['length']/500) ?>" fill="#15202b"><?= $n+1 ?> · P<?= $s['item']+1 ?></text>
            </g>
        <?php endforeach; ?>
        </g>
    <?php endforeach; ?>
    <?php if ($best['securing']['cg_cm'] !== null): [$cgX,$cgY] = $best['securing']['cg_cm']; ?>
        <g pointer-events="none"><title>Ladungsschwerpunkt <?= $best['securing']['cg_known'] ? 'aus Eingaben' : '(geschätzt)' ?></title><circle cx="<?= $cgX ?>" cy="<?= $cgY ?>" r="7" fill="#fff" stroke="#b42318" stroke-width="2"/><path d="M<?= $cgX-10 ?> <?= $cgY ?>h20M<?= $cgX ?> <?= $cgY-10 ?>v20" stroke="#b42318" stroke-width="2"/></g>
    <?php endif; ?>
</svg>
<p class="w-small w-muted">Schraffiert: geometrisch freie Bodenflächen mit offenem Sicherungsbedarf, keine eingeplanten Füllmittel. Rotes Kreuz: Ladungsschwerpunkt in der Draufsicht. Die Schraffur bewertet nicht die Sicherung oberer Lagen.</p>
<p class="w-small w-muted">Grau in einer einzelnen Lage: Bodenplatz ohne Einheit auf dieser Höhe oder freie Fläche neben einer kleineren Einheit. Die Lagennummer zählt die Einheiten im Stapel; bei unterschiedlichen Höhen liegen gleiche Lagennummern nicht zwingend auf gleicher Höhe.</p>

<?php require __DIR__.'/trailer-loading-stack.php'; ?>
