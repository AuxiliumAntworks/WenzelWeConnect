<?php

use App\Admin\Ui;

/** @var array<string,string> $actionColors */
/** @var array<int,array{label:string,token:string,swatch:string}> $tokens */
/** @var array<string,int> $spacingValues */

\page_start(
    'WeConnect Design-System',
    'Verbindliche Design-Tokens, UI-Komponenten und Interaktionsmuster für alle bestehenden und zukünftigen Oberflächen.'
);
require __DIR__.'/../tenancy/design-parameter-toolbar.php';
?>
<div class="wc-stack wc-stack--vertical">
    <?php if (isset($_GET['spacing_saved'])): ?><?php Ui::toast('Abstandsdefinitionen wurden global gespeichert.', 'success', 'Abstände gespeichert'); ?><?php endif; ?>
    <?php if (!empty($_GET['spacing_error'])): ?><?= Ui::alert((string)$_GET['spacing_error'], 'danger', 'Abstände nicht gespeichert') ?><?php endif; ?>
    <?= Ui::alert(
        'Neue Oberflächen werden aus den hier definierten Komponenten aufgebaut. Einzelne Seiten dürfen keine eigenen Button-, Formular-, Status- oder Registerkartenstile mehr einführen.',
        'info',
        'Verbindlicher Entwicklungsstandard'
    ) ?>

    <div class="wc-actionbar">
        <div>
            <h2 class="wc-card__title">Komponenten-Katalog</h2>
            <p class="wc-card__subtitle">Referenz, Qualitätssicherung und visuelle Abnahme des globalen Systems.</p>
        </div>
        <div class="wc-actions">
            <?= Ui::button('Markenwerte bearbeiten', '/system/settings/design', 'secondary', 'paint-bucket') ?>
            <?= Ui::button('Design-Regeln lesen', '/system/settings/design-system#regeln', 'ghost', 'file-text') ?>
        </div>
    </div>

    <section class="wc-card">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Globale Design-Tokens</h2>
                <p class="wc-card__subtitle">Markenwerte sind administrierbar. Abstände, Radien, Höhen, Fokus und Statusfarben bleiben technisch verbindlich.</p>
            </div>
            <?= Ui::badge('Design-System 1.7', 'primary', 'check') ?>
        </div>
        <div class="wc-token-grid">
            <?php foreach ($tokens as $token): ?>
                <div class="wc-token">
                    <span class="wc-token__swatch wc-token__swatch--<?= e($token['swatch']) ?>"></span>
                    <div>
                        <strong><?= e($token['label']) ?></strong>
                        <code><?= e($token['token']) ?></code>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="wc-section wc-agenda" id="agenda">
        <header class="wc-section__header"><span class="wc-section__icon" uk-icon="calendar" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title">Agenda / persönliche Arbeitsliste</h2><p class="wc-section__subtitle">Gruppierte Vorgänge mit Zeit, Kontext und nächster Aktion.</p></div></header>
        <div class="wc-section__body">
            <div class="wc-agenda__group"><h3 class="wc-agenda__group-title"><?= Ui::badge('Heute','neutral','clock') ?><span class="wc-agenda__count">1</span></h3>
                <ul class="wc-agenda__list"><li class="wc-agenda__row wc-agenda__row--pinnable"><div class="wc-agenda__when"><time>14:00</time><small>Heute</small></div><div class="wc-agenda__content"><a href="#agenda" class="wc-agenda__title">Transportangebot nachfassen</a><span class="wc-agenda__meta">MUS · Muster Logistik GmbH</span></div><?= Ui::badge('Lead','neutral') ?><div class="wc-actions wc-agenda__actions"><button type="button" class="wc-pin-action" aria-label="Anheften" title="Anheften"><span uk-icon="icon: plus; ratio: .7" aria-hidden="true"></span></button></div></li></ul>
            </div>
            <p class="wc-field__help">wc-agenda: Überfälliges zuerst, danach heutige Aufgaben und Freigaben. Zeit und Kunde bleiben sichtbar; maximal fünf Zeilen je Gruppe vor „Weitere anzeigen“. Buttons, Badges, Sections und Leerzustände verwenden die globalen Komponenten. Die globale Anheften-Aktion wc-pin-action steht als dezentes Plus rechts, ohne Rahmen oder Schatten; die unsichtbare Klickfläche bleibt mindestens 44 px groß. wc-quiet-icon-action verwendet dieselbe zurückhaltende Darstellung für sekundäre Symbolaktionen wie das Entfernen eines Schreibtischverweises.</p>
        </div>
    </section>

    <section class="wc-card" id="abstaende">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Abstandsdefinitionen</h2>
                <p class="wc-card__subtitle">Verbindlicher vertikaler und horizontaler Rhythmus auf Basis eines 4‑px-Rasters.</p>
            </div>
            <?= Ui::badge('Global aktiv', 'success', 'check') ?>
        </div>
        <form class="wc-spacing-form" method="post" action="/system/settings/design-system/spacing">
            <?= csrf_field() ?><?php require __DIR__.'/../tenancy/design-parameter-form.php'; ?>
            <div class="wc-spacing-grid">
                <?php foreach ([
                    ['spacing_inline_px', 'inline', 'Inline', '--wc-gap-inline', 'Icon und Text, kompakte Aktionen'],
                    ['spacing_field_px', 'field', 'Feldgruppe', '--wc-gap-field', 'Zusammengehörige Felder und kleine Gruppen'],
                    ['spacing_block_px', 'block', 'Block', '--wc-gap-block', 'Gleichrangige Karten, Sections und Arbeitsblöcke'],
                    ['spacing_section_px', 'section', 'Section', '--wc-gap-section', 'Größere fachliche Seitengruppen'],
                    ['spacing_page_px', 'page', 'Seite', '--wc-gap-page', 'Hauptbereiche und deutliche Seitenübergänge'],
                ] as [$key, $class, $label, $token, $usage]): ?>
                    <div class="wc-spacing-item">
                        <div class="wc-spacing-item__head"><label for="<?= e($key) ?>"><?= e($label) ?></label><code><?= e($token) ?></code></div>
                        <div class="wc-spacing-item__control"><input class="wc-input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="number" min="4" max="64" step="4" value="<?= (int)($spacingValues[$key] ?? 0) ?>" required><span>px</span></div>
                        <span class="wc-spacing-item__bar wc-spacing-item__bar--<?= e($class) ?>" aria-hidden="true"></span>
                        <p><?= e($usage) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="wc-actions wc-spacing-form__actions"><?= Ui::button('Abstände speichern', '', 'primary', 'check', ['data-tenant-save' => '', 'type' => 'submit']) ?></div>
        </form>
        <ul class="wc-guideline-list">
            <li>Alle Abstände basieren auf dem globalen 4‑px-Raster; freie Zwischenwerte werden nicht eingeführt.</li>
            <li>Gleichrangige sichtbare Blöcke verwenden grundsätzlich <code>--wc-gap-block</code>.</li>
            <li>Kleinere Abstände sind nur innerhalb eines Blocks zulässig, größere Abstände trennen fachliche Sections oder Seitenbereiche.</li>
            <li>Horizontale und vertikale Abstände eines gemeinsamen Rasters verwenden denselben semantischen Token.</li>
            <li>Responsive Layouts dürfen die Anordnung ändern, behalten aber den definierten Abstandsrhythmus bei.</li>
        </ul>
    </section>

    <section class="wc-card">
        <div class="wc-card__header">
            <div>
                <h2 class="wc-card__title">Globale Aktionsfarben</h2>
                <p class="wc-card__subtitle">Diese administrierbaren Ampelfarben kennzeichnen Entscheidungen. Sie sind keine frei austauschbaren Dekorationsfarben.</p>
            </div>
            <?= Ui::button('Aktionsfarben bearbeiten', '/system/settings/project-colors', 'secondary', 'paint-bucket') ?>
        </div>
        <div class="wc-token-grid">
            <?php foreach ([
                ['Positiv / Annehmen', '--wc-action-positive', 'positive', $actionColors['accepted']],
                ['Prüfen / Änderung', '--wc-action-review', 'review', $actionColors['change_requested']],
                ['Negativ / Ablehnen', '--wc-action-negative', 'negative', $actionColors['rejected']],
            ] as [$label, $token, $swatch, $value]): ?>
                <div class="wc-token wc-token--action">
                    <span class="wc-token__swatch wc-token__swatch--action-<?= e($swatch) ?>"></span>
                    <div><strong><?= e($label) ?></strong><code><?= e($token) ?> · <?= e($value) ?></code></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="wc-stack uk-margin-top">
            <?= Ui::actionBadge('Annehmen', 'positive', 'check') ?>
            <?= Ui::actionBadge('Änderung anfordern', 'review', 'pencil') ?>
            <?= Ui::actionBadge('Ablehnen', 'negative', 'close') ?>
        </div>
    </section>

    <div class="wc-catalog-grid">
        <section class="wc-card">
            <div class="wc-card__header">
                <div>
                    <h2 class="wc-card__title">Seiten-Header</h2>
                    <p class="wc-card__subtitle">Jede Administrationsseite beginnt mit genau einem ruhigen, wiedererkennbaren Seitenkopf.</p>
                </div>
                <?= Ui::badge('Global aktiv', 'success', 'check') ?>
            </div>
            <div class="wc-page-header wc-page-header--catalog">
                <div class="wc-page-header__content">
                    <div class="wc-page-header__kicker">Kunden</div>
                    <h3 class="wc-page-header__title">Unternehmen</h3>
                    <p class="wc-page-header__subtitle">Kundendaten, Kontakte und Vertriebsaktivitäten zentral verwalten.</p>
                </div>
                <div class="wc-page-header__actions"><?= Ui::button('Kunde anlegen', '', 'primary', 'plus') ?></div>
            </div>
            <ul class="wc-guideline-list">
                <li>Genau eine H1 pro Seite; Kicker, Titel und Untertitel haben feste Hierarchie.</li>
                <li>Primäre Aktionen stehen rechts beziehungsweise mobil unter dem Titel.</li>
                <li>Keine Statusmeldungen, Filter oder Tabellen direkt in den Header legen.</li>
            </ul>
        </section>

        <section class="wc-card" id="filter-bereich">
            <div class="wc-card__header">
                <div>
                    <h2 class="wc-card__title">Filter-Bereich</h2>
                    <p class="wc-card__subtitle">Verbindliche dunkle Arbeitsfläche für Livesuche und Filter in operativen Übersichten.</p>
                </div>
                <?= Ui::badge('Global aktiv', 'success', 'check') ?>
            </div>
            <div class="wc-filter-surface">
                <div class="wc-filter-surface__form">
                    <div class="wc-field">
                        <label class="wc-field__label" for="catalog-filter-search">Livesuche</label>
                        <input class="wc-input" id="catalog-filter-search" type="search" value="Muster" placeholder="Nummer, Kunde oder Status">
                    </div>
                    <div class="wc-field">
                        <label class="wc-field__label" for="catalog-filter-status">Status</label>
                        <select class="wc-select" id="catalog-filter-status">
                            <option>Alle Status</option>
                            <option>Offen</option>
                            <option>Abgeschlossen</option>
                        </select>
                    </div>
                    <div class="wc-actions">
                        <?= Ui::button('Filtern', '', 'secondary', 'search') ?>
                        <?= Ui::button('Zurücksetzen', '', 'ghost', 'refresh') ?>
                    </div>
                </div>
                <div class="wc-actions wc-filter-surface__actions"><?= Ui::button('Neuer Eintrag', '', 'primary', 'plus') ?></div>
            </div>
            <ul class="wc-guideline-list">
                <li><code>wc-filter-surface</code> wird für serverseitige Livesuche und Filter in Listen- und Tabellenansichten verwendet.</li>
                <li><code>wc-filter-surface__form--extended</code> ordnet umfangreiche Listenfilter in vier, auf Tablet zwei und mobil einer Spalte an. Labels und Livesuche-Felder bleiben bündig; Filteraktionen stehen in einer eigenen Gruppe.</li>
                <li>Die Fläche ist dunkel; Labels sind hell und Eingabefelder bleiben für maximalen Kontrast weiß.</li>
                <li>Suche und Filter wirken zuerst auf den Gesamtbestand und setzen die Paginierung auf Seite 1.</li>
                <li>Filtern bleibt sekundär, Zurücksetzen bleibt Ghost; die fachliche Hauptaktion steht getrennt rechts.</li>
                <li>Auf Mobilgeräten stehen Felder und Aktionen in einer Spalte und behalten mindestens 44 px Klickhöhe.</li>
            </ul>
        </section>

        <section class="wc-card" id="fokusbereich">
            <div class="wc-card__header">
                <div>
                    <h2 class="wc-card__title">Fokusbereich</h2>
                    <p class="wc-card__subtitle">Verbindliche hellblaue Inhaltsfläche für die wesentliche fachliche Information einer Detailseite.</p>
                </div>
                <?= Ui::badge('Global aktiv', 'success', 'check') ?>
            </div>
            <section class="wc-focus-surface" aria-label="Beispiel Fokusbereich">
                <div class="wc-focus-surface__main">
                    <div class="wc-focus-surface__content">
                        <div class="wc-focus-surface__eyebrow"><span uk-icon="bolt"></span> Lead-Detail</div>
                        <h3 class="wc-focus-surface__title">Lead im Überblick</h3>
                        <div class="wc-focus-surface__summary"><span uk-icon="home"></span><strong>Musterfirma GmbH</strong><span>·</span><span>Max Mustermann</span></div>
                        <div class="wc-focus-surface__meta"><span><span uk-icon="user"></span>Erika Beispiel</span><span><span uk-icon="calendar"></span>Angelegt 15.07.2026</span><span><span uk-icon="hashtag"></span>Lead-Nr. 133</span></div>
                    </div>
                    <div class="wc-focus-surface__actions">
                        <?= Ui::button('Aktivität erfassen', '', 'primary', 'plus-circle') ?>
                        <?= Ui::button('Anrufen', '', 'secondary', 'receiver') ?>
                        <?= Ui::button('Mehr', '', 'secondary', 'more-vertical') ?>
                    </div>
                </div>
            </section>
            <ul class="wc-guideline-list">
                <li><code>wc-focus-surface</code> wird auf Detailseiten für den wichtigsten fachlichen Überblick verwendet.</li>
                <li>Hintergrund und Rand verwenden die Tokens der Datensatzmarkierung. Dunkle Texte, kein Verlauf und kein Flächenschatten unterscheiden den Inhaltsfokus von Aktionsflächen.</li>
                <li>Pro Seite gibt es höchstens einen Fokusbereich. Kerninformation und zugehörige Auswahl stehen im Vordergrund; Aktionen ergänzen den Inhalt. Er ersetzt weder Seiten-Header noch Filterbereich.</li>
                <li>Primäraktionen sind grün, sekundäre Aktionen weiß. Administrative oder seltene Aktionen gehören in ein Mehr-Menü.</li>
                <li>Vertikale Trennlinien in mehrspaltigen Untermenüs reichen bis zur letzten Zeile der längsten Spalte. Einspaltige Menüs haben keine vertikalen Trennlinien.</li>
                <li>„In neuem Tab öffnen“ steht rechts im Untermenü als randloses Icon ohne Schatten oder dauerhafte Hintergrundfläche. Dezentes Hover, sichtbarer Tastaturfokus und ausreichend große Klickflächen bleiben erhalten.</li>
                <li>Auf Mobilgeräten stehen Inhalt und Aktionen untereinander; alle Bedienelemente behalten mindestens 44 px Klickhöhe.</li>
            </ul>
        </section>

        <section class="wc-card" id="sections">
            <div class="wc-card__header">
                <div>
                    <h2 class="wc-card__title">Sections</h2>
                    <p class="wc-card__subtitle">Optisch abgegrenzte Inhaltsblöcke, die mit einem klaren Überschriftenbereich beginnen.</p>
                </div>
                <?= Ui::badge('Global aktiv', 'success', 'check') ?>
            </div>
            <section class="wc-section" aria-labelledby="catalog-section-title">
                <header class="wc-section__header">
                    <span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span>
                    <div class="wc-section__heading">
                        <h3 class="wc-section__title" id="catalog-section-title">Kunde und Ansprechpartner</h3>
                        <p class="wc-section__subtitle">Unternehmen, zuständigen Kontakt und fachlichen Bezug eindeutig zuordnen.</p>
                    </div>
                </header>
                <div class="wc-section__body">
                    <div class="wc-stack wc-stack--vertical">
                        <?= Ui::textField('catalog_section_customer', 'Unternehmen', 'Musterfirma GmbH') ?>
                        <?= Ui::textField('catalog_section_contact', 'Ansprechpartner', 'Max Mustermann') ?>
                    </div>
                </div>
            </section>
            <ul class="wc-guideline-list">
                <li>Eine Section verwendet die Struktur <code>wc-section</code>, <code>wc-section__header</code>, <code>wc-section__heading</code> und <code>wc-section__body</code>.</li>
                <li>Der Überschriftenbereich enthält eine fachliche Überschrift und optional Icon sowie kurze Erklärung.</li>
                <li>Die Überschrift beschreibt den gesamten nachfolgenden Inhalt; dekorative oder leere Sections sind nicht zulässig.</li>
                <li>Zusammengehörige Formularfelder und Detailinformationen werden in einer Section gebündelt. Für wiederholte Einzeldatensätze bleiben Karten zuständig.</li>
                <li>Sections dürfen verschachtelte Layouts enthalten, werden aber nicht ineinander verschachtelt.</li>
            </ul>
        </section>

        <section class="wc-card" id="akkordeon">
            <div class="wc-card__header">
                <div>
                    <h2 class="wc-card__title">Akkordeon</h2>
                    <p class="wc-card__subtitle">Globaler kompakter Standard: dezente Icons, leichte Titel und platzsparende Kopfzeilen.</p>
                </div>
                <?= Ui::badge('Verbindlicher Standard', 'success', 'check') ?>
            </div>
            <details class="wc-accordion" open>
                <summary class="wc-accordion__summary">
                    <span class="wc-accordion__icon" aria-hidden="true" uk-icon="credit-card"></span>
                    <span class="wc-accordion__heading">
                        <span class="wc-accordion__title">Zahlungsbedingungen</span>
                        <span class="wc-accordion__subtitle">Netto-Zahlungsziel, Fakturenlauf und mehrstufige Skontoregeln.</span>
                    </span>
                    <span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span>
                </summary>
                <div class="wc-accordion__body">
                    <div class="wc-stack wc-stack--vertical">
                        <?= Ui::textField('catalog_accordion_payment_days', 'Netto-Zahlungsziel', '30', ['inputmode' => 'numeric'], 'Fälligkeit ohne Abzug in Tagen.') ?>
                        <?= Ui::textField('catalog_accordion_invoice_cycle', 'Fakturenlauf', '30', ['inputmode' => 'numeric'], 'Abstand zwischen Fakturenläufen in Tagen.') ?>
                    </div>
                </div>
            </details>
            <details class="wc-accordion">
                <summary class="wc-accordion__summary">
                    <span class="wc-accordion__icon" aria-hidden="true" uk-icon="info"></span>
                    <span class="wc-accordion__heading">
                        <span class="wc-accordion__title">Unternehmensprofil</span>
                        <span class="wc-accordion__subtitle">Geschlossene Ausgangsdarstellung mit weiterhin sichtbarer fachlicher Einordnung.</span>
                    </span>
                    <span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span>
                </summary>
                <div class="wc-accordion__body">
                    <p class="uk-margin-remove">Der Inhalt wird erst nach bewusster Aktivierung sichtbar.</p>
                </div>
            </details>
            <ul class="wc-guideline-list">
                <li>Das Akkordeon verwendet natives <code>details</code>/<code>summary</code> mit <code>wc-accordion</code>, <code>wc-accordion__summary</code>, <code>wc-accordion__heading</code> und <code>wc-accordion__body</code>.</li>
                <li>Der hinterlegte Kopf mit fachlichem Icon, Titel und Chevron ist verbindlich. Eine kurze Beschreibung ist optional. Farben und Abstände stammen aus dem globalen Design-System; keine seitenlokalen Ersatzstile.</li>
                <li>Der Standard verwendet 16-px-Titel mit Schriftgewicht 600, neutrale 20-px-Icons ohne Kacheln, 8-px-Listenabstände und keine Schatten oder Farbstreifen. Titel und Zusatzinformation stehen auf breiten Ansichten nebeneinander, bis 800 px untereinander. Eine zusätzliche Kompaktklasse ist nicht erforderlich.</li>
                <li>Das Chevron ist die verbindliche Zustandsanzeige. Der gesamte Summary-Bereich ist mindestens 44 px hoch und per Tastatur bedienbar.</li>
                <li>Bei neuen Abläufen ist zunächst der wichtigste Bereich geöffnet. Bei einer Stilanpassung bleiben vorhandene Öffnungszustände und Bedienabläufe erhalten. Bereiche mit Validierungsfehlern oder einem direkten Sprungziel werden automatisch geöffnet.</li>
                <li>Inhalte, die gleichzeitig verglichen werden müssen, gehören nicht in getrennte geschlossene Akkordeons. Neue Strukturen bleiben flach; vorhandene fachliche Verschachtelungen werden durch eine reine Stilanpassung nicht umgebaut.</li>
                <li>Fachliche Buttons, Links und Formularfelder gehören in den Body. Ausdrücklich sortierbare Listen wie Zusatzleistungen und Lagerlogistik verwenden als einzige Ausnahme das führende Icon als <code>wc-accordion__handle</code>: 44 × 44 px Ziehfläche, Tooltip und zugänglicher Name, Pfeiltasten sowie Escape zum Abbrechen. Die gemeinsame Komponente <code>accordion-sort.js</code> verschiebt innerhalb der Liste; gespeichert wird mit dem bestehenden Formular. Andere Akkordeons bleiben unsortierbar.</li>
                <li>Bestehende Seiten werden bei beauftragten Überarbeitungen angepasst. Auswahlelemente wie Tag-Picker behalten ihre eigene Komponente.</li>
            </ul>
            <h3 class="wc-section__title uk-margin-top">Leistungsübersicht</h3>
            <div class="wc-accordion-list">
                <details class="wc-accordion">
                    <summary class="wc-accordion__summary">
                        <span class="wc-accordion__icon" aria-hidden="true" uk-icon="list"></span>
                        <span class="wc-accordion__heading">
                            <span class="wc-accordion__title">Telefonisches Aviso</span>
                            <span class="wc-accordion__subtitle">€ 7,40 je Lieferung</span>
                        </span>
                        <span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span>
                    </summary>
                    <div class="wc-accordion__body">Zusatzleistung je Lieferung.</div>
                </details>
            </div>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Aktions-Badges</h2><p class="wc-card__subtitle">Kompakte Kennzeichnung einer Entscheidung mit den globalen Aktionsfarben.</p></div></div>
            <div class="wc-stack">
                <?= Ui::actionBadge('Annehmen', 'positive', 'check') ?>
                <?= Ui::actionBadge('Änderung anfordern', 'review', 'pencil') ?>
                <?= Ui::actionBadge('Ablehnen', 'negative', 'close') ?>
                <?= Ui::actionBadge('Keine Aktion', 'neutral', 'minus') ?>
            </div>
            <ul class="wc-guideline-list"><li>Immer Verb und Icon verwenden; Farbe allein genügt nicht.</li><li>Badges zeigen eine Aktion oder Entscheidung, ersetzen aber keinen primären Button.</li><li>Positiv, Prüfung und negativ behalten systemweit dieselbe Bedeutung.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half" id="geaenderte-werte">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Geänderte Werte</h2><p class="wc-card__subtitle">Hervorhebung eines neu berechneten Werts in Vorschauen.</p></div></div>
            <div class="wc-stack"><span>Bisher € 2,06</span><span>Neu <strong class="wc-text--changed">€ 2,11</strong></span></div>
            <ul class="wc-guideline-list"><li>Klasse <code>wc-text--changed</code> mit dem Token <code>--wc-color-danger</code>.</li><li>Nur zusammen mit Beschriftung oder Spaltenkopf („Neu“) verwenden.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Paginierung</h2><p class="wc-card__subtitle">Gesamtmenge, Seitengröße und Navigation folgen überall demselben Muster.</p></div></div>
            <div class="wc-pagination wc-pagination--catalog">
                <div class="wc-pagination__meta">26–50 von 143</div>
                <div class="wc-pagination__size"><label>Einträge pro Seite</label><select class="wc-select wc-pagination__select"><option>25</option><option>50</option><option>100</option></select></div>
                <nav class="wc-pagination__links" aria-label="Beispiel Seitennavigation">
                    <a class="wc-pagination__link wc-pagination__link--direction" href="#">‹ <span>Zurück</span></a><a class="wc-pagination__link" href="#">1</a><span class="wc-pagination__link is-active" aria-current="page">2</span><a class="wc-pagination__link" href="#">3</a><span class="wc-pagination__ellipsis">…</span><a class="wc-pagination__link" href="#">6</a><a class="wc-pagination__link wc-pagination__link--direction" href="#"><span>Weiter</span> ›</a>
                </nav>
            </div>
            <ul class="wc-guideline-list"><li>Die Suche filtert zuerst den Gesamtbestand; erst danach wird paginiert.</li><li>Die aktive Seite ist dunkel, nicht grün, damit sie nicht wie eine Aktion wirkt.</li><li>Klickflächen sind mindestens 44 px groß; mobil stapelt sich die Leiste.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Toast-Meldungen</h2><p class="wc-card__subtitle">Kurzlebige Rückmeldungen für abgeschlossene Aktionen; keine dauerhaften Fachhinweise.</p></div></div>
            <div class="wc-stack">
                <button type="button" class="wc-button wc-button--secondary" data-wc-toast-demo="success">Erfolg anzeigen</button>
                <button type="button" class="wc-button wc-button--secondary" data-wc-toast-demo="warning">Warnung anzeigen</button>
                <button type="button" class="wc-button wc-button--secondary" data-wc-toast-demo="danger">Fehler anzeigen</button>
                <button type="button" class="wc-button wc-button--secondary" data-wc-toast-demo="info">Info anzeigen</button>
            </div>
            <ul class="wc-guideline-list"><li>Unten rechts, mobil über die gesamte verfügbare Breite.</li><li>Maximal vier Meldungen gleichzeitig; neueste Meldung unten.</li><li>Fehler verwenden <code>role=alert</code>; Hover und Tastaturfokus pausieren den Timer.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Buttons</h2><p class="wc-card__subtitle">Eine primäre Aktion pro Bereich. Löschen immer eindeutig und mit Bestätigung.</p></div></div>
            <div class="wc-stack">
                <?= Ui::button('Speichern', '', 'primary', 'check') ?>
                <?= Ui::button('Abbrechen', '', 'secondary', 'close') ?>
                <?= Ui::button('Löschen', '', 'danger', 'trash') ?>
                <?= Ui::button('Weitere Aktion', '', 'ghost', 'more') ?>
                <?= Ui::button('Deaktiviert', '', 'secondary', 'ban', ['disabled' => true]) ?>
            </div>
        </section>

        <section class="wc-card wc-catalog-half" id="file-picker">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Dateiwähler &amp; Drag-and-drop</h2><p class="wc-card__subtitle">Jeder Upload bietet standardmäßig Dateiauswahl und Drag-and-drop über dieselbe globale Komponente.</p></div><?= Ui::badge('Verbindlicher Standard', 'success', 'check') ?></div>
            <div class="wc-field">
                <label class="wc-field__label" for="design-system-file-picker">Dokumente</label>
                <?= Ui::filePicker('design_system_files[]', 'design-system-file-picker', true, '.pdf,.doc,.docx,.xls,.xlsx') ?>
                <span class="wc-field__help">Dateien ablegen oder auswählen · PDF, DOCX oder XLSX · maximal 25 MB je Datei</span>
            </div>
            <ul class="wc-guideline-list"><li>Neue Uploads verwenden verbindlich <code>Ui::filePicker()</code>; bestehende native Dateifelder werden global auf dieselbe Komponente angehoben.</li><li>Drag-and-drop ergänzt den nativen Dateidialog. Tastaturbedienung und mobile Dateiauswahl bleiben vollständig erhalten.</li><li>Einzel- oder Mehrfachauswahl und sichtbare Dateitypen werden über <code>multiple</code> und <code>accept</code> definiert.</li><li>Dateityp, Dateigröße und Berechtigung werden unabhängig davon immer serverseitig validiert.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half" id="icon-buttons">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Icon-Buttons</h2><p class="wc-card__subtitle">Kompakte Tabellen- und Werkzeugaktionen ohne sichtbare Beschriftung.</p></div><?= Ui::badge('44 × 44 px', 'info', 'move') ?></div>
            <div class="wc-stack">
                <?= Ui::button('', '', 'secondary', 'pencil', ['type' => 'button', 'class' => 'wc-button--icon', 'aria-label' => 'Bearbeiten', 'title' => 'Bearbeiten']) ?>
                <?= Ui::button('', '', 'secondary', 'download', ['type' => 'button', 'class' => 'wc-button--icon', 'aria-label' => 'Herunterladen', 'title' => 'Herunterladen']) ?>
                <?= Ui::button('', '', 'danger', 'trash', ['type' => 'button', 'class' => 'wc-button--icon', 'aria-label' => 'Löschen', 'title' => 'Löschen']) ?>
            </div>
            <ul class="wc-guideline-list"><li>Icon-Buttons sind immer quadratisch und mindestens 44 × 44 px groß; <code>wc-button--small</code> darf die Klickfläche nicht verkleinern.</li><li>Jeder Icon-Button benötigt ein eindeutiges <code>aria-label</code> und denselben Text als <code>title</code>.</li><li>Nur allgemein verständliche Icons verwenden. Destruktive Aktionen behalten die negative Farbsemantik und eine Bestätigung.</li><li>Zusammengehörige Tabellenaktionen stehen rechtsbündig in <code>w-table-actions</code>.</li></ul>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Status</h2><p class="wc-card__subtitle">Status beschreibt einen Zustand. Für Entscheidungen werden ausschließlich Aktions-Badges verwendet.</p></div></div>
            <div class="wc-stack">
                <?= Ui::badge('Angenommen', 'success', 'check') ?><?= Ui::badge('Warte auf Freigabe', 'warning', 'clock') ?><?= Ui::badge('Abgelehnt', 'danger', 'ban') ?><?= Ui::badge('In Bearbeitung', 'info', 'pencil') ?><?= Ui::badge('Entwurf', 'neutral', 'file-edit') ?><?= Ui::badge('Marke', 'primary', 'bolt') ?>
            </div>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Formularfelder</h2><p class="wc-card__subtitle">Beschriftung über dem Feld, Hilfetext darunter, Fehler direkt am betroffenen Feld.</p></div></div>
            <div class="wc-stack wc-stack--vertical">
                <?= Ui::textField('catalog_company', 'Unternehmen', 'Musterfirma GmbH', ['required' => true], 'Der Firmenname laut Stammdaten.') ?>
                <?= Ui::textField('catalog_reference', 'Referenz', '', ['placeholder' => 'z. B. Ausschreibung 2026']) ?>
                <?= Ui::textField('catalog_error', 'E-Mail-Adresse', 'unvollstaendig', ['type' => 'email'], '', 'Bitte eine gültige E-Mail-Adresse eingeben.') ?>
                <div class="wc-field"><label class="wc-field__label" for="catalog-select">Auswahlfeld</label><select class="wc-select" id="catalog-select"><option>Bitte auswählen</option><option selected>Stückgut</option><option>Teilladung</option><option>Komplettladung</option></select><div class="wc-field__help">Auswahllisten verwenden dieselbe Höhe und Fokusdarstellung.</div></div>
            </div>
        </section>

        <section class="wc-card wc-catalog-half" id="tag-picker">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Tag-Auswahl</h2><p class="wc-card__subtitle">Kompakte Mehrfachauswahl mit sichtbaren Tags, ohne das Formular aufzuklappen.</p></div><?= Ui::badge('Global aktiv', 'success', 'check') ?></div>
            <div class="wc-field">
                <span class="wc-field__label" id="catalogTagPickerLabel">Tags</span>
                <details class="wc-tag-picker" data-wc-tag-picker data-max-chips="2">
                    <summary class="wc-tag-picker__summary" aria-labelledby="catalogTagPickerLabel" aria-describedby="catalogTagPickerHint">
                        <span class="wc-tag-picker__icon" aria-hidden="true" uk-icon="tag"></span>
                        <span class="wc-tag-picker__selection" data-wc-tag-picker-selection><span class="wc-tag-chip" style="--wc-tag-color:#82bc21">Bestandskunde</span><span class="wc-tag-chip" style="--wc-tag-color:#175cd3">Export</span></span>
                        <span class="wc-tag-picker__chevron" aria-hidden="true" uk-icon="chevron-down"></span>
                    </summary>
                    <div class="wc-tag-picker__panel">
                        <div class="wc-tag-picker__panel-header"><span>Tags auswählen</span><button class="wc-tag-picker__clear" type="button" data-wc-tag-picker-clear>Auswahl löschen</button></div>
                        <div class="wc-tag-picker__options" role="group" aria-labelledby="catalogTagPickerLabel">
                            <label class="wc-tag-picker__option" data-wc-tag-name="Bestandskunde" data-wc-tag-color="#82bc21"><input class="wc-check__control" data-wc-tag-picker-input type="checkbox" checked><span class="wc-tag-picker__dot" style="--wc-tag-color:#82bc21" aria-hidden="true"></span><span class="wc-tag-picker__option-name">Bestandskunde</span></label>
                            <label class="wc-tag-picker__option" data-wc-tag-name="Export" data-wc-tag-color="#175cd3"><input class="wc-check__control" data-wc-tag-picker-input type="checkbox" checked><span class="wc-tag-picker__dot" style="--wc-tag-color:#175cd3" aria-hidden="true"></span><span class="wc-tag-picker__option-name">Export</span></label>
                            <label class="wc-tag-picker__option" data-wc-tag-name="Rahmenvertrag" data-wc-tag-color="#9a5b00"><input class="wc-check__control" data-wc-tag-picker-input type="checkbox"><span class="wc-tag-picker__dot" style="--wc-tag-color:#9a5b00" aria-hidden="true"></span><span class="wc-tag-picker__option-name">Rahmenvertrag</span></label>
                        </div>
                        <div class="wc-tag-picker__footer"><span id="catalogTagPickerHint">Ein Treffer muss alle ausgewählten Tags besitzen.</span><strong data-wc-tag-picker-count>2 ausgewählt</strong></div>
                    </div>
                </details>
            </div>
            <ul class="wc-guideline-list">
                <li>Für Tags wird global <code>wc-tag-picker</code> verwendet; ein einzelnes Auswahlfeld bleibt ein natives <code>wc-select</code>.</li>
                <li>Der geschlossene Picker hat dieselbe Höhe, denselben Rahmen, Radius und Fokuszustand wie andere Formularfelder.</li>
                <li>Höchstens zwei ausgewählte Tags erscheinen als Chips im Feld; weitere werden platzsparend als Anzahl zusammengefasst.</li>
                <li>Die Liste öffnet als schwebendes Panel und verändert weder Filterzeile noch nachfolgenden Inhalt. Escape und ein Klick außerhalb schließen sie.</li>
                <li>Farbe unterstützt nur die Wiedererkennung. Tag-Name und Checkbox zeigen Auswahl und Bedeutung immer zusätzlich als Text beziehungsweise Zustand.</li>
                <li>Die Verknüpfung mehrerer Tags – etwa „alle“ oder „mindestens einer“ – wird im Fuß des Pickers eindeutig erklärt.</li>
            </ul>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Auswahlkomponenten</h2><p class="wc-card__subtitle">Große Klickflächen und eindeutig erkennbare Zustände.</p></div></div>
            <div class="wc-stack wc-stack--vertical">
                <?= Ui::checkbox('catalog_active', 'Zugang aktiv', true, '1', 'Der externe Anfragezugang kann verwendet werden.') ?>
                <?= Ui::checkbox('catalog_notify', 'Benachrichtigung senden', false, '1', 'Der zuständige Benutzer erhält eine E-Mail.') ?>
                <label class="wc-radio"><input class="wc-radio__control" type="radio" name="catalog_transport" checked><span class="wc-radio__text"><strong>Stückgut</strong><small>Standardauswahl mit erklärendem Hilfetext.</small></span></label>
                <label class="wc-radio"><input class="wc-radio__control" type="radio" name="catalog_transport"><span class="wc-radio__text"><strong>Komplettladung</strong><small>Alternative Transportart.</small></span></label>
                <label class="wc-switch"><input class="wc-switch__control" type="checkbox" checked><span><strong>Automatische Erinnerung</strong></span></label>
            </div>
        </section>

        <section class="wc-card">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Hinweise und Rückmeldungen</h2><p class="wc-card__subtitle">Semantische Hinweise besitzen eine feste, systemweite Bedeutung.</p></div></div>
            <div class="wc-stack wc-stack--vertical">
                <?= Ui::alert('Die Änderungen wurden erfolgreich gespeichert.', 'success', 'Gespeichert') ?>
                <?= Ui::alert('Für dieses Angebot ist noch eine Freigabe erforderlich.', 'warning', 'Prüfung notwendig') ?>
                <?= Ui::alert('Die Anfrage konnte nicht verarbeitet werden. Fehlerreferenz: DS-2026-001', 'danger', 'Fehler') ?>
                <?= Ui::alert('Diese Einstellung wirkt sich global auf alle Oberflächen aus.', 'info', 'Information') ?>
            </div>
        </section>

        <section class="wc-card">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Registerkarten</h2><p class="wc-card__subtitle">Ein globales Muster für Kundenakt, Leads, Angebote und Einstellungen.</p></div></div>
            <p class="wc-field__help">Mandantenreiter verwenden zusätzlich <code>wc-tenant-switcher</code>. Die gemeinsame <code>wc-tenant-toolbar</code> dockt unter der Hauptnavigation an. Ein bestehender direkter Speicherbutton mit <code>data-tenant-save</code> wird rechts als Speichern-Icon erreichbar; Vorschauaktionen bleiben unverändert. Reiter scrollen horizontal, die 44-px-Speicheraktion bleibt sichtbar.</p>
            <nav class="wc-tabs" aria-label="Beispiel Registerkarten"><a class="wc-tabs__item is-active" href="#" aria-current="page"><span uk-icon="comment"></span> Leads</a><a class="wc-tabs__item" href="#"><span uk-icon="file-text"></span> Angebote</a><a class="wc-tabs__item" href="#"><span uk-icon="location"></span> Adressen</a><a class="wc-tabs__item" href="#"><span uk-icon="database"></span> Stammdaten</a></nav>
        </section>

        <section class="wc-card" id="workflow-reiter">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Nummerierte Ablaufschritte</h2><p class="wc-card__subtitle">Globale Erweiterung der Seitenreiter: Nummer, Bereich und fachlicher Status. Auf schmalen Ansichten horizontal scrollbar; der Inhalt bleibt einspaltig.</p></div></div>
            <nav class="w-tabs-nav wc-workflow-nav" aria-label="Beispiel nummerierte Ablaufschritte">
            <?php foreach(['Erfassung','Originale','Preisanfragen','Bearbeitung','Ergebnisse','Freigabe','Abgabe'] as $index=>$label): ?>
                <a class="w-tab-button wc-workflow-nav__step" href="#workflow-reiter" <?= $index===0?'aria-current="step"':'' ?>><span class="wc-workflow-nav__text"><strong><?= $index+1 ?>. <?= e($label) ?></strong><small><?= $index===0?'Erfasst':(in_array($index,[2,3],true)?'Optional':'Offen') ?></small></span></a>
            <?php endforeach; ?>
            </nav>
            <p class="wc-field__help">Formulare mit zusammengesetzter Livesuche verwenden neutrale Feld-Wrapper im wc-form-grid--pickers, damit Eingabekanten und Labels fluchten. Native Links mit aria-current="step". Der Reiterwechsel verändert keinen Geschäftsstatus. Fehlende Voraussetzungen stehen beim jeweiligen Bereich; ungespeicherte Formulare werden vor dem Verlassen geschützt.</p>
        </section>

        <section class="wc-card">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Tabellen</h2><p class="wc-card__subtitle">Aktionen rechts, Status als Badge und gleichbleibende Abstände.</p></div><?= Ui::button('Neu anlegen', '', 'primary', 'plus') ?></div>
            <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Unternehmen</th><th>Ansprechpartner</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
                <tr><td><strong>Musterfirma GmbH</strong><div class="wc-field__help">K-10025</div></td><td>Max Mustermann</td><td><?= Ui::badge('Aktiv', 'success') ?></td><td><div class="w-table-actions"><?= Ui::button('Bearbeiten', '', 'secondary', 'pencil', ['class' => 'wc-button--small']) ?></div></td></tr>
                <tr><td><strong>Beispiel Logistik AG</strong><div class="wc-field__help">K-10026</div></td><td>Anna Beispiel</td><td><?= Ui::badge('Prüfen', 'warning') ?></td><td><div class="w-table-actions"><?= Ui::button('Bearbeiten', '', 'secondary', 'pencil', ['class' => 'wc-button--small']) ?></div></td></tr>
            </tbody></table></div>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Leerer Zustand</h2><p class="wc-card__subtitle">Ein leerer Bereich erklärt den nächsten sinnvollen Schritt.</p></div></div>
            <?= Ui::emptyState('Noch keine Angebote vorhanden', 'Erstellen Sie das erste Angebot direkt aus dem Kundenakt.', 'file-text') ?>
        </section>

        <section class="wc-card wc-catalog-half">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Ladezustand</h2><p class="wc-card__subtitle">Keine springenden Layouts und keine leeren weißen Flächen.</p></div></div>
            <div class="wc-stack wc-stack--vertical"><div class="wc-skeleton"></div><div class="wc-skeleton"></div><div class="wc-skeleton"></div></div>
        </section>

        <section class="wc-card" id="regeln">
            <div class="wc-card__header"><div><h2 class="wc-card__title">Verbindliche Entwicklungsregeln</h2><p class="wc-card__subtitle">Eine neue Oberfläche gilt erst als fertig, wenn diese Kriterien erfüllt sind.</p></div></div>
            <ul class="wc-rule-list">
                <li><div><strong>Vorhandene Komponente verwenden</strong><div class="wc-field__help">Neue Sonderlösungen sind nur nach Erweiterung des Design-Systems zulässig.</div></div></li>
                <li><div><strong>Ausschließlich Design-Tokens</strong><div class="wc-field__help">Keine neuen Hex-Farben, Schatten, Radien oder Schriftdefinitionen direkt in Seiten.</div></div></li>
                <li><div><strong>Keine Inline-Styles</strong><div class="wc-field__help">Gestaltung gehört in die zentrale Design-System-Datei.</div></div></li>
                <li><div><strong>Desktop, Mobil und Tastatur prüfen</strong><div class="wc-field__help">Klickflächen mindestens 44 px, sichtbarer Fokus und kontrollierte Tabellen.</div></div></li>
                <li><div><strong>UI-Katalog aktualisieren</strong><div class="wc-field__help">Neue globale Komponenten werden auf dieser Seite dokumentiert.</div></div></li>
            </ul>
            <div class="wc-code">php tools/design-system-audit.php --strict &lt;geänderte-ui-dateien&gt;</div>
        </section>
    </div>
</div>
<?php \page_end(); ?>
