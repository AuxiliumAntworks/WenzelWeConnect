<?php declare(strict_types=1);
// PDF-specific inline geometry; colors are supplied from central design settings.
$stationWidth=$width*.2;
$text=static function(string $value): string {
    $parts=preg_split('/([\p{L}\p{N}]{26,})/u',$value,-1,PREG_SPLIT_DELIM_CAPTURE);
    $html='';
    foreach ($parts ?: [] as $i=>$part) {
        $html.=$i%2===1?implode('<br>',array_map('e',mb_str_split($part,22))):e($part);
    }
    return $html;
};
?>
<div class="intermodal-transport-diagram" style="page-break-inside:avoid;margin:5mm 0;color:<?= e($theme['dark']) ?>;">
<div style="font-size:9pt;font-weight:bold;margin-bottom:3mm;">Transportablauf · Relation <?= $index+1 ?></div>
<table align="center" style="width:80%;border-collapse:collapse;margin-bottom:1mm;"><tr>
<?php foreach (['Vorlauf Straße','Hauptlauf Schiene','Nachlauf Straße'] as $label): ?><td style="width:33.333%;text-align:center;border:0;padding:0;font-size:7pt;white-space:nowrap;"><?= e($label) ?></td><?php endforeach; ?>
</tr></table>
<table autosize="1" style="width:100%;border-collapse:collapse;table-layout:fixed;">
<tr>
<?php foreach ($stations as $i=>$station): ?>
<td style="width:20%;padding:0;border:0;vertical-align:middle;">
<svg xmlns="http://www.w3.org/2000/svg" width="<?= $stationWidth ?>mm" height="9mm" viewBox="0 0 160 40">
<?php if ($i>0): ?><path d="M0 20H80" stroke="<?= e($i===2?$theme['primary']:$theme['dark']) ?>" stroke-width="2" fill="none"/><?php endif; ?>
<?php if ($i<3): ?><path d="M80 20H160" stroke="<?= e($i===1?$theme['primary']:$theme['dark']) ?>" stroke-width="2" fill="none"/><?php endif; ?>
<?php if ($i>0): ?><path d="M64 16L70 20L64 24" stroke="<?= e($i===2?$theme['primary']:$theme['dark']) ?>" stroke-width="2" fill="none"/><?php endif; ?>
<circle cx="80" cy="20" r="9" fill="#ffffff" stroke="<?= e($theme['dark']) ?>" stroke-width="2"/>
<?php if ($i===1 || $i===2): ?><circle cx="80" cy="20" r="3" fill="<?= e($theme['primary']) ?>"/><?php endif; ?>
</svg>
</td>
<?php if ($i<3): $icon=$icons[$i===1?'train':'truck']; ?>
<td style="width:6.666%;padding:0;border:0;text-align:center;vertical-align:middle;"><img src="<?= e($icon['path']) ?>" width="<?= $icon['width'] ?>mm" height="<?= $icon['height'] ?>mm" alt="<?= $i===1?'Lok':'LKW' ?>"></td>
<?php endif; ?>
<?php endforeach; ?>
</tr><tr>
<?php foreach ($stations as $i=>$station): ?>
<td style="width:20%;padding:1mm 0 0;border:0;vertical-align:top;text-align:center;font-size:7pt;line-height:1.35;">
<strong><?= e($station['label']) ?></strong><br>
<?= $text($station['name'] ?: ($station['street']==='' && $station['place']===''?'Keine Adresse angegeben':'')) ?>
<?php if ($station['street']!==''): ?><br><?= $text($station['street']) ?><?php endif; ?>
<?php if ($station['place']!==''): ?><br><?= $text($station['place']) ?><?php endif; ?>
<?php if ($station['additional']): ?><br><span style="font-size:6.5pt;">+ <?= $station['additional'] ?> weitere <?= $i===0?'Beladestellen':'Entladestellen' ?> laut Relation</span><?php endif; ?>
</td><?php if ($i<3): ?><td style="width:6.666%;padding:0;border:0;"></td><?php endif; ?>
<?php endforeach; ?>
</tr></table>
<div style="font-size:6.5pt;margin-top:3mm;">Schematischer Transportablauf · Darstellung nicht maßstabsgetreu</div>
</div>
