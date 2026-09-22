<?php

use App\Admin\Ui;

/** @var string $title */
/** @var array<int,array<string,mixed>> $rows */
/** @var callable $label */
/** @var string $type */
/** @var callable $moneyFormatter */
/** @var callable $percentFormatter */
?>
<div class="wc-card wc-revenue-summary">
    <h3><?= \e($title) ?></h3>
    <div class="wc-table-wrap">
        <table class="uk-table uk-table-small uk-table-divider uk-table-middle">
            <thead>
                <tr>
                    <th>Bereich</th>
                    <th class="uk-text-right">Buchungen</th>
                    <th class="uk-text-right">Umsatz</th>
                    <th class="uk-text-right">Kosten</th>
                    <th class="uk-text-right">DB</th>
                    <th class="uk-text-right">DB %</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $name = (string)$label($row);
                    $displayName = $type === 'customer' && mb_strlen($name) > 30
                        ? mb_substr($name, 0, 30).'...'
                        : $name;
                    $title = $type === 'customer' ? ' title="'.\e($name).'"' : '';
                    $nameHtml = $type === 'customer' && !empty($row['group_key'])
                        ? '<a href="/system/revenue?customer_id='.(int)$row['group_key'].'"'.$title.'>'.\e($displayName).'</a>'
                        : '<span'.$title.'>'.\e($displayName).'</span>';
                    ?>
                    <tr>
                        <td><strong><?= $nameHtml ?></strong></td>
                        <td class="uk-text-right"><?= (int)($row['booking_count'] ?? 0) ?></td>
                        <td class="uk-text-right"><?= \e($moneyFormatter((float)($row['revenue'] ?? 0))) ?></td>
                        <td class="uk-text-right"><?= \e($moneyFormatter((float)($row['costs'] ?? 0))) ?></td>
                        <td class="uk-text-right"><strong><?= \e($moneyFormatter((float)($row['contribution_margin'] ?? 0))) ?></strong></td>
                        <td class="uk-text-right"><?= \e($percentFormatter($row['contribution_margin_percent'] ?? null)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="6"><?= Ui::emptyState('Keine Daten', 'Für den gewählten Zeitraum sind keine Buchungen vorhanden.', 'database') ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
