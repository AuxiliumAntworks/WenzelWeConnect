<?php
$selectedStack = 0;
foreach ($best['placements'] as $index => $placement) {
    if (count($placement['stack']) > 1) { $selectedStack = $index; break; }
}
?>
<?php if ($best['placements']): ?>
<section class="tl-stack-inspector" data-stack-inspector>
    <div class="tl-stack-heading">
        <div><h4>Stapel im Detail</h4><p>Im Ladeplan einen Bodenplatz auswählen oder hier wechseln.</p></div>
        <label>Bodenplatz<select class="uk-select" data-stack-select>
            <?php foreach ($best['placements'] as $index => $placement): ?>
                <option value="<?= $index ?>" <?= $index === $selectedStack ? 'selected' : '' ?>>Platz <?= $index + 1 ?> · <?= count($placement['stack']) ?> <?= count($placement['stack']) === 1 ? 'Lage' : 'Lagen' ?> · <?= $fmt($placement['height']/100,2) ?> cm</option>
            <?php endforeach; ?>
        </select></label>
    </div>
    <?php foreach ($best['placements'] as $index => $placement):
        $layers = $placement['stack'];
        $l = $placement['length']/100; $w = $placement['width']/100; $h = $placement['height']/100;
        $scale = min(260/($l+$w), 255/($h+($l+$w)*0.3));
        $originX = (360-($l+$w)*$scale)/2 + $w*$scale;
        $originY = 300-($l+$w)*$scale*0.3;
        $project = static fn(float $x,float $y,float $z): string => number_format($originX+($x-$y)*$scale,2,'.','').','.number_format($originY+($x+$y)*$scale*0.3-$z*$scale,2,'.','');
        $bottom = 0; $layerHeights = [];
        foreach ($layers as $layer) { $layerHeights[] = $bottom; $bottom += $layer['height']/100; }
    ?>
        <div class="tl-stack-panel" data-stack-panel="<?= $index ?>" <?= $index !== $selectedStack ? 'hidden' : '' ?>>
            <div class="tl-stack-visual">
                <span class="tl-stack-badge">Platz <?= $index+1 ?> · <?= count($layers) ?> <?= count($layers) === 1 ? 'Lage' : 'Lagen' ?></span>
                <svg viewBox="0 0 360 330" role="img" aria-label="Räumliche Stapelansicht für Platz <?= $index+1 ?>">
                    <title><?= e('Platz '.($index+1).' · unten nach oben: '.implode(' → ',array_map(static fn(array $s): string => $result['items'][$s['item']]['name'],$layers))) ?></title>
                    <polygon points="<?= $project(0,0,0).' '.$project($l,0,0).' '.$project($l,$w,0).' '.$project(0,$w,0) ?>" fill="#dce3eb" stroke="#94a3b8" stroke-dasharray="4 3"/>
                    <?php foreach ($layers as $layerIndex => $layer):
                        $ll=$layer['length']/100; $ww=$layer['width']/100;
                        $z=$layerHeights[$layerIndex]; $zz=$z+$layer['height']/100;
                        $color=$colors[$layer['item'] % count($colors)];
                        $front=$project(0,$ww,$z).' '.$project($ll,$ww,$z).' '.$project($ll,$ww,$zz).' '.$project(0,$ww,$zz);
                        $side=$project($ll,0,$z).' '.$project($ll,$ww,$z).' '.$project($ll,$ww,$zz).' '.$project($ll,0,$zz);
                    ?>
                        <g data-stack-box="<?= $layerIndex ?>">
                            <title><?= e('Lage '.($layerIndex+1).' · P'.($layer['item']+1).' '.$result['items'][$layer['item']]['name'].' · '.$fmt($layer['height']/100,2).' cm') ?></title>
                            <polygon points="<?= $front ?>" fill="<?= $color ?>" stroke="#344054" stroke-width="0.8"/>
                            <polygon points="<?= $side ?>" fill="<?= $color ?>" stroke="#344054" stroke-width="0.8"/>
                            <polygon points="<?= $side ?>" fill="#000" opacity="0.15"/>
                            <polygon points="<?= $project(0,0,$zz).' '.$project($ll,0,$zz).' '.$project($ll,$ww,$zz).' '.$project(0,$ww,$zz) ?>" fill="<?= $color ?>" stroke="#344054" stroke-width="0.8"/>
                            <polygon points="<?= $project(0,0,$zz).' '.$project($ll,0,$zz).' '.$project($ll,$ww,$zz).' '.$project(0,$ww,$zz) ?>" fill="#fff" opacity="0.23"/>
                        </g>
                    <?php endforeach; ?>
                </svg>
                <strong><?= $fmt($h,2) ?> cm Gesamthöhe</strong>
                <span>Räumliche Ansicht · Grundflächen und Höhen proportional</span>
            </div>
            <div class="tl-stack-layers">
                <div class="tl-stack-direction">OBEN</div>
                <?php for ($layerIndex=count($layers)-1; $layerIndex>=0; $layerIndex--): $layer=$layers[$layerIndex]; $definition=$result['items'][$layer['item']]; ?>
                    <div class="tl-stack-layer" style="--layer-color:<?= $colors[$layer['item'] % count($colors)] ?>">
                        <span class="tl-stack-position">P<?= $layer['item']+1 ?></span>
                        <div><strong><?= e($definition['name']) ?></strong><span>Lage <?= $layerIndex+1 ?> · <?= $fmt($layer['length']/100,2) ?> × <?= $fmt($layer['width']/100,2) ?> cm · <?= $fmt($definition['weight']/100,2) ?> kg</span><span>Höhenbereich <?= $fmt($layerHeights[$layerIndex],2) ?>–<?= $fmt($layerHeights[$layerIndex]+$layer['height']/100,2) ?> cm</span></div>
                        <b><?= $fmt($layer['height']/100,2) ?> cm</b>
                    </div>
                <?php endfor; ?>
                <div class="tl-stack-direction">UNTEN · TRAILERBODEN</div>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
