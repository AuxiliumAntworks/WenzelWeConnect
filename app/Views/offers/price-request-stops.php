<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\CountryCatalogService;

/** @var array $senderStops */
/** @var array $recipientStops */
$stopRows = 1 + 2 * max(1, count($senderStops), count($recipientStops));
?>
<div class="w-pr-stops">
    <?php foreach (['sender' => $senderStops, 'recipient' => $recipientStops] as $side => $stops): ?>
        <section class="w-pr-stop-group" data-stop-side="<?= e($side) ?>" style="grid-row: span <?= $stopRows ?>">
            <h4 class="w-pr-stop-heading"><span uk-icon="icon: location; ratio: .85" aria-hidden="true"></span><?= $side === 'sender' ? 'Absender / Abholstellen' : 'Empfänger / Zustellstellen' ?></h4>
            <?php if (!$stops): ?>
                <p class="w-pr-stop-empty">Keine Adresse angegeben.</p>
            <?php endif; ?>
            <?php foreach ($stops as $index => $stop):
                $place = trim($stop['zip'].' '.$stop['city']);
                $country = CountryCatalogService::name(Database::pdo(), $stop['country']);
                $schedule = trim((string)($stop['loading_schedule_hint'] ?? ''));
                $hoursTitle = $side === 'sender' ? 'Ladezeiten' : 'Entladezeiten';
            ?>
                <article class="w-pr-stop">
                    <div class="w-pr-stop-location">
                        <?php if (count($stops) > 1): ?><div class="w-pr-stop-number"><?= $side === 'sender' ? 'Abholstelle' : 'Zustellstelle' ?> <?= (int)$index + 1 ?></div><?php endif; ?>
                        <?php if ($stop['name'] !== ''): ?><strong class="w-pr-stop-name"><?= e($stop['name']) ?></strong><?php endif; ?>
                        <div class="w-pr-stop-address">
                            <?php if ($stop['street'] !== ''): ?><div><?= e($stop['street']) ?></div><?php endif; ?>
                            <?php if ($place !== ''): ?><div><?= e($place) ?></div><?php endif; ?>
                            <?php if ($country !== ''): ?><div><?= e($country) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="w-pr-stop-hours">
                        <h5><span uk-icon="icon: clock; ratio: .8" aria-hidden="true"></span><?= e($hoursTitle) ?></h5>
                        <?php if ($schedule === ''): ?>
                            <p class="w-pr-stop-empty">Keine Zeiten hinterlegt.</p>
                        <?php else: ?>
                            <table class="w-pr-stop-schedule" aria-label="<?= e($hoursTitle) ?>">
                                <tbody>
                                <?php foreach (preg_split('/\R/u', $schedule) ?: [$schedule] as $line): ?>
                                    <?php if (trim($line) === '') { continue; } ?>
                                    <?php if (preg_match('/^(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag):\s*(.*)$/u', trim($line), $day)): ?>
                                        <tr><th scope="row"><?= e($day[1]) ?></th><td><?= e($day[2]) ?></td></tr>
                                    <?php else: ?>
                                        <tr><td colspan="2" class="w-pr-stop-hint"><?= e($line) ?></td></tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
