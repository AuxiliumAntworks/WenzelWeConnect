<?php declare(strict_types=1);
/* Einstellungen → „Projekt- u. Sondertransporte“ (Nutzerentscheidung 26.11.2026): globaler Katalog. */
use App\Services\SpecialTransportOfferService as Service;

page_start('Projekt- u. Sondertransporte', 'Katalog der Leistungen in und außerhalb der Frachtpauschale, gilt für alle Mandanten');
alert_saved();
$view = new \App\Views\ViewRenderer();
$asset = static fn(string $file): string => '/assets/admin/'.$file.'?v='.substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/'.$file) ?: '', 0, 12);
?>
<link rel="stylesheet" href="<?= e($asset('special-transport.css')) ?>">
<?php if ($error !== '' && $errorField === ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$blocks): ?>
<section class="wc-section"><div class="wc-section__body"><p>Der Baustein „Projekt- u. Sondertransporte“ ist noch nicht vorhanden (Migration 560).</p></div></section>
<?php else: ?>
<?php if (count($blocks) > 1): ?>
<section class="wc-section" aria-labelledby="specialTransportBlockHeading">
    <header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="specialTransportBlockHeading">Baustein</h2></div></header>
    <div class="wc-section__body">
        <form method="get" action="/system/settings/special-transport" class="wc-form-grid">
            <div class="wc-field"><label for="specialTransportBlock">Baustein</label><select class="uk-select" id="specialTransportBlock" name="block_id">
                <?php foreach ($blocks as $block): ?><option value="<?= (int)$block['id'] ?>"<?= (int)($selectedBlock['id'] ?? 0) === (int)$block['id'] ? ' selected' : '' ?>><?= e($block['name'].(empty($block['is_active']) ? ' (inaktiv)' : '')) ?></option><?php endforeach; ?>
            </select></div>
            <div class="wc-actions"><button class="wc-button wc-button--secondary" type="submit">Anzeigen</button></div>
        </form>
    </div>
</section>
<?php endif; ?>
<?php if ($selectedBlock): ?>
<form method="post" action="/system/settings/special-transport" class="wc-stack wc-stack--vertical" data-special-transport-form data-special-transport-catalog>
    <?= csrf_field() ?>
    <input type="hidden" name="block_id" value="<?= (int)$selectedBlock['id'] ?>">
    <input type="hidden" name="revision" value="<?= e($revision) ?>">
    <input type="hidden" name="special_transport_catalog_present" value="1">
    <?php if ($error !== '' && $errorField !== ''): ?><div class="uk-alert-danger" role="alert" data-special-transport-error><?= e($error) ?></div><?php endif; ?>
    <?php $units = Service::units($catalog['units'] ?? null); ?>
    <?php foreach (array_keys(Service::LISTS) as $list): ?>
    <?= $view->render('offers/special-transport/items', ['list' => $list, 'items' => $catalog[$list] ?? [], 'name' => 'special_transport_catalog['.$list.']', 'catalog' => true, 'units' => $units, 'errorField' => $errorField, 'error' => $error]) ?>
    <?php endforeach; ?>
    <?= $view->render('offers/special-transport/units', ['units' => is_array($catalog['units'] ?? null) ? $catalog['units'] : $units, 'errorField' => $errorField, 'error' => $error]) ?>
    <div class="wc-actions"><button class="wc-button wc-button--primary" type="submit"><span uk-icon="check" aria-hidden="true"></span> Katalog speichern</button></div>
    <script src="<?= e($asset('special-transport.js')) ?>"></script>
</form>
<?php endif; ?>
<?php endif; page_end();
