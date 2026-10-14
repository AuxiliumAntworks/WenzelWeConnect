<?php
use App\Admin\Ui;

/** @var array<string,string> $settings */
/** @var array<int,array{label:string,key:string,value:string,role:string}> $tokens */
/** @var array<string,string> $actionColors */
/** @var array{style:string,alignment:string,size:string} $tabDesign */

$nameTag = static function (string $name, string $code = ''): string {
    $codeHtml = $code !== '' ? '<code>'.e($code).'</code>' : '';
    return '<div class="w-element-name"><span>'.e($name).'</span>'.$codeHtml.'</div>';
};

\page_start('Design-Musterseite', 'Referenzseite fuer benannte UI-Bereiche und Komponenten.');
require __DIR__.'/../tenancy/design-parameter-toolbar.php';
?>
<link rel="stylesheet" href="/assets/admin/design-patterns.css?v=6">
<?php if(!empty($tenantDesign)): extract($tenantDesign, EXTR_SKIP); require dirname(__DIR__).'/tenancy/design-nav.php'; endif; ?>
<div class="w-design-patterns">
    <div class="w-actionbar w-design-patterns__top">
        <div>
            <h2 class="w-card-title">Design-Bereich</h2>
            <p class="w-card-subtitle">Diese Musterseite schreibt die Begriffe und die visuelle Referenz fuer neue und migrierte Oberflaechen fest.</p>
        </div>
        <div class="w-actions">
            <?php if (empty($tenantDesign) || !empty($tenantDesign['canEditDesign']) || empty($tenantDesign['patternsOnly'])): ?>
            <?= Ui::button('Designwerte', !empty($tenantDesign)?'/system/settings/tenant-design?'.http_build_query(['scope'=>$scope]+($draftId?['draft'=>$draftId]:[])):'/system/settings/design', 'secondary', 'paint-bucket') ?>
            <?php endif; ?>
            <?php if (\App\Auth\Auth::can('settings.design')): ?>
            <?= Ui::button('Design-System', '/system/settings/design-system', 'secondary', 'thumbnails') ?>
            <?= Ui::button('Aktionsfarben', '/system/settings/project-colors', 'secondary', 'paint-bucket') ?>
            <?php endif; ?>
        </div>
    </div>

    <section class="wc-card" id="bereich-namen">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Namenssystem</h2>
                <p class="wc-card__subtitle">Diese Begriffe sind die verbindliche Sprache fuer Abstimmung, Umsetzung und Review.</p>
            </div>
            <?= Ui::badge('Vokabular', 'primary', 'tag') ?>
        </div>
        <div class="w-name-system-grid">
            <div><?= $nameTag('Bereich', 'area') ?><strong>Großer fachlicher UI-Abschnitt</strong><span>z. B. Seitenkopf, Formulare, Daten, Zustaende.</span></div>
            <div><?= $nameTag('Element', 'element') ?><strong>Ein einzelner Baustein</strong><span>z. B. Button, Textfeld, Badge, Tabelle.</span></div>
            <div><?= $nameTag('Variante', 'variant') ?><strong>Ausprägung eines Elements</strong><span>z. B. Primary Button, Warning Alert, Empty-State.</span></div>
            <div><?= $nameTag('Zustand', 'state') ?><strong>Interaktions- oder Datenzustand</strong><span>z. B. aktiv, deaktiviert, Fehler, leer, ladend.</span></div>
            <div><?= $nameTag('Waehrungswert', 'currency.value') ?><strong>Betrag mit Symbol</strong><span>Im UI bevorzugt `€` statt `EUR`, wenn ein Symbol ausreicht.</span></div>
        </div>
    </section>

    <nav class="w-design-jump" aria-label="Designbereiche">
        <a href="#bereich-namen">Namen</a>
        <a href="#bereich-token">Definitionen</a>
        <a href="#bereich-header">Header</a>
        <a href="#bereich-aktionen">Buttons</a>
        <a href="#bereich-fokus">Fokusbereich</a>
        <a href="#bereich-formulare">Formulare</a>
        <a href="#bereich-tabs-filter">Tabs & Filter</a>
        <a href="#bereich-paginierung">Paginierung</a>
        <a href="#bereich-tabellenkopf">Tabellenköpfe</a>
        <a href="#bereich-daten">Daten</a>
        <a href="#bereich-diagramme">Diagramme</a>
        <a href="#bereich-pdf">PDF</a>
        <a href="#bereich-zustaende">Zustaende</a>
        <a href="#bereich-public">Public Hero</a>
    </nav>

    <section class="wc-card" id="bereich-token">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Design-Definitionen</h2>
                <p class="wc-card__subtitle"><?= !empty($tenantDesign)?'Vorschau des ausgewählten Mandantendesigns; Status- und Aktionsfarben bleiben gemeinsam definiert.':'Quelle ist Layout::settings() mit Designwerten und globalen Aktionsfarben.' ?></p>
            </div>
            <div class="wc-actions">
                <?= Ui::badge('SOLL: /system/offers/', 'primary', 'check') ?>
                <?= Ui::badge('SOLL: /system/leads/edit', 'primary', 'check') ?>
            </div>
        </div>
        <div class="w-design-token-grid">
            <?php foreach ($tokens as $token): ?>
                <div class="w-design-token">
                    <?= $nameTag('Design-Token', $token['key']) ?>
                    <span class="w-design-token__swatch" style="background: <?= e($token['value']) ?>"></span>
                    <div>
                        <strong><?= e($token['label']) ?></strong>
                        <code><?= e($token['key']) ?> · <?= e($token['value']) ?></code>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="wc-card" id="bereich-header">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Seitenkopf</h2>
                <p class="wc-card__subtitle">Der Admin-Standard ist ein kompakter Arbeitskopf wie in der Angebotsuebersicht.</p>
            </div>
            <?= Ui::badge('Admin-Standard', 'success', 'check') ?>
        </div>
        <div class="w-pattern-page-head">
            <?= $nameTag('Seitenkopf', 'page-header') ?>
            <div>
                <?= $nameTag('Kicker', 'page-kicker') ?>
                <div class="w-pattern-kicker">Angebote</div>
                <?= $nameTag('Seitentitel', 'page-title') ?>
                <h1>Angebotsuebersicht</h1>
                <?= $nameTag('Seitenuntertitel', 'page-subtitle') ?>
                <p>Offene, versendete und archivierte Angebote filtern und bearbeiten.</p>
            </div>
            <div class="w-actions">
                <?= $nameTag('Header-Aktionsgruppe', 'page-actions') ?>
                <?= $nameTag('Primaerbutton', 'button.primary') ?>
                <?= Ui::button('Neues Angebot', '', 'primary', 'plus-circle') ?>
                <?= $nameTag('Sekundaerbutton', 'button.secondary') ?>
                <?= Ui::button('Export', '', 'secondary', 'download') ?>
            </div>
        </div>
    </section>

    <section class="wc-card" id="bereich-aktionen">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Aktionen und Buttons</h2>
                <p class="wc-card__subtitle">Eine primaere Aktion pro Kontext; weitere Befehle bleiben sekundär oder iconisch.</p>
            </div>
        </div>
        <div class="w-pattern-grid w-pattern-grid--two">
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Buttons', 'button-group') ?>
                <h3>Buttons</h3>
                <div class="wc-stack">
                    <?= $nameTag('Primaerbutton', 'button.primary') ?>
                    <?= Ui::button('Speichern', '', 'primary', 'check') ?>
                    <?= $nameTag('Sekundaerbutton', 'button.secondary') ?>
                    <?= Ui::button('Bearbeiten', '', 'secondary', 'pencil') ?>
                    <?= $nameTag('Gefahrenbutton', 'button.danger') ?>
                    <?= Ui::button('Loeschen', '', 'danger', 'trash') ?>
                    <?= $nameTag('Ghost Button', 'button.ghost') ?>
                    <?= Ui::button('Mehr', '', 'ghost', 'more') ?>
                    <?= $nameTag('Deaktivierter Button', 'button.disabled') ?>
                    <?= Ui::button('Deaktiviert', '', 'secondary', 'ban', ['disabled' => true]) ?>
                </div>
            </div>
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Aktionsfarben', 'action-colors') ?>
                <h3>Aktionsfarben</h3>
                <div class="w-design-action-colors">
                    <div><?= $nameTag('Positive Aktionsfarbe', 'action.positive') ?><span style="background: <?= e($actionColors['positive']) ?>"></span><strong>Annehmen</strong><code><?= e($actionColors['positive']) ?></code></div>
                    <div><?= $nameTag('Review-Aktionsfarbe', 'action.review') ?><span style="background: <?= e($actionColors['review']) ?>"></span><strong>Aenderung</strong><code><?= e($actionColors['review']) ?></code></div>
                    <div><?= $nameTag('Negative Aktionsfarbe', 'action.negative') ?><span style="background: <?= e($actionColors['negative']) ?>"></span><strong>Ablehnen</strong><code><?= e($actionColors['negative']) ?></code></div>
                </div>
                <div class="wc-stack uk-margin-small-top">
                    <?= $nameTag('Aktionsbadge positiv', 'action-badge.positive') ?>
                    <?= Ui::actionBadge('Annehmen', 'positive', 'check') ?>
                    <?= $nameTag('Aktionsbadge Review', 'action-badge.review') ?>
                    <?= Ui::actionBadge('Aenderung anfordern', 'review', 'pencil') ?>
                    <?= $nameTag('Aktionsbadge negativ', 'action-badge.negative') ?>
                    <?= Ui::actionBadge('Ablehnen', 'negative', 'close') ?>
                </div>
            </div>
        </div>
        <div class="uk-margin-top">
            <?= $nameTag('Detailseiten-Aktionsfläche', 'detail.action-surface') ?>
            <section class="w-offer-action-surface tone-info" aria-label="Muster Aktionsbereich">
                <div class="w-offer-action-surface__head">
                    <div class="w-offer-action-surface__identity">
                        <span class="w-offer-action-surface__icon"><span uk-icon="bolt"></span></span>
                        <div>
                            <span class="w-offer-action-surface__eyebrow">Detailseite</span>
                            <h2>Aktionsbereich</h2>
                            <div class="w-offer-action-surface__chips">
                                <span class="w-offer-action-chip is-open"><span uk-icon="tag"></span>Status: aktiv</span>
                                <span class="w-offer-action-chip is-approval"><span uk-icon="info"></span>Kontext bereit</span>
                            </div>
                        </div>
                    </div>
                    <div class="w-offer-action-status">
                        <label>Primaere Aktion</label>
                        <div>
                            <a class="uk-button w-primary" href="#"><span uk-icon="plus"></span><span> Neu anlegen</span></a>
                            <a class="uk-button uk-button-default" href="#"><span uk-icon="pencil"></span><span> Bearbeiten</span></a>
                        </div>
                    </div>
                </div>
                <div class="w-offer-action-groups-compact">
                    <div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="file-edit"></span><span>Bearbeitung</span></div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button is-primary" href="#"><span uk-icon="check"></span><span>Hauptaktion</span></a><a class="w-offer-action-button" href="#"><span uk-icon="list"></span><span>Uebersicht</span></a></div></div>
                    <div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="search"></span><span>Pruefen</span></div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button" href="#"><span uk-icon="search"></span><span>Pruefen</span></a><span class="w-offer-action-button is-disabled"><span uk-icon="lock"></span><span>Gesperrt</span></span></div></div>
                </div>
            </section>
        </div>
    </section>

    <section id="bereich-fokus" aria-labelledby="focus-pattern-title">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title" id="focus-pattern-title">Bereich: Zentraler Fokusbereich</h2>
                <p class="wc-card__subtitle">Die wesentliche fachliche Information einer Detailseite steht direkt sichtbar im Mittelpunkt.</p>
            </div>
        </div>
        <?= $nameTag('Zentraler Fokusbereich', 'wc-focus-surface') ?>
        <section class="wc-focus-surface" aria-label="Muster Fokusbereich">
            <div class="wc-focus-surface__content">
                <h3 class="wc-focus-surface__title"><label for="focus-pattern-service">Enthaltene Leistung</label></h3>
                <select class="wc-select" id="focus-pattern-service">
                    <option>Standardzustellung · Österreich</option>
                </select>
                <p class="wc-focus-surface__summary">Zustellung während der regulären Geschäftszeiten.</p>
                <div class="wc-focus-surface__meta">Im Angebot enthalten · kein Aufpreis</div>
            </div>
        </section>
        <ul class="wc-guideline-list">
            <li>Höchstens ein zentraler Fokusbereich pro Seite. Die Überschrift benennt die konkrete Kerninformation; zugehörige Auswahlfelder stehen direkt dabei.</li>
            <li>Hellblauer Hintergrund über <code>--wc-color-record-highlight</code>, Rahmen und verstärkter linker Rand über <code>--wc-color-record-accent</code>: dieselben Farben wie bei Datensatzmarkierungen.</li>
            <li>Dunkle, lesbare Texte; kein Verlauf, kein Flächenschatten und keine verschachtelten Karten. Aktionsflächen und Seitenköpfe behalten ihre eigene Gestaltung.</li>
            <li>Informationen haben Vorrang. Zugehörige Aktionen ergänzen den Inhalt; auf Mobilgeräten bleibt alles sichtbar und bedienbar.</li>
        </ul>
    </section>

    <section class="wc-card" id="bereich-formulare">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Formulare</h2>
                <p class="wc-card__subtitle">Labels oben, Hilfe unten, Fehler direkt am Feld. Keine erklaerenden Marketingtexte im Formular.</p>
            </div>
        </div>
        <div class="w-pattern-grid w-pattern-grid--two">
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Formularfelder', 'form-fields') ?>
                <h3>Felder</h3>
                <div class="wc-form-grid uk-margin-bottom">
                    <div class="wc-field"><label for="pattern-grid-name">Unternehmen / ausführliche Firmenbezeichnung</label><input class="wc-input" id="pattern-grid-name" value="Musterunternehmen Österreich GmbH"><small class="wc-field__help">Formularraster: wc-form-grid</small></div>
                    <div class="wc-field"><label for="pattern-grid-country">Land</label><select class="wc-select" id="pattern-grid-country"><option>Österreich</option><option>Bosnien und Herzegowina</option></select></div>
                </div>
                <div class="wc-stack wc-stack--vertical">
                    <?= $nameTag('Textfeld Pflicht', 'field.text.required') ?>
                    <?= Ui::textField('pattern_customer', 'Kunde', 'Musterfirma GmbH', ['required' => true], 'Pflichtfeld mit Hilfetext.') ?>
                    <?= $nameTag('Textfeld optional', 'field.text.optional') ?>
                    <?= Ui::textField('pattern_reference', 'Referenz', '', ['placeholder' => 'z. B. Ausschreibung 2026']) ?>
                    <?= $nameTag('Textfeld Fehlerzustand', 'field.text.error') ?>
                    <?= Ui::textField('pattern_email', 'E-Mail', 'kunde@', ['type' => 'email'], '', 'Bitte eine gueltige E-Mail-Adresse eingeben.') ?>
                    <div class="wc-field">
                        <?= $nameTag('Auswahlfeld', 'field.select') ?>
                        <label class="wc-field__label" for="pattern-select">Auswahl</label>
                        <?= Ui::dropdown('pattern_select', ['general_cargo'=>'Stueckgut', 'ltl'=>'Teilladung', 'ftl'=>'Komplettladung'], 'general_cargo', 'pattern-select') ?>
                        <div class="wc-field__help">Selects verwenden dieselbe Hoehe und denselben Fokus.</div>
                    </div>
                    <div class="wc-field">
                        <?= $nameTag('Dateiwähler', 'field.file-picker') ?>
                        <label class="wc-field__label" for="pattern-file-picker">Dokumente</label>
                        <?= Ui::filePicker('pattern_files[]', 'pattern-file-picker', true, '.pdf,.doc,.docx,.xls,.xlsx') ?>
                        <div class="wc-field__help">Verbindliche Upload-Komponente mit Drag-and-drop sowie Einzel- und Mehrfachauswahl.</div>
                    </div>
                </div>
            </div>
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Auswahloptionen', 'choice-controls') ?>
                <h3>Optionen</h3>
                <div class="wc-stack wc-stack--vertical">
                    <?= $nameTag('Checkbox aktiv', 'checkbox.checked') ?>
                    <?= Ui::checkbox('pattern_enabled', 'Aktiv', true, '1', 'Schaltet die Funktion sichtbar frei.') ?>
                    <?= $nameTag('Checkbox inaktiv', 'checkbox.unchecked') ?>
                    <?= Ui::checkbox('pattern_notify', 'Benachrichtigung senden', false, '1', 'Sendet eine interne E-Mail.') ?>
                    <?= $nameTag('Radio aktiv', 'radio.checked') ?>
                    <label class="wc-radio"><input class="wc-radio__control" type="radio" name="pattern_mode" checked><span class="wc-radio__text"><strong>Standard</strong><small>Empfohlene Auswahl.</small></span></label>
                    <?= $nameTag('Radio inaktiv', 'radio.unchecked') ?>
                    <label class="wc-radio"><input class="wc-radio__control" type="radio" name="pattern_mode"><span class="wc-radio__text"><strong>Erweitert</strong><small>Fuer Sonderfaelle.</small></span></label>
                    <?= $nameTag('Switch aktiv', 'switch.checked') ?>
                    <label class="wc-switch"><input class="wc-switch__control" type="checkbox" checked><span><strong>Automatisch synchronisieren</strong></span></label>
                </div>
            </div>
        </div>
    </section>

    <section class="wc-card" id="bereich-tabs-filter">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Tabs und Filter</h2>
                <p class="wc-card__subtitle">Aktuelle Einstellung: <?= e($tabDesign['style']) ?> · <?= e($tabDesign['alignment']) ?> · <?= e($tabDesign['size']) ?></p>
            </div>
        </div>
        <div class="w-tabs-preview w-tabs-style-<?= e($tabDesign['style']) ?> w-tabs-align-<?= e($tabDesign['alignment']) ?> w-tabs-size-<?= e($tabDesign['size']) ?>">
            <?= $nameTag('Registerkarten-Navigation', 'tabs') ?>
            <div class="w-tabs-shell">
                <div class="w-tabs-nav" role="tablist">
                    <?= $nameTag('Tab aktiv', 'tab.active') ?>
                    <button class="w-tab-button" type="button" aria-selected="true"><span uk-icon="file-text"></span> Alle <span class="w-tab-count">42</span></button>
                    <?= $nameTag('Tab inaktiv mit Zaehler', 'tab.inactive.count') ?>
                    <button class="w-tab-button" type="button" aria-selected="false"><span uk-icon="clock"></span> Offen <span class="w-tab-count">8</span></button>
                    <?= $nameTag('Tab inaktiv mit Icon', 'tab.inactive.icon') ?>
                    <button class="w-tab-button" type="button" aria-selected="false"><span uk-icon="check"></span> Angenommen <span class="w-tab-count">16</span></button>
                    <?= $nameTag('Tab inaktiv', 'tab.inactive') ?>
                    <button class="w-tab-button" type="button" aria-selected="false"><span uk-icon="archive"></span> Archiv</button>
                </div>
            </div>
        </div>
        <div class="w-pattern-filterbar">
            <?= $nameTag('Filterleiste', 'filterbar') ?>
            <?= $nameTag('Suchfeld', 'filter.search') ?>
            <div class="wc-field"><label class="wc-field__label" for="pattern-search">Suche</label><input class="wc-input" id="pattern-search" value="Muster"></div>
            <?= $nameTag('Statusfilter', 'filter.select') ?>
            <div class="wc-field"><label class="wc-field__label" for="pattern-status">Status</label><select class="wc-select" id="pattern-status"><option>Alle Status</option><option>Offen</option></select></div>
            <?= $nameTag('Filter anwenden', 'filter.submit') ?>
            <?= Ui::button('Filtern', '', 'primary', 'search') ?>
            <?= $nameTag('Filter zuruecksetzen', 'filter.reset') ?>
            <?= Ui::button('Zuruecksetzen', '', 'secondary', 'refresh') ?>
        </div>
    </section>

    <section id="bereich-paginierung" aria-labelledby="pagination-title">
        <h2 id="pagination-title">Paginierung</h2>
        <?= $nameTag('Eigenständige Seitennavigation', 'pagination') ?>
        <p>Helle Fläche zwischen Filter und Liste, außerhalb der Inhaltskarte. Aktive Seite, deaktivierte Richtung und ausgelassene Seiten sind eigene Zustände.</p>
        <div class="wc-pagination wc-pagination--catalog">
            <div class="wc-pagination__meta">1–25 von 143</div>
            <div class="wc-pagination__size"><label for="pattern-page-size">Einträge pro Seite</label><select id="pattern-page-size" class="wc-select wc-pagination__select"><option>25</option><option>50</option><option>100</option></select></div>
            <nav class="wc-pagination__links" aria-label="Muster Seitennavigation">
                <button type="button" class="wc-pagination__link wc-pagination__link--direction is-disabled" disabled aria-label="Vorherige Seite">‹ <span>Zurück</span></button>
                <span class="wc-pagination__link is-active" aria-current="page">1</span>
                <a class="wc-pagination__link" href="#bereich-paginierung" aria-label="Seite 2 (Muster)">2</a>
                <a class="wc-pagination__link" href="#bereich-paginierung" aria-label="Seite 3 (Muster)">3</a>
                <span class="wc-pagination__ellipsis" aria-label="Weitere Seiten">…</span>
                <a class="wc-pagination__link" href="#bereich-paginierung" aria-label="Seite 6 (Muster)">6</a>
                <a class="wc-pagination__link wc-pagination__link--direction" href="#bereich-paginierung" aria-label="Nächste Seite (Muster)"><span>Weiter</span> ›</a>
            </nav>
        </div>
    </section>

    <section class="wc-card" id="bereich-tabellenkopf">
        <div class="wc-card__header"><div><h2 class="wc-card__title">Tabellenkopf und Datensatzmarkierung</h2><p class="wc-card__subtitle">Neutraler Spaltenkopf, sortierbarer Kopf und Anschluss an einen vorgelagerten Titelbereich.</p></div></div>
        <?php foreach (['standard' => 'Standardkopf', 'sortable' => 'Sortierbarer Kopf', 'attached' => 'Kopf mit vorgelagertem Bereich'] as $variant => $label): ?>
            <div class="uk-margin-bottom">
                <?= $nameTag($label, 'table.header.'.$variant) ?>
                <div>
                    <?php if ($variant === 'attached'): ?>
                        <div class="wc-table-heading"><h3 class="wc-table-heading__title">Aktuelle Angebote</h3><span>2 Datensätze</span></div>
                    <?php endif; ?>
                    <div class="wc-table-wrap">
                        <table class="wc-table wc-table--responsive">
                            <caption class="uk-hidden-visually"><?= e($label) ?></caption>
                            <thead><tr><th scope="col"<?= $variant === 'sortable' ? ' aria-sort="ascending"' : '' ?>><?php if ($variant === 'sortable'): ?><a class="wc-table__sort" href="#bereich-tabellenkopf" aria-label="Angebot, aufsteigend sortiert (Muster)">Angebot <span aria-hidden="true">↑</span></a><?php else: ?>Angebot<?php endif; ?></th><th scope="col">Kunde</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                <tr><td data-label="Angebot"><a href="#bereich-tabellenkopf">AN26-00124</a></td><td data-label="Kunde">Musterunternehmen Österreich GmbH</td><td data-label="Status">Offen</td></tr>
                                <tr class="wc-record-highlight"><td data-label="Angebot"><a href="#bereich-tabellenkopf">AN26-00125</a></td><td data-label="Kunde">Beispiel AG</td><td data-label="Status">Zuletzt gespeichert</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?= $nameTag('Hellblaue Datensatzmarkierung', 'table.row.highlight') ?>
        <p>Hover, Tastaturfokus und Rücksprung verwenden dieselbe hellblaue Fläche. Die dauerhaft gezeigte Musterzeile trägt zusätzlich „Zuletzt gespeichert“.</p>
    </section>

    <section class="wc-card" id="bereich-daten">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Daten, Tabellen und Kennzahlen</h2>
                <p class="wc-card__subtitle">Information vor Dekoration: Status und Aktionen stehen nah an den Daten. Tabellenzeilen verwenden als Klickziel Details oder, bei genau einer Option, diese Aktion.</p>
            </div>
            <?= Ui::button('Neu anlegen', '', 'primary', 'plus') ?>
        </div>
        <div class="w-pattern-kpis">
            <div><?= $nameTag('KPI Anzahl', 'kpi.count') ?><span>Offen</span><strong>8</strong></div>
            <div><?= $nameTag('KPI Betrag', 'kpi.money') ?><span>Wert</span><strong>124.800 €</strong></div>
            <div><?= $nameTag('KPI Prozent', 'kpi.percent') ?><span>Quote</span><strong>62 %</strong></div>
            <div><?= $nameTag('KPI Frist', 'kpi.due') ?><span>Heute faellig</span><strong>3</strong></div>
        </div>
        <div class="wc-table-wrap">
            <?= $nameTag('Datentabelle', 'table') ?>
            <table class="wc-table">
                <thead><tr><th>Angebot</th><th>Kunde</th><th>Status</th><th class="uk-text-right">Aktionen</th></tr></thead>
                <tbody>
                    <tr><td><?= $nameTag('Klickbare Tabellenzeile', 'table.row-link') ?><?= $nameTag('Tabellen-Hauptwert', 'table.primary-cell') ?><strong>AN26-00124</strong><div class="wc-field__help">Stueckgut Deutschland</div></td><td>Musterfirma GmbH</td><td><?= $nameTag('Statusbadge Warnung', 'badge.warning') ?><?= Ui::badge('Offen', 'warning', 'clock') ?></td><td><div class="wc-actions uk-flex-right"><?= $nameTag('Zeilenaktion', 'table.row-action') ?><?= Ui::button('Oeffnen', '', 'secondary', 'forward', ['class' => 'wc-button--small']) ?></div></td></tr>
                    <tr><td><?= $nameTag('Tabellen-Hauptwert', 'table.primary-cell') ?><strong>AN26-00125</strong><div class="wc-field__help">Komplettladung Italien</div></td><td>Beispiel AG</td><td><?= $nameTag('Statusbadge Erfolg', 'badge.success') ?><?= Ui::badge('Angenommen', 'success', 'check') ?></td><td><div class="wc-actions uk-flex-right"><?= $nameTag('Zeilenaktion', 'table.row-action') ?><?= Ui::button('Oeffnen', '', 'secondary', 'forward', ['class' => 'wc-button--small']) ?></div></td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="wc-card" id="bereich-diagramme">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Diagramme</h2>
                <p class="wc-card__subtitle">Diagramme bleiben ruhig, scanbar und datenorientiert. Farben kommen aus Design-Token und Aktionsfarben.</p>
            </div>
            <?= Ui::badge('Datenvisualisierung', 'info', 'line-chart') ?>
        </div>
        <div class="w-pattern-chart-card">
            <?= $nameTag('Diagramm-Karte', 'chart.card') ?>
            <div class="w-pattern-chart-head">
                <div>
                    <?= $nameTag('Diagramm-Kopf', 'chart.header') ?>
                    <h3>Preisentwicklung</h3>
                    <p>Linienverlauf mit klarer Achse, reduzierter Legende und ohne dekorative Effekte.</p>
                </div>
                <div class="w-pattern-chart-meta">
                    <?= $nameTag('Diagramm-Metadaten', 'chart.meta') ?>
                    <span>Letzte 2 Jahre</span>
                    <strong>Cache aktuell</strong>
                </div>
            </div>
            <div class="w-pattern-chart-frame">
                <?= $nameTag('Diagramm-Flaeche', 'chart.plot') ?>
                <div class="w-pattern-chart-labels">
                    <?= $nameTag('Y-Achse', 'chart.axis.y') ?>
                    <?= $nameTag('X-Achse', 'chart.axis.x') ?>
                    <?= $nameTag('Rasterlinie', 'chart.gridline') ?>
                    <?= $nameTag('Linie primaer', 'chart.line.primary') ?>
                    <?= $nameTag('Linie sekundaer', 'chart.line.secondary') ?>
                    <?= $nameTag('Datenpunkt', 'chart.point') ?>
                </div>
                <svg class="w-pattern-chart-svg" viewBox="0 0 760 260" role="img" aria-label="Muster fuer ein Liniendiagramm">
                    <rect x="0" y="0" width="760" height="260" fill="#fff"></rect>
                    <line x1="58" y1="24" x2="58" y2="214" stroke="#dfe4ec" stroke-width="1"></line>
                    <line x1="58" y1="214" x2="730" y2="214" stroke="#dfe4ec" stroke-width="1"></line>
                    <line x1="58" y1="166" x2="730" y2="166" stroke="#eef1f5" stroke-width="1"></line>
                    <line x1="58" y1="118" x2="730" y2="118" stroke="#eef1f5" stroke-width="1"></line>
                    <line x1="58" y1="70" x2="730" y2="70" stroke="#eef1f5" stroke-width="1"></line>
                    <text x="48" y="218" text-anchor="end">1,40 €</text>
                    <text x="48" y="122" text-anchor="end">1,70 €</text>
                    <text x="48" y="74" text-anchor="end">1,85 €</text>
                    <text x="58" y="242">07.2024</text>
                    <text x="730" y="242" text-anchor="end">07.2026</text>
                    <path d="M58 174 L154 162 L250 138 L346 150 L442 104 L538 92 L634 116 L730 82" fill="none" stroke="<?= e($settings['color_primary'] ?? '#82BC21') ?>" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path d="M58 190 L154 184 L250 170 L346 156 L442 132 L538 124 L634 144 L730 126" fill="none" stroke="<?= e($settings['color_info'] ?? '#175CD3') ?>" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></path>
                    <circle cx="730" cy="82" r="4" fill="<?= e($settings['color_primary'] ?? '#82BC21') ?>"></circle>
                    <circle cx="730" cy="126" r="4" fill="<?= e($settings['color_info'] ?? '#175CD3') ?>"></circle>
                </svg>
            </div>
            <div class="w-pattern-chart-legend">
                <?= $nameTag('Diagramm-Legende', 'chart.legend') ?>
                <span><i style="background: <?= e($settings['color_primary'] ?? '#82BC21') ?>"></i>Diesel</span>
                <span><i style="background: <?= e($settings['color_info'] ?? '#175CD3') ?>"></i>Eurosuper 95</span>
            </div>
        </div>
    </section>

    <section class="wc-card" id="bereich-pdf">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: PDF-Elemente</h2>
                <p class="wc-card__subtitle">PDFs verwenden dieselbe visuelle Sprache wie die Adminansicht, aber mit A4, mm/pt-Werten und mPDF-sicheren Umbruechen.</p>
            </div>
            <?= Ui::badge('PDF-Standard', 'info', 'file-text') ?>
        </div>
        <div class="w-pattern-pdf-layout">
            <div class="w-pattern-pdf-page">
                <?= $nameTag('PDF-Seite', 'pdf.page') ?>
                <header class="w-pattern-pdf-header">
                    <div class="w-pattern-pdf-brand">
                        <?= $nameTag('PDF-Kopfbereich', 'pdf.header') ?>
                        <strong><?= e($settings['admin_footer_company_name'] ?? 'WeConnect') ?></strong>
                        <span>Angebot AN26-00124</span>
                    </div>
                    <div class="w-pattern-pdf-meta">
                        <?= $nameTag('PDF-Metadaten', 'pdf.meta') ?>
                        <span>Kunde</span>
                        <strong>Musterfirma GmbH</strong>
                        <span>Datum</span>
                        <strong>02.07.2026</strong>
                    </div>
                </header>

                <?= $nameTag('PDF Headline 1', 'pdf.headline-1') ?>
                <?= $nameTag('PDF-Titel', 'pdf.title') ?>
                <h3 class="w-pattern-pdf-title">Transportangebot</h3>
                <?= $nameTag('PDF-Trennlinie', 'pdf.divider') ?>
                <div class="w-pattern-pdf-divider"></div>

                <section class="w-pattern-pdf-section">
                    <?= $nameTag('PDF-Abschnitt', 'pdf.section') ?>
                    <?= $nameTag('PDF Headline 2', 'pdf.headline-2') ?>
                    <?= $nameTag('PDF-Abschnittstitel', 'pdf.section-title') ?>
                    <h4>Leistungsumfang</h4>
                    <?= $nameTag('PDF Standardtext', 'pdf.text.standard') ?>
                    <?= $nameTag('PDF-Fliesstext', 'pdf.body-text') ?>
                    <p>Die Darstellung bleibt kompakt, gut umbrechbar und nutzt keine unteilbaren Container fuer mehrseitige Inhalte.</p>
                    <div class="w-pattern-pdf-facts">
                        <?= $nameTag('PDF-Label-Wert', 'pdf.label-value') ?>
                        <div><span>Relation</span><strong>AT 4600 Wels - DE 80331 Muenchen</strong></div>
                        <div><span>Laufzeit</span><strong>2 Werktage</strong></div>
                        <div><span>Preis</span><strong><?= $nameTag('PDF Preis', 'pdf.price') ?>€ 1.248,00</strong></div>
                    </div>
                    <div class="w-pattern-pdf-type-scale">
                        <?= $nameTag('PDF Textgroessen', 'pdf.text-scale') ?>
                        <span><?= $nameTag('Standard', 'pdf.text.standard') ?>Standardtext 10 pt</span>
                        <small><?= $nameTag('Klein', 'pdf.text.small') ?>Kleiner Text 8 pt</small>
                        <strong><?= $nameTag('Fett', 'pdf.text.bold') ?>Fetter Text 10 pt / 700</strong>
                    </div>
                </section>

                <section class="w-pattern-pdf-section">
                    <?= $nameTag('PDF-Tabelle', 'pdf.table') ?>
                    <table class="w-pattern-pdf-table">
                        <thead>
                            <tr>
                                <th><?= $nameTag('PDF-Tabellenkopf', 'pdf.table.header') ?>Position</th>
                                <th>Menge</th>
                                <th class="w-pattern-pdf-number">Betrag</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Stueckgut Sendung</td>
                                <td>4 Paletten</td>
                                <td class="w-pattern-pdf-number"><?= $nameTag('PDF-Zahlenwert', 'pdf.table.numeric') ?><?= $nameTag('PDF Preis', 'pdf.price') ?>€ 980,00</td>
                            </tr>
                            <tr>
                                <td>Dieselzuschlag</td>
                                <td>1</td>
                                <td class="w-pattern-pdf-number">€ 268,00</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <div class="w-pattern-pdf-note">
                    <?= $nameTag('PDF-Hinweis', 'pdf.note') ?>
                    <strong>Hinweis</strong>
                    <span>Hinweise stehen nah am betroffenen Inhalt und bleiben textbasiert lesbar.</span>
                </div>

                <footer class="w-pattern-pdf-footer">
                    <div>
                        <?= $nameTag('PDF-Signatur', 'pdf.signature') ?>
                        <span class="w-pattern-pdf-signature"></span>
                        <strong>Max Mustermann</strong>
                    </div>
                    <div>
                        <?= $nameTag('PDF-Fussbereich', 'pdf.footer') ?>
                        <span>Seite 1 von 2</span>
                    </div>
                </footer>
            </div>
            <aside class="w-pattern-pdf-rules">
                <?= $nameTag('PDF-Regelsatz', 'pdf.rules') ?>
                <h3>Verbindlich fuer PDFs</h3>
                <ul>
                    <li>mPDF und SimplePdf-Fallback behalten dieselbe Informationshierarchie.</li>
                    <li>Abstaende, Signaturen und Grafiken werden in mm/pt gedacht.</li>
                    <li>Tabellen und lange Fachinhalte muessen ueber Seiten umbrechen duerfen.</li>
                    <li>Waehrungen nutzen das Symbol € statt EUR, wenn eindeutig.</li>
                    <li>Neue PDF-Layouts verwenden diese Elementnamen im Review.</li>
                </ul>
            </aside>
        </div>
    </section>

    <section class="wc-card" id="bereich-zustaende">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Zustaende und Rueckmeldung</h2>
                <p class="wc-card__subtitle">Status, Alerts, Empty-State, Ladezustand und Modale sind feste Bausteine.</p>
            </div>
        </div>
        <div class="w-pattern-grid w-pattern-grid--two">
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Alerts', 'alerts') ?>
                <h3>Hinweise</h3>
                <div class="wc-stack wc-stack--vertical">
                    <?= $nameTag('Alert Erfolg', 'alert.success') ?>
                    <?= Ui::alert('Die Aenderungen wurden gespeichert.', 'success', 'Gespeichert') ?>
                    <?= $nameTag('Alert Warnung', 'alert.warning') ?>
                    <?= Ui::alert('Dieses Angebot benoetigt eine Freigabe.', 'warning', 'Pruefung') ?>
                    <?= $nameTag('Alert Fehler', 'alert.danger') ?>
                    <?= Ui::alert('Der Vorgang konnte nicht abgeschlossen werden.', 'danger', 'Fehler') ?>
                    <?= $nameTag('Alert Information', 'alert.info') ?>
                    <?= Ui::alert('Diese Einstellung wirkt global.', 'info', 'Information') ?>
                </div>
            </div>
            <div class="w-pattern-surface">
                <?= $nameTag('Elementgruppe: Sonderzustaende', 'special-states') ?>
                <h3>Leerer Zustand und Laden</h3>
                <?= $nameTag('Empty-State', 'empty-state') ?>
                <?= Ui::emptyState('Noch keine Daten', 'Der erste Eintrag wird ueber die primaere Aktion angelegt.', 'database') ?>
                <div class="w-pattern-skeletons">
                    <?= $nameTag('Ladezustand', 'loading.skeleton') ?>
                    <span></span><span></span><span></span>
                </div>
            </div>
        </div>
    </section>

    <section class="wc-card" id="bereich-public">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Bereich: Public Hero</h2>
                <p class="wc-card__subtitle">Hero-Flaechen sind kein Admin-Standard. Sie sind nur fuer oeffentliche oder portalartige Einstiegsseiten erlaubt.</p>
            </div>
            <?= Ui::badge('Ausnahme', 'info', 'info') ?>
        </div>
        <div class="w-public-hero-pattern">
            <?= $nameTag('Public Hero', 'public-hero') ?>
            <div>
                <?= $nameTag('Hero-Kicker', 'public-hero.kicker') ?>
                <div class="w-pattern-kicker">Oeffentliche Seite</div>
                <?= $nameTag('Hero-Titel', 'public-hero.title') ?>
                <h3><?= e($settings['admin_brand_title'] ?? 'WeConnect') ?> Anfrageformular</h3>
                <?= $nameTag('Hero-Text', 'public-hero.copy') ?>
                <p>Nur hier darf ein emotionalerer Einstieg verwendet werden, sofern die erste Funktion im sichtbaren Bereich erreichbar bleibt.</p>
            </div>
            <?= $nameTag('Hero-Aktion', 'public-hero.action') ?>
            <?= Ui::button('Anfrage starten', '', 'primary', 'file-edit') ?>
        </div>
    </section>
</div>
<?php \page_end(); ?>
