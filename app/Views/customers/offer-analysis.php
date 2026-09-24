<?php
declare(strict_types=1);

use App\Admin\Ui;

$customerId = (int)$customer['id'];
$maxTotal = max(1, ...array_map(static fn(array $dataset): int => (int)$dataset['total'], $datasets));
$maxReason = 1;
foreach ($datasets as $dataset) {
    foreach ($dataset['reasons'] as $count) { $maxReason = max($maxReason, (int)$count); }
}
$percent = static fn(int $value, int $max): string => number_format($max > 0 ? $value / $max * 100 : 0, 2, '.', '');
$formatRate = static fn(float $value): string => number_format($value, 1, ',', '.').' %';
$rate = static fn(int $value, int $base): float => $base > 0 ? $value / $base * 100 : 0.0;
$analysisQuery = static function (array $changes = []) use ($customerId, $selection): string {
    return http_build_query(array_merge([
        'customer_id' => $customerId,
        'mode' => $selection['mode'],
        'year' => $selection['year'],
        'period' => $selection['period'],
        'compare_year' => $selection['compareYear'],
        'compare_period' => $selection['comparePeriod'],
    ], $changes));
};

page_start('Angebotsauswertung', (string)$customer['name'].' · versendete Angebote, Ergebnisse und Ablehnungsgründe');
?>
<link rel="stylesheet" href="/assets/admin/customer-offer-analysis.css?v=1">
<link rel="stylesheet" href="/assets/admin/customer-offer-analysis-percentages.css?v=1">

<div class="wc-offer-analysis__topbar">
    <div>
        <span class="wc-offer-analysis__eyebrow">Unternehmen</span>
        <strong><?= e((string)$customer['name']) ?></strong>
        <?php if (trim((string)($customer['main_customer_number'] ?? '')) !== ''): ?>
            <span class="w-muted">· <?= e((string)$customer['main_customer_number']) ?></span>
        <?php endif; ?>
    </div>
    <a class="wc-button wc-button--secondary" href="/system/customers/show?id=<?= $customerId ?>#customer-tab-offers"><span uk-icon="arrow-left"></span> Zurück zu den Angeboten</a>
</div>

<?php if (!$offersReady): ?>
    <div class="uk-alert-warning" uk-alert>Das Angebotsmodul ist noch nicht eingerichtet.</div>
<?php else: ?>
<form class="wc-card wc-offer-analysis__filters" method="get" action="/system/customers/offer-analysis">
    <input type="hidden" name="customer_id" value="<?= $customerId ?>">
    <div class="wc-offer-analysis__filter-grid">
        <label class="wc-field"><span class="wc-field__label">Auswertung</span><select class="uk-select" name="mode">
            <?php foreach ($selection['modeOptions'] as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $selection['mode'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="wc-field"><span class="wc-field__label">Zeitraum A · Jahr</span><select class="uk-select" name="year">
            <?php foreach ($years as $year): ?><option value="<?= $year ?>"<?= (int)$selection['year'] === $year ? ' selected' : '' ?>><?= $year ?></option><?php endforeach; ?>
        </select></label>
        <label class="wc-field"><span class="wc-field__label">Zeitraum A</span><select class="uk-select" name="period">
            <?php foreach ($selection['periodOptions'] as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $selection['period'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="wc-field"><span class="wc-field__label">Vergleich · Jahr</span><select class="uk-select" name="compare_year">
            <?php foreach ($years as $year): ?><option value="<?= $year ?>"<?= (int)$selection['compareYear'] === $year ? ' selected' : '' ?>><?= $year ?></option><?php endforeach; ?>
        </select></label>
        <label class="wc-field"><span class="wc-field__label">Vergleich · Zeitraum</span><select class="uk-select" name="compare_period">
            <?php foreach ($selection['periodOptions'] as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $selection['comparePeriod'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <div class="wc-field wc-offer-analysis__submit"><span class="wc-field__label">&nbsp;</span><button class="wc-button wc-button--primary" type="submit"><span uk-icon="search"></span> Auswerten</button></div>
    </div>
    <div class="wc-offer-analysis__shortcuts" aria-label="Schnellauswahl">
        <span>Schnellauswahl:</span>
        <a href="?<?= e($analysisQuery(['mode'=>'single','year'=>(int)date('Y'),'period'=>'year'])) ?>">Aktuelles Jahr</a>
        <a href="?<?= e($analysisQuery(['mode'=>'single','year'=>(int)date('Y')-1,'period'=>'year'])) ?>">Voriges Jahr</a>
        <?php foreach (['q1'=>'Q1','q2'=>'Q2','q3'=>'Q3','q4'=>'Q4'] as $value=>$label): ?><a href="?<?= e($analysisQuery(['mode'=>'single','period'=>$value])) ?>"><?= $label ?></a><?php endforeach; ?>
    </div>
</form>

<div class="wc-offer-analysis__note"><span uk-icon="info"></span><span>Grundlage sind Angebote ab Versandzeitpunkt; Entwürfe sowie lediglich angelegte oder freigegebene Angebote sind ausgeschlossen. Die Quote bezieht sich auf alle versendeten Angebote des gewählten Zeitraums.</span></div>

<section class="wc-offer-analysis__kpis" aria-label="Kennzahlen">
    <?php foreach ($datasets as $dataset): ?>
        <article class="wc-card wc-offer-analysis__kpi-group">
            <h2><?= e((string)$dataset['label']) ?></h2>
            <?php if ((int)$dataset['total'] === 0): ?>
                <p class="w-muted">Für diesen Kunden wurden in diesem Zeitraum keine versendeten Angebote gefunden. Umsatzeinträge werden hier nicht ausgewertet.</p>
            <?php endif; ?>
            <div class="wc-offer-analysis__kpi-grid">
                <div><span>Versendet</span><strong><?= (int)$dataset['total'] ?></strong><small><?= $formatRate((int)$dataset['total'] > 0 ? 100.0 : 0.0) ?> · Vergleichsbasis</small></div>
                <div class="is-won"><span>Gewonnen</span><strong><?= (int)$dataset['won'] ?></strong><small><?= $formatRate((float)$dataset['wonRate']) ?> von versendet</small></div>
                <div class="is-lost"><span>Verloren</span><strong><?= (int)$dataset['lost'] ?></strong><small><?= $formatRate((float)$dataset['lostRate']) ?> von versendet</small></div>
                <div><span>Sonstige/offen</span><strong><?= (int)$dataset['open'] ?></strong><small><?= $formatRate($rate((int)$dataset['open'], (int)$dataset['total'])) ?> von versendet</small></div>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<section class="wc-card wc-offer-analysis__section" aria-labelledby="offerDecisionTitle">
    <div class="wc-offer-analysis__section-head"><div><span class="wc-offer-analysis__eyebrow">Ergebnisvergleich</span><h2 id="offerDecisionTitle">Gewonnen / verloren</h2></div><span class="w-muted">Nur bereits entschiedene Angebote</span></div>
    <div class="wc-offer-analysis__pies">
        <?php foreach ($datasets as $dataset): $wonAngle = $dataset['decided'] > 0 ? (float)$dataset['wonDecisionRate'] * 3.6 : 0; ?>
            <article class="wc-offer-analysis__pie-card">
                <h3><?= e((string)$dataset['label']) ?></h3>
                <?php if ((int)$dataset['decided'] > 0): ?>
                    <div class="wc-offer-analysis__pie" style="--wc-won-angle:<?= number_format($wonAngle, 2, '.', '') ?>deg" role="img" aria-label="<?= (int)$dataset['won'] ?> gewonnen und <?= (int)$dataset['lost'] ?> verloren">
                        <span><strong><?= (int)$dataset['decided'] ?></strong><small>entschieden</small></span>
                    </div>
                <?php else: ?>
                    <div class="wc-offer-analysis__pie is-empty"><span><strong>0</strong><small>entschieden</small></span></div>
                <?php endif; ?>
                <div class="wc-offer-analysis__legend">
                    <span><i class="is-won"></i>Gewonnen <strong><?= (int)$dataset['won'] ?> · <?= $formatRate($rate((int)$dataset['won'], (int)$dataset['decided'])) ?></strong></span>
                    <span><i class="is-lost"></i>Verloren <strong><?= (int)$dataset['lost'] ?> · <?= $formatRate($rate((int)$dataset['lost'], (int)$dataset['decided'])) ?></strong></span>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="wc-card wc-offer-analysis__section" aria-labelledby="offerVolumeTitle">
    <div class="wc-offer-analysis__section-head"><div><span class="wc-offer-analysis__eyebrow">Balkendiagramm</span><h2 id="offerVolumeTitle">Angebote im Zeitraum</h2></div><span class="w-muted">Einheitliche Skala: 0–<?= $maxTotal ?></span></div>
    <div class="wc-offer-analysis__bar-groups">
        <?php foreach ($datasets as $dataset): ?>
            <article><h3><?= e((string)$dataset['label']) ?></h3>
                <?php foreach ([['Versendet','total','is-total'],['Gewonnen','won','is-won'],['Verloren','lost','is-lost']] as [$label,$key,$class]): ?>
                    <div class="wc-offer-analysis__bar-row"><span><?= $label ?></span><div><i class="<?= $class ?>" style="--wc-bar-width:<?= $percent((int)$dataset[$key], $maxTotal) ?>%"></i></div><strong><?= (int)$dataset[$key] ?> · <?= $formatRate($key === 'total' ? ((int)$dataset['total'] > 0 ? 100.0 : 0.0) : $rate((int)$dataset[$key], (int)$dataset['total'])) ?></strong></div>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="wc-card wc-offer-analysis__section" aria-labelledby="offerReasonsTitle">
    <div class="wc-offer-analysis__section-head"><div><span class="wc-offer-analysis__eyebrow">Balkendiagramm</span><h2 id="offerReasonsTitle">Verloren nach Grund</h2></div><span class="w-muted">Erfasste Ablehnungsgründe</span></div>
    <?php if (!$reasonLabels): ?>
        <div class="w-empty">Im gewählten Zeitraum gibt es keine verlorenen Angebote.</div>
    <?php else: ?>
        <div class="wc-offer-analysis__reason-list">
            <?php foreach ($reasonLabels as $reason): ?>
                <article><h3><?= e($reason) ?></h3>
                    <?php foreach ($datasets as $dataset): $count = (int)($dataset['reasons'][$reason] ?? 0); ?>
                        <div class="wc-offer-analysis__bar-row"><span><?= e((string)$dataset['label']) ?></span><div><i class="is-reason" style="--wc-bar-width:<?= $percent($count, $maxReason) ?>%"></i></div><strong><?= $count ?> · <?= $formatRate($rate($count, (int)$dataset['lost'])) ?></strong></div>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php page_end(); ?>
