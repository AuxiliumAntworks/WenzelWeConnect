<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\CountryCatalogService;
use App\Services\SpotPriceRequestService;
use App\Services\SpotPriceResponseService;

/** @var array $map */
/** @var array $payload */
$facts = [
    'Kunde' => $map['{customer.name}'],
    'Angebot' => $map['{offer.label}'],
    'Art' => $map['{price_request.type}'],
    'Gewünschte Preisart' => SpotPriceResponseService::requestedLabel($payload),
];
$date = SpotPriceRequestService::dateLabel($payload);
if ($date !== '') { $facts['Ladedatum'] = $date; }
$relations = SpotPriceRequestService::formRelations($payload, (string)($payload['type'] ?? 'ltl'));
?>
<span style="color:#111429;line-height:1.6;overflow-wrap:anywhere">
    <strong style="font-size:16px">Anfrageübersicht</strong><br>
    <?php foreach ($facts as $label => $value): ?>
        <strong><?= e($label) ?>:</strong> <?= e((string)$value) ?><br>
    <?php endforeach; ?>
    <?php foreach ($relations as $index => $relation): ?>
        <br><strong style="font-size:16px">Relation <?= (int)$index + 1 ?></strong><br>
        <?php foreach (['sender' => 'Absender / Abholstellen', 'recipient' => 'Empfänger / Zustellstellen'] as $side => $title):
            $stops = SpotPriceRequestService::relationStops($relation, $side);
        ?>
            <br><strong style="color:#526070"><?= e($title) ?></strong><br>
            <?php if (!$stops): ?>Keine Adresse angegeben.<br><?php endif; ?>
            <?php foreach ($stops as $stopIndex => $stop):
                $place = trim($stop['zip'].' '.$stop['city']);
                $country = CountryCatalogService::name(Database::pdo(), $stop['country']);
                $schedule = trim((string)($stop['loading_schedule_hint'] ?? ''));
            ?>
                <?php if ($stopIndex > 0): ?><br><?php endif; ?>
                <?php if (count($stops) > 1): ?><strong><?= $side === 'sender' ? 'Abholstelle' : 'Zustellstelle' ?> <?= (int)$stopIndex + 1 ?></strong><br><?php endif; ?>
                <?php if ($stop['name'] !== ''): ?><strong><?= e($stop['name']) ?></strong><br><?php endif; ?>
                <?php if ($stop['street'] !== ''): ?><?= e($stop['street']) ?><br><?php endif; ?>
                <?php if ($place !== ''): ?><?= e($place) ?><br><?php endif; ?>
                <?php if ($country !== ''): ?><?= e($country) ?><br><?php endif; ?>
                <?php if ($schedule !== ''): ?>
                    <br><strong><?= $side === 'sender' ? 'Ladezeiten' : 'Entladezeiten' ?></strong><br>
                    <?php foreach (preg_split('/\R/u', $schedule) ?: [$schedule] as $line): ?>
                        <?php if (trim($line) === '') { continue; } ?>
                        <?php if (preg_match('/^(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag):\s*(.*)$/u', trim($line), $day)): ?>
                            <strong><?= e($day[1]) ?>:</strong> <?= e($day[2]) ?><br>
                        <?php else: ?>
                            <?= e($line) ?><br>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endforeach; ?>
</span>
