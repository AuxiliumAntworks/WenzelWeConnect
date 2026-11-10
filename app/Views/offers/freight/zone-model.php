<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: sysadmin-only view of the zone model behind this freight matrix,
// with comparison to the matrix PLZ and "PLZ aus Zonenmodell übernehmen".
if (!is_array($freightZoneModel ?? null)) return;
$zoneModel = $freightZoneModel['model'];
$zoneModelUrl = $freightZoneModel['settings_url'];
$zoneSync = is_array($freightZoneSync ?? null) ? $freightZoneSync : null;
$statusLabels = ['same' => 'gleich', 'change' => 'abweichend', 'no_model_zone' => 'nicht im Zonenmodell', 'model_empty' => 'Zonenmodell ohne PLZ'];
?>
<div class="uk-margin-top" id="freight-zone-model" data-freight-zone-model>
    <?php if (isset($_GET['zone_plz_synced'])): ?><div class="uk-alert-success" role="status">PLZ aus dem Zonenmodell übernommen (<?= (int)$_GET['zone_plz_synced'] ?> Zone<?= (int)$_GET['zone_plz_synced'] === 1 ? '' : 'n' ?>). Preise und Matrix sind unverändert.</div><?php endif; ?>
    <?php if ($zoneSync && $zoneSync['error'] !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($zoneSync['error']) ?></div><?php endif; ?>
    <div class="wc-table-heading">
        <div>
            <h4 class="wc-table-heading__title">Frachtzonen<?= $zoneModel ? ' · '.e($zoneModel['name']) : '' ?></h4>
            <div class="w-small"><?= $zoneModel ? e(trim(\App\Services\CountryDisplayService::name($zoneModel['country_code']).($zoneModel['sender'] !== '' ? ' · '.$zoneModel['sender'] : '').($zoneModel['active'] ? '' : ' · inaktiv'))) : 'Dieser Matrix ist kein Zonenmodell zugeordnet.' ?></div>
        </div>
        <?php if ($zoneModelUrl !== null): ?>
        <a class="uk-button uk-button-default" href="<?= e($zoneModelUrl) ?>" target="_blank" rel="noopener" title="In neuem Tab öffnen"><span uk-icon="location" aria-hidden="true"></span> <?= $zoneModel ? 'Zonenmodell bearbeiten' : 'Zonenmodelle öffnen' ?></a>
        <?php endif; ?>
    </div>
    <?php if ($zoneModel && $zoneSync): ?>
    <div class="wc-table-wrap">
        <table class="wc-table wc-table--responsive wc-table--auto" data-zone-comparison>
            <thead><tr><th scope="col">Zone</th><th scope="col">PLZ in der Matrix</th><th scope="col">PLZ im Zonenmodell</th><th scope="col">Abgleich</th></tr></thead>
            <tbody>
            <?php foreach ($zoneSync['rows'] as $zoneRow): $current = \App\Services\OfferFreightZonePlzSync::labels($zoneRow['current_ranges']); $model = \App\Services\OfferFreightZonePlzSync::labels($zoneRow['model_ranges']); ?>
                <tr data-zone-status="<?= e($zoneRow['status']) ?>">
                    <td data-label="Zone"><?= e($zoneRow['zone_name'] !== '' ? $zoneRow['zone_name'] : 'Zone '.$zoneRow['zone_number']) ?></td>
                    <td data-label="PLZ in der Matrix"><?= $current !== '' ? e($current) : '<span class="w-muted">Keine</span>' ?></td>
                    <td data-label="PLZ im Zonenmodell"><?= $zoneRow['status'] === 'no_model_zone' ? '<span class="w-muted">–</span>' : ($model !== '' ? e($model) : '<span class="w-muted">Keine</span>') ?></td>
                    <td data-label="Abgleich"><?php if ($zoneRow['status'] === 'change'): ?><strong><?= e($statusLabels['change']) ?></strong><?php else: ?><span class="w-muted"><?= e($statusLabels[$zoneRow['status']]) ?></span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$zoneSync['rows']): ?><tr><td colspan="4" data-label="Zonen" class="w-muted">Der Tarifsatz dieser Matrix enthält keine Zonen.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($zoneSync['extra_model_zones']): ?><p class="w-small w-muted uk-margin-small-top">Im Zonenmodell zusätzlich, nicht in der Matrix: Zone <?= e(implode(', ', $zoneSync['extra_model_zones'])) ?>. Diese werden nicht übernommen.</p><?php endif; ?>
    <?php if ($zoneSync['changes'] > 0 && $zoneSync['allowed'] && !$zoneSync['blockers']): ?>
    <form method="post" action="/system/offers/freight/zone-plz-sync" class="wc-stack uk-margin-small-top" data-zone-plz-sync onsubmit="return confirm(<?= e(json_encode('PLZ von '.$zoneSync['changes'].' Zone(n) aus dem Zonenmodell in diese Matrix übernehmen? Die bisherigen PLZ dieser Zonen werden ersetzt; Preise bleiben unverändert.', JSON_UNESCAPED_UNICODE)) ?>);">
        <?= csrf_field() ?>
        <input type="hidden" name="offer_id" value="<?= (int)$offerId ?>">
        <input type="hidden" name="block_instance_id" value="<?= (int)$blockInstanceId ?>">
        <input type="hidden" name="tariff_set_id" value="<?= (int)$zoneSync['tariff_set_id'] ?>">
        <input type="hidden" name="revision" value="<?= e($zoneSync['revision']) ?>">
        <button class="uk-button w-primary" type="submit"><span uk-icon="refresh" aria-hidden="true"></span> PLZ aus Zonenmodell übernehmen (<?= (int)$zoneSync['changes'] ?> Zone<?= $zoneSync['changes'] === 1 ? '' : 'n' ?>)</button>
    </form>
    <?php elseif ($zoneSync['changes'] > 0): ?>
    <div class="uk-alert-warning uk-margin-small-top" role="status" data-zone-plz-blocked><?= e($zoneSync['blockers'][0] ?? 'Die Übernahme ist in diesem Arbeitsbereich nicht verfügbar.') ?></div>
    <?php else: ?>
    <p class="w-small w-muted uk-margin-small-top">PLZ der Matrix stimmen mit dem Zonenmodell überein; keine Übernahme nötig.</p>
    <?php endif; ?>
    <p class="w-small w-muted uk-margin-small-top">Übernommen werden nur die PLZ je Zonennummer in den Tarifsatz dieser Matrix. Preise, Zeilen und Zonennamen bleiben unverändert. Nur für Sysadmins sichtbar.</p>
    <?php elseif ($zoneModel): ?>
    <div class="wc-table-wrap">
        <table class="wc-table wc-table--responsive wc-table--auto">
            <thead><tr><th scope="col">Zone</th><th scope="col">Bezeichnung</th><th scope="col">PLZ-Bereiche</th></tr></thead>
            <tbody>
            <?php foreach ($freightZoneModel['zones'] as $zoneRow): ?>
                <tr>
                    <td data-label="Zone"><?= (int)$zoneRow['number'] ?></td>
                    <td data-label="Bezeichnung"><?= e($zoneRow['name']) ?></td>
                    <td data-label="PLZ-Bereiche"><?= $zoneRow['ranges'] ? e(implode(', ', $zoneRow['ranges'])) : '<span class="w-muted">Keine PLZ-Bereiche</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$freightZoneModel['zones']): ?>
                <tr><td colspan="3" data-label="Zonen" class="w-muted">Dieses Zonenmodell enthält keine Zonen.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($freightZoneModel['truncated']): ?><p class="w-small w-muted">Anzeige gekürzt; vollständige Liste in den Zonenmodell-Einstellungen.</p><?php endif; ?>
    <p class="w-small w-muted uk-margin-small-top">Die PLZ in der Matrix stammen vorrangig aus dem Tarifsatz; nur wenn dort keine hinterlegt sind, wird das Zonenmodell verwendet. Nur für Sysadmins sichtbar.</p>
    <?php endif; ?>
</div>
