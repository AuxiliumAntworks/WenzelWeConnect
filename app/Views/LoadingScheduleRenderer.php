<?php
declare(strict_types=1);
namespace App\Views;
final class LoadingScheduleRenderer
{
    public static function editor(?string $json, string $legacyFrom = '', string $legacyTo = ''): string {
    $schedule=\App\Services\LoadingScheduleService::normalize((string)$json, $legacyFrom, $legacyTo);
    ob_start(); ?>
    <div class="w-loading-schedule-editor" data-loading-schedule-editor>
        <?php foreach (\App\Services\LoadingScheduleService::days() as $day=>$label): $windows=$schedule[$day] ?? [['from'=>'','to'=>'']]; ?>
            <div class="w-loading-schedule-day" data-loading-day="<?= e($day) ?>">
                <strong><?= e($label) ?></strong>
                <div class="w-loading-schedule-windows" data-loading-windows>
                    <?php foreach ($windows as $window): ?>
                        <div class="w-loading-schedule-window"><input class="uk-input" type="time" step="900" name="default_loading_schedule[<?= e($day) ?>][from][]" value="<?= e((string)($window['from'] ?? '')) ?>" aria-label="<?= e($label) ?> von"><span>bis</span><input class="uk-input" type="time" step="900" name="default_loading_schedule[<?= e($day) ?>][to][]" value="<?= e((string)($window['to'] ?? '')) ?>" aria-label="<?= e($label) ?> bis"><button class="uk-button uk-button-default uk-button-small" type="button" data-loading-remove title="Zeitfenster entfernen" aria-label="Zeitfenster entfernen"><span uk-icon="trash"></span></button></div>
                    <?php endforeach; ?>
                </div>
                <button class="uk-button uk-button-default uk-button-small" type="button" data-loading-add><span uk-icon="plus"></span> Zeitfenster</button>
            </div>
        <?php endforeach; ?>
    </div>
    <style>.w-loading-schedule-editor{display:grid;gap:10px}.w-loading-schedule-day{display:grid;grid-template-columns:105px minmax(0,1fr) auto;gap:10px;align-items:start;padding:10px 0;border-bottom:1px solid #e5e9ef}.w-loading-schedule-day>strong{padding-top:10px}.w-loading-schedule-windows{display:grid;gap:8px}.w-loading-schedule-window{display:grid;grid-template-columns:minmax(105px,1fr) auto minmax(105px,1fr) auto;gap:8px;align-items:center}.w-loading-schedule-window>span{color:#657084;font-size:.82rem}@media(max-width:700px){.w-loading-schedule-day{grid-template-columns:1fr}.w-loading-schedule-day>strong{padding-top:0}.w-loading-schedule-window{grid-template-columns:1fr auto 1fr auto}}</style>
    <script src="/assets/admin/loading-schedule.js?v=1"></script>
    <?php return (string)ob_get_clean();
}
}
