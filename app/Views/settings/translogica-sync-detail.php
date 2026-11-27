<?php

declare(strict_types=1);

/**
 * Aufklappbare Detailzeile eines Translogica-Abgleichseintrags (Nutzerauftrag 19.11.2026):
 * je Adresspaar Feld | Translogica | WeConnect (Hauptadresse zusätzlich VIES), gleiche Felder in derselben Zeile, darunter die Ansprechpartner.
 * Eingebunden aus translogica-sync.php; erwartet $p (Payload), $row, $country, optional $euCountries (EU-Länder WeConnect).
 *
 * @var array $p @var array $row @var callable $country
 */
$details = is_array($p['details'] ?? null) ? $p['details'] : null;
$value = static fn(mixed $v): string => trim((string)$v) === '' ? '—' : (string)$v;

// TL-Adressen: vollständig ab dem ersten Testlauf mit Detaildaten, sonst aus der bisherigen Kurzfassung.
$tlAddresses = [];
if ($details !== null) {
    $tlAddresses = $details['tl'] ?? [];
} else {
    if (!empty($p['main'])) $tlAddresses[] = ['role' => 'main'] + $p['main'];
    foreach (($p['branches'] ?? []) as $branch) {
        if (($branch['role'] ?? '') === 'wc_main') continue;
        if (($branch['role'] ?? '') === 'tl_main' && !empty($p['main'])) continue;
        $tlAddresses[] = ['role' => 'branch'] + (array)($branch['tl'] ?? []);
    }
}
$wcCustomer = $details['wc'] ?? null;
?>
<div class="wc-tl-sync__detail-body">
    <?php if ($details === null): ?><p class="w-small w-muted wc-tl-sync__detail-note">Dieser Testlauf enthält nur die Kurzfassung. Alle Details (Ansprechpartner, Zahlungsfelder, FiBu-Status, WeConnect-Stand) zeigt der nächste Testlauf.</p><?php endif; ?>
    <?php
    // Feldweise Gegenüberstellung je Adresspaar (Nutzerauftrag 19.11.2026): gleiche Felder in derselben Zeile.
    $addressPairs = \App\Services\TranslogicaSyncComparison::addressPairs($tlAddresses, $wcCustomer);
    $pairTitle = ['main' => 'Hauptadresse', 'branch' => 'Niederlassung (verrechnet)', 'other' => 'Weitere TL-Adresse ohne Rechnung (nicht übernommen)'];
    $pairBadge = ['both' => ['in beiden', 'success'], 'tl_only' => ['nur TL', 'warning'], 'wc_only' => ['nur WeConnect', 'neutral']];
    ?>
    <h3 class="wc-tl-sync__detail-title">Translogica · TL-Nr. <?= e((string)$row['tl_customer_no']) ?> ↔ WeConnect</h3>
    <?php if ($details !== null && !empty($details['wc_candidates'])): ?>
        <p class="w-small">Mehrere Unternehmen zugeordnet:</p>
        <ul class="wc-tl-sync__diff"><?php foreach ($details['wc_candidates'] as $candidate): ?><li><a href="<?= e('/system/customers/show?id='.(int)$candidate['id']) ?>" target="_blank" rel="noopener"><?= e((string)$candidate['name']) ?></a> (ID <?= (int)$candidate['id'] ?>)</li><?php endforeach; ?></ul>
    <?php elseif ($wcCustomer === null): ?>
        <p class="w-small w-muted">Kein Unternehmen in WeConnect zugeordnet<?= $details === null && !empty($p['wc_customer']) ? ' (Daten erst ab dem nächsten Testlauf)' : '' ?>.</p>
    <?php endif; ?>
    <?php if ($addressPairs === []): ?><p class="w-small w-muted">Keine Adressdaten gespeichert.</p><?php endif; ?>
    <?php
    // VIES-Spalte nur bei der Hauptadresse (Nutzerauftrag 19.11.2026): VIES ist maßgeblich, sofern eine zerlegte Adresse vorliegt.
    $viesData = is_array($p['vies'] ?? null) ? $p['vies'] : ['status' => 'none'];
    $viesStatusText = static function (array $v): string {
        return match ((string)($v['status'] ?? 'none')) {
            'ok' => is_array($v['fields'] ?? null) ? 'VIES maßgeblich: Abweichungen von VIES markiert' : 'VIES: '.(string)($v['address'] ?? '').' (Felder ab dem nächsten Testlauf)',
            'pending' => 'VIES-Prüfung ausstehend: Markierung Translogica ↔ WeConnect',
            'unparsed' => 'VIES-Adresse nicht zerlegbar ('.(string)($v['address'] ?? '').'): Markierung Translogica ↔ WeConnect',
            'invalid' => 'UID laut VIES ungültig',
            'no_address' => 'VIES ohne Adresse: Markierung Translogica ↔ WeConnect',
            default => 'Keine VIES-Adresse (DE/ES/Drittland bzw. keine UID): Markierung Translogica ↔ WeConnect',
        };
    };
    ?>
    <?php foreach ($addressPairs as $pairIndex => $addressPair):
        [$badgeLabel, $badgeTone] = $pairBadge[$addressPair['status']];
        $withVies = $addressPair['kind'] === 'main';
        $fieldRows = \App\Services\TranslogicaSyncComparison::fieldRows($addressPair, (string)$row['tl_customer_no'], $withVies ? $viesData : null, $euCountries ?? null);
        $diffCount = count(array_filter($fieldRows, static fn(array $r): bool => $r['different']));
        $mark = static fn(string $t, bool $changed): string => $changed ? '<mark class="wc-tl-sync__changed">'.e($value($t)).'</mark>' : e($value($t));
    ?>
        <section class="wc-tl-sync__compare" aria-label="<?= e($pairTitle[$addressPair['role']] ?? 'Adresse') ?>">
            <div class="wc-tl-sync__compare-head">
                <h4 class="wc-tl-sync__detail-subtitle"><?= e($addressPair['kind'] === 'main' ? 'Hauptadresse' : ($addressPair['tl'] === null ? 'Niederlassung' : ($pairTitle[$addressPair['role']] ?? 'Adresse'))) ?></h4>
                <?= \App\Admin\Ui::badge($badgeLabel, $badgeTone) ?>
                <?php if ($diffCount > 0): ?><span class="w-small"><?= $diffCount ?> Abweichung<?= $diffCount === 1 ? '' : 'en' ?></span><?php endif; ?>
                <?php if ($addressPair['kind'] === 'main' && $wcCustomer !== null): ?><a class="w-small" href="<?= e('/system/customers/show?id='.(int)$wcCustomer['id']) ?>" target="_blank" rel="noopener">Unternehmen öffnen</a><?php endif; ?>
            </div>
            <?php if ($withVies): ?><p class="w-small w-muted wc-tl-sync__compare-note"><?= e($viesStatusText($viesData)) ?></p><?php endif; ?>
            <div class="wc-tl-sync__compare-table<?= $withVies ? ' wc-tl-sync__compare-table--vies' : '' ?>" role="table" aria-label="Felder Translogica<?= $withVies ? ', WeConnect und VIES' : ' und WeConnect' ?>">
                <div class="wc-tl-sync__compare-row wc-tl-sync__compare-row--head" role="row"><span role="columnheader">Feld</span><span role="columnheader">Translogica</span><span role="columnheader">WeConnect</span><?php if ($withVies): ?><span role="columnheader">VIES</span><?php endif; ?></div>
                <?php foreach ($fieldRows as $fieldRow): ?>
                    <div class="wc-tl-sync__compare-row<?= $fieldRow['different'] ? ' is-different' : '' ?>" role="row">
                        <span role="rowheader" class="wc-tl-sync__compare-label"><?= e($fieldRow['label']) ?></span>
                        <span role="cell" data-label="Translogica"><?= $mark($fieldRow['tl'], $fieldRow['tl_diff']) ?></span>
                        <span role="cell" data-label="WeConnect"><?= $mark($fieldRow['wc'], $fieldRow['wc_diff']) ?></span>
                        <?php if ($withVies): ?><span role="cell" data-label="VIES"><?= e($value((string)$fieldRow['vies'])) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if ($details !== null):
        $pairs = \App\Services\TranslogicaSyncComparison::contactPairs((array)($details['tl'] ?? []), (array)($wcCustomer['contacts'] ?? []));
        $pairStatus = ['both' => ['in beiden', 'success'], 'tl_only' => ['nur TL', 'warning'], 'wc_only' => ['nur WeConnect', 'neutral']];
        $pairCounts = array_count_values(array_column($pairs, 'status'));
        $cell = static function (?array $c, array $different, array $addresses) use ($value): string {
            if ($c === null) return '<span class="w-muted">—</span>';
            $mark = static fn(string $field, string $text): string => in_array($field, $different, true) ? '<mark class="wc-tl-sync__changed">'.e($text).'</mark>' : e($text);
            $lines = ['<strong>'.$mark('name', $value(trim((string)($c['first_name'] ?? '').' '.(string)($c['last_name'] ?? '')))).'</strong>'];
            $extra = array_filter([(string)($c['position'] ?? ''), (string)($c['responsible_for'] ?? ''), (string)($c['department'] ?? '')], static fn(string $s): bool => trim($s) !== '');
            if ($extra !== []) $lines[] = '<span class="w-muted">'.e(implode(' · ', $extra)).'</span>';
            // Anrede, Titel, Sprache und Zuständigkeiten (Nutzerentscheidung 19.11.2026).
            $person = array_filter([ucfirst((string)($c['salutation'] ?? '')), (string)($c['title'] ?? ''), \App\Services\ContactLanguageCatalog::name($c['language_code'] ?? '')], static fn(string $s): bool => trim($s) !== '');
            if ($person !== []) $lines[] = '<span class="w-muted">'.e(implode(' · ', $person)).'</span>';
            $flags = array_values(array_filter(\App\Services\TranslogicaContactFill::FLAGS, static fn(string $f): bool => in_array($f, (array)($c['flags'] ?? []), true) || (int)($c[$f] ?? 0) === 1));
            if ($flags !== []) $lines[] = '<span class="w-muted">Zuständig: '.e(implode(', ', array_map(static fn(string $f): string => \App\Services\TranslogicaContactFill::LABELS[$f], $flags))).'</span>';
            foreach (['email' => 'E-Mail', 'email_2' => 'E-Mail 2', 'phone' => 'Tel.', 'mobile' => 'Mobil', 'phone_private' => 'Privat', 'phone_2' => 'Tel. 2'] as $field => $label) {
                $text = (string)($c[$field] ?? '');
                if ($text !== '' || in_array($field, $different, true)) $lines[] = '<span class="w-muted">'.e($label).'</span> '.$mark($field, $value($text));
            }
            if ($addresses !== []) $lines[] = '<span class="w-muted">Adresse: '.e(implode('; ', $addresses)).'</span>';
            return implode('<br>', $lines);
        };
        // Geplante Auffüllung bzw. Neuanlage (Nutzerentscheidung 19.11.2026) und Abweichungen für das Info-Feld des
        // Ansprechpartners mit „Übernehmen / Ablehnen“ (Nutzerentscheidung 20.11.2026).
        $branchLabels = [];
        foreach ((array)($wcCustomer['branches'] ?? []) as $wcBranch) {
            $branchLabels[(int)($wcBranch['id'] ?? 0)] = implode(', ', array_filter([trim((string)($wcBranch['name'] ?? '')), (string)($wcBranch['city'] ?? '')], static fn(string $s): bool => $s !== ''));
        }
        $planCell = static function (array $pair) use ($branchLabels): string {
            $plan = (array)($pair['plan'] ?? []);
            $fill = (array)($plan['fill'] ?? []);
            $differences = (array)($plan['differences'] ?? []);
            if ($fill === [] && $differences === []) return '';
            $html = '';
            if ($fill !== []) {
                $items = [];
                foreach ($fill as $field => $fieldValue) {
                    $text = \App\Services\TranslogicaContactFill::LABELS[$field].': '.\App\Services\TranslogicaContactFill::display((string)$field, $fieldValue, $branchLabels);
                    if (in_array($field, (array)($plan['not_international'] ?? []), true)) $text .= ' (nicht international)';
                    $items[] = '<li>'.e($text).'</li>';
                }
                $html .= '<div class="w-small">'.($pair['status'] === 'tl_only' ? 'wird angelegt mit' : 'wird ergänzt').':</div><ul class="wc-tl-sync__diff">'.implode('', $items).'</ul>';
            }
            if ($differences !== []) {
                $items = [];
                foreach ($differences as $field => $difference) {
                    $items[] = '<li>'.e(\App\Services\TranslogicaContactFill::LABELS[$field].': '.(string)($difference['text'] ?? '')).'</li>';
                }
                $html .= '<div class="w-small">Abweichung zur Prüfung (Übernehmen / Ablehnen):</div><ul class="wc-tl-sync__diff">'.implode('', $items).'</ul>';
            }
            return $html;
        };
    ?>
        <section class="wc-tl-sync__contacts" aria-label="Ansprechpartner">
            <h3 class="wc-tl-sync__detail-title">Ansprechpartner
                <span class="w-small w-muted"><?= (int)($pairCounts['both'] ?? 0) ?> in beiden · <?= (int)($pairCounts['tl_only'] ?? 0) ?> nur TL · <?= (int)($pairCounts['wc_only'] ?? 0) ?> nur WeConnect</span>
            </h3>
            <?php if ($pairs === []): ?><p class="w-small w-muted">Keine Ansprechpartner in Translogica und WeConnect.</p><?php else: ?>
                <div class="wc-tl-sync__contact-list" role="table" aria-label="Ansprechpartner Translogica und WeConnect">
                    <div class="wc-tl-sync__contact-row wc-tl-sync__contact-row--head" role="row">
                        <span role="columnheader">Translogica</span><span role="columnheader">WeConnect</span><span role="columnheader">Abgleich</span>
                    </div>
                    <?php foreach ($pairs as $pair): [$statusLabel, $statusTone] = $pairStatus[$pair['status']]; ?>
                        <div class="wc-tl-sync__contact-row" role="row">
                            <div role="cell" data-label="Translogica"><?= $cell($pair['tl'], $pair['different'], $pair['addresses']) ?></div>
                            <div role="cell" data-label="WeConnect"><?= $cell($pair['wc'], $pair['different'], []) ?></div>
                            <div role="cell" data-label="Abgleich"><?= \App\Admin\Ui::badge($statusLabel, $statusTone) ?><?php if ($pair['different'] !== []): ?><div class="w-small">abweichend: <?= e(implode(', ', array_map(static fn(string $f): string => ['name' => 'Name', 'email' => 'E-Mail', 'phone' => 'Telefon', 'mobile' => 'Mobil'][$f], $pair['different']))) ?></div><?php endif; ?><?= $planCell($pair) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
