<?php declare(strict_types=1);
$escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');

?>
<style>
.address-map-title { color:<?= $escape($colors['dark']??'#111429') ?>; font-size:18pt; margin:0 0 3mm; }
.address-map-note { color:#626b80; font-size:8pt; margin:2mm 0 4mm; }
.address-map-legend { border-collapse:collapse; width:100%; font-size:9pt; line-height:1.15; }
.address-map-legend th { background:<?= $escape($colors['dark']??'#111429') ?>; color:<?= $escape($colors['surface']??'#ffffff') ?>; text-align:left; padding:2mm; }
.address-map-legend td { border-bottom:0.2mm solid #dce0e8; padding:0.75mm 2mm; vertical-align:top; word-wrap:break-word; }
</style>
<?php if($showMap): ?><h1 class="address-map-title"><?= $escape($map['title']) ?></h1>
<?php if(!empty($map['customer_name'])): ?><p><?= $escape($map['customer_name']) ?></p><?php endif; ?>
<img src="<?= $image ?>" style="width:<?= $width ?>mm;" alt="Standorte auf der Karte">
<p class="address-map-note">© OpenStreetMap-Mitwirkende (openstreetmap.org/copyright) · Ortsdaten: GeoNames (geonames.org, CC BY 4.0).<br>Ungefähre PLZ-/Ortspositionen. Die Nummern ordnen Standorte den Kartenpunkten zu; gleiche Positionen teilen einen Punkt.</p>
<?php endif; ?>
<?php foreach(array_chunk($map['rows'],100) as $chunk): ?>
<table class="address-map-legend"><thead><tr><th style="width:10%">Punkt</th><th style="width:40%">Name des Standortes</th><th style="width:50%">Adresse</th></tr></thead><tbody>
<?php foreach($chunk as $row): ?><tr><td><?= isset($numbers[$row['line']])?$numbers[$row['line']]:'—' ?></td><td><?= $escape($row['label']) ?></td><td><?= $escape(implode(' · ',array_filter([$row['street'],$row['zip'].' '.$row['city'],\App\Services\CountryDisplayService::name($row['country_code'])]))) ?><?php if(!isset($numbers[$row['line']])): ?><br><small>Nicht eingezeichnet: <?= $escape($row['message']) ?></small><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endforeach; ?>
