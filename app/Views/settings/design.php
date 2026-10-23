<?php

use App\Admin\Ui;

/** @var array<string,array<string,mixed>> $settings */
/** @var array<string,array<string,mixed>> $offerSettings */
/** @var array<string,array<string,mixed>> $assets */
/** @var list<string> $errors */
/** @var array<string,string> $savedPdfValues */
/** @var bool $customerDocumentLetterheadAvailable */
/** @var string $customerDocumentLetterheadPath */
/** @var bool $customerDocumentFollowingLetterheadAvailable */
/** @var string $customerDocumentFollowingLetterheadPath */
/** @var bool $customerDocumentPdfPasswordConfigured */
/** @var list<array<string,mixed>> $customerDocumentPdfPasswordHistory */

$designValue = static fn(string $key, string $fallback = ''): string => (string)($settings[$key]['setting_value'] ?? $fallback);
$offerValue = static fn(string $key, string $fallback = ''): string => (string)($offerSettings[$key]['setting_value'] ?? $fallback);
$assetPath = static fn(string $key, string $fallback = ''): string => (string)($assets[$key]['file_path'] ?? $fallback);
$chartDefaults = [
    'chart_revenue_color' => '#82BC21', 'chart_margin_color' => '#111429',
    'chart_team_color_1' => '#82BC21', 'chart_team_color_2' => '#111429', 'chart_team_color_3' => '#2F6FA3',
    'chart_team_color_4' => '#E7A73D', 'chart_team_color_5' => '#8B5FBF', 'chart_team_color_6' => '#2A9D8F',
    'chart_team_color_7' => '#D96C6C', 'chart_team_color_8' => '#65758B',
];
$buttonVariants = [
    'primary' => [
        'label' => 'Primärbutton', 'description' => 'Allgemeine wichtigste Aktion einer Seite.',
        'fields' => [
            ['button_primary_text_color', 'Schriftfarbe', '#111429', '--wc-button-primary-text-color'],
            ['button_primary_background_color', 'Hintergrundfarbe', $designValue('color_primary', '#82BC21'), '--wc-button-primary-background-color'],
            ['button_primary_border_color', 'Rahmenfarbe', $designValue('color_primary', '#82BC21'), '--wc-button-primary-border-color'],
            ['button_primary_hover_text_color', 'Hover-Schriftfarbe', '#111429', '--wc-button-primary-hover-text-color'],
            ['button_primary_hover_background_color', 'Hover-Hintergrundfarbe', $designValue('color_primary', '#78AD1F'), '--wc-button-primary-hover-background-color'],
            ['button_primary_hover_border_color', 'Hover-Rahmenfarbe', $designValue('color_primary', '#78AD1F'), '--wc-button-primary-hover-border-color'],
        ],
    ],
    'main-action' => [
        'label' => 'Hauptfunktion hellgrün', 'description' => 'Hervorgehobene fachliche Hauptfunktion innerhalb eines Bereichs.',
        'fields' => [
            ['button_main_action_text_color', 'Schriftfarbe', $designValue('color_success', '#2E7D32'), '--wc-button-main-action-text-color'],
            ['button_main_action_background_color', 'Hintergrundfarbe', $designValue('color_main_action_light', '#EAF6D5'), '--wc-button-main-action-background-color'],
            ['button_main_action_border_color', 'Rahmenfarbe', $designValue('color_success', '#2E7D32'), '--wc-button-main-action-border-color'],
            ['button_main_action_hover_text_color', 'Hover-Schriftfarbe', '#FFFFFF', '--wc-button-main-action-hover-text-color'],
            ['button_main_action_hover_background_color', 'Hover-Hintergrundfarbe', $designValue('color_success', '#2E7D32'), '--wc-button-main-action-hover-background-color'],
            ['button_main_action_hover_border_color', 'Hover-Rahmenfarbe', $designValue('color_success', '#2E7D32'), '--wc-button-main-action-hover-border-color'],
        ],
    ],
    'secondary' => [
        'label' => 'Sekundärbutton', 'description' => 'Normale Aktion, Navigation und neutrale Tabellenfunktion.',
        'fields' => [
            ['button_text_color', 'Schriftfarbe', '#111429', '--wc-button-text-color'],
            ['button_background_color', 'Hintergrundfarbe', '#FFFFFF', '--wc-button-background-color'],
            ['button_border_color', 'Rahmenfarbe', '#D0D5DD', '--wc-button-border-color'],
            ['button_hover_text_color', 'Hover-Schriftfarbe', '#111429', '--wc-button-hover-text-color'],
            ['button_hover_background_color', 'Hover-Hintergrundfarbe', '#F8FAFC', '--wc-button-hover-background-color'],
            ['button_hover_border_color', 'Hover-Rahmenfarbe', '#98A2B3', '--wc-button-hover-border-color'],
        ],
    ],
    'danger' => [
        'label' => 'Gefahr / Löschen', 'description' => 'Destruktive oder nicht unmittelbar umkehrbare Aktion.',
        'fields' => [
            ['button_danger_text_color', 'Schriftfarbe', '#FFFFFF', '--wc-button-danger-text-color'],
            ['button_danger_background_color', 'Hintergrundfarbe', $designValue('color_danger', '#B42318'), '--wc-button-danger-background-color'],
            ['button_danger_border_color', 'Rahmenfarbe', $designValue('color_danger', '#B42318'), '--wc-button-danger-border-color'],
            ['button_danger_hover_text_color', 'Hover-Schriftfarbe', '#FFFFFF', '--wc-button-danger-hover-text-color'],
            ['button_danger_hover_background_color', 'Hover-Hintergrundfarbe', $designValue('color_danger', '#9E1F15'), '--wc-button-danger-hover-background-color'],
            ['button_danger_hover_border_color', 'Hover-Rahmenfarbe', $designValue('color_danger', '#9E1F15'), '--wc-button-danger-hover-border-color'],
        ],
    ],
    'ghost' => [
        'label' => 'Ghost-Button', 'description' => 'Zurückhaltende Aktion ohne normalen Hintergrund oder Rahmen.',
        'fields' => [
            ['button_ghost_text_color', 'Schriftfarbe', '#111429', '--wc-button-ghost-text-color'],
            ['button_ghost_hover_text_color', 'Hover-Schriftfarbe', '#111429', '--wc-button-ghost-hover-text-color'],
            ['button_ghost_hover_background_color', 'Hover-Hintergrundfarbe', '#F8FAFC', '--wc-button-ghost-hover-background-color'],
            ['button_ghost_hover_border_color', 'Hover-Rahmenfarbe', '#D0D5DD', '--wc-button-ghost-hover-border-color'],
        ],
    ],
];
$footerTemplate = $offerValue('pdf_footer_left_template', '{{offer_number}} / {{customer_name}} / {{offer_date}}');
if (\App\Tenancy\TenantDesignParameterContext::active()) {
    $footerSubmitted=\App\Tenancy\TenantDesignParameterContext::panel()['submitted']['pdf_footer_left_template']??null;
    if(is_string($footerSubmitted))$footerTemplate=$footerSubmitted;
}
$footerAccent = $offerValue('pdf_footer_accent_color', '#82BC21');
$footerFontSize = $offerValue('pdf_font_size_footer', '7.5');
$customerDocumentMarginFallbacks = [
    'left' => $offerValue('pdf_margin_left_mm', '15'),
    'right' => $offerValue('pdf_margin_right_mm', '15'),
    'top' => $offerValue('pdf_margin_top_mm', '20'),
    'bottom' => $offerValue('pdf_margin_bottom_mm', '20'),
];
$customerDocumentFirstTopFallback = (string)max(112.0, (float)str_replace(',', '.', $customerDocumentMarginFallbacks['top']));

\page_start('Design & PDF', 'Globale Gestaltung, Markenmedien und PDF-Ausgabe zentral verwalten.');
require __DIR__.'/../tenancy/design-parameter-toolbar.php';
?>
<link rel="stylesheet" href="/assets/admin/design-settings.css?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/design-settings.css'), 0, 12)) ?>">
<link rel="stylesheet" href="/assets/admin/customer-document-design-settings.css?v=1">
<div class="wc-stack wc-stack--vertical wc-design-settings">
    <?php Ui::alertSaved(); ?>
    <?php if ($savedPdfValues): ?>
        <?php Ui::toast(
            'Offertbedingungen: '.($savedPdfValues['pdf_font_size_offer_terms'] ?? '—').' pt · Icon Bedingungen: '.($savedPdfValues['pdf_terms_list_icon_size_mm'] ?? '—').' mm · Icons global: '.($savedPdfValues['pdf_list_icon_size_mm'] ?? '—').' mm · Frachtmatrix: '.($savedPdfValues['pdf_freight_matrix_row_padding_mm'] ?? '—').' mm · Frachtmatrix über 10 Zeilen: '.($savedPdfValues['pdf_freight_matrix_large_row_padding_mm'] ?? '—').' mm',
            'success',
            'PDF-Werte gespeichert'
        ); ?>
    <?php endif; ?>
    <?php if ($errors): ?>
        <?= Ui::alert(implode(' · ', array_map(static fn($error): string => (string)$error, $errors)), 'danger', 'Speichern nicht vollständig erfolgreich') ?>
    <?php endif; ?>

    <form method="post" action="/system/settings/design/" enctype="multipart/form-data" class="wc-stack wc-stack--vertical" novalidate>
        <?= \csrf_field() ?><?php require __DIR__.'/../tenancy/design-parameter-form.php'; ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="20971520">

        <div class="wc-actionbar wc-design-settings__actionbar">
            <div>
                <h2 class="wc-card__title">Designsystem</h2>
                <p class="wc-card__subtitle">Die Bereiche sind thematisch gegliedert und können unabhängig geöffnet werden.</p>
            </div>
            <div class="wc-actions">
                <?= Ui::button('UI-Katalog', '/system/settings/design-system', 'secondary', 'thumbnails') ?>
                <?= Ui::button('Upload-Info', '/system/settings/upload-info', 'secondary', 'info') ?>
                <?= Ui::button('Speichern', '', 'primary', 'check', ['data-tenant-save' => '', 'type' => 'submit']) ?>
            </div>
        </div>

        <nav class="wc-design-jump" aria-label="Bereiche">
            <?php foreach (['farben' => 'Farben', 'oberflaeche' => 'Oberfläche', 'medien' => 'Medien', 'dokumente' => 'Dokumente', 'leadbericht' => 'Leadbericht', 'pdf' => 'PDF'] as $id => $label): ?>
                <a href="#<?= e($id) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <details class="wc-card wc-design-section" id="farben" open>
            <summary><span><strong>Farben und Diagramme</strong><small>Globale Design-Tokens sowie Umsatz-, Deckungsbeitrags- und Teamfarben</small></span><span uk-icon="chevron-down"></span></summary>
            <div class="wc-design-section__body">
                <h3 class="wc-card__title">Globale Design-Tokens</h3>
                <div class="wc-design-grid wc-design-grid--colors">
                    <?php foreach (['color_primary' => ['Logofarbe / Primärfarbe', '#82BC21'], 'color_main_action_light' => ['Hauptfunktion hellgrün', '#EAF6D5'], 'color_background_dark' => ['Navbar dunkel', '#111429'], 'color_background_light' => ['Hintergrund dezent', '#F5F5F5'], 'color_text' => ['Schriftfarbe', '#000000'], 'color_surface' => ['Oberfläche', '#FFFFFF'], 'color_success' => ['Erfolg / Dunkelgrün', '#2E7D32'], 'color_warning' => ['Warnung', '#9A5B00'], 'color_danger' => ['Fehler', '#B42318'], 'color_info' => ['Information', '#175CD3']] as $key => [$label, $fallback]): ?>
                        <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input wc-color-input" type="color" name="<?= e($key) ?>" value="<?= e($designValue($key, $fallback)) ?>"><small><?= e($designValue($key, $fallback)) ?></small></label>
                    <?php endforeach; ?>
                </div>
                <hr>
                <h3 class="wc-card__title">Kennzahlenkarten</h3>
                <p class="wc-field__help">Die Kreisfarbe gilt auch im normalen Dashboard des aktiven Arbeitsmandanten. Deckkraft: 13 %.</p>
                <div class="wc-design-grid wc-design-grid--two">
                    <label class="wc-design-field">
                        <span>Kreise in Kennzahlenkarten</span>
                        <input class="wc-input wc-color-input" type="color" name="color_card_circle" value="<?= e($designValue('color_card_circle', '#82BC21')) ?>">
                        <small><?= e($designValue('color_card_circle', '#82BC21')) ?></small>
                    </label>
                </div>
                <hr>
                <h3 class="wc-card__title">Diagrammfarben</h3>
                <div class="wc-design-grid wc-design-grid--colors">
                    <?php foreach (['chart_revenue_color' => 'Umsatz', 'chart_margin_color' => 'Deckungsbeitrag'] as $key => $label): ?>
                        <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input wc-color-input" type="color" name="<?= e($key) ?>" value="<?= e($designValue($key, $chartDefaults[$key])) ?>"><small><?= e($designValue($key, $chartDefaults[$key])) ?></small></label>
                    <?php endforeach; ?>
                    <?php for ($index = 1; $index <= 8; $index++): $key = 'chart_team_color_'.$index; ?>
                        <label class="wc-design-field"><span>Teamfarbe <?= $index ?></span><input class="wc-input wc-color-input" type="color" name="<?= e($key) ?>" value="<?= e($designValue($key, $chartDefaults[$key])) ?>"><small><?= e($designValue($key, $chartDefaults[$key])) ?></small></label>
                    <?php endfor; ?>
                </div>
            </div>
        </details>

        <details class="wc-card wc-design-section" id="oberflaeche" open>
            <summary><span><strong>Schrift, Navigation und Registerkarten</strong><small>Globale Texte, Abstände und Darstellung der Admin-Oberfläche</small></span><span uk-icon="chevron-down"></span></summary>
            <div class="wc-design-section__body">
                <div class="wc-design-grid wc-design-grid--two">
                    <?php foreach ([
                        ['font_family', 'Schriftart', 'text', 'Montserrat', '', '', ''],
                        ['admin_brand_title', 'Header Haupttitel', 'text', 'Wenzel Admin', '', '', ''],
                        ['admin_brand_subtitle', 'Header Untertitel', 'text', 'Angebots- und Kalkulationstool', '', '', ''],
                        ['login_brand_subtitle', 'Login Untertitel', 'text', 'Einheitlicher Backend-Zugang', '', '', ''],
                        ['header_logo_height', 'Navbar-Logohöhe in px', 'number', '44', '24', '120', '1'],
                        ['login_logo_height', 'Login-Logohöhe in px', 'number', '92', '40', '260', '1'],
                        ['public_request_logo_height', 'Anfrageformular-Logohöhe Desktop in px', 'number', '88', '48', '180', '1'],
                        ['public_request_logo_height_mobile', 'Anfrageformular-Logohöhe mobil in px', 'number', '58', '36', '120', '1'],
                        ['main_nav_item_spacing', 'Abstand Hauptmenüpunkte in px', 'number', '9', '2', '24', '1'],
                    ] as [$key, $label, $type, $fallback, $min, $max, $step]): ?>
                        <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input" type="<?= e($type) ?>" name="<?= e($key) ?>" value="<?= e($designValue($key, $fallback)) ?>"<?= $min !== '' ? ' min="'.e($min).'"' : '' ?><?= $max !== '' ? ' max="'.e($max).'"' : '' ?><?= $step !== '' ? ' step="'.e($step).'"' : '' ?>></label>
                    <?php endforeach; ?>
                    <label class="wc-design-field"><span>Anzeigedauer Toast-Meldungen in Sekunden</span><input class="wc-input" type="number" min="1.5" max="30" step="0.5" name="toast_duration_seconds" value="<?= e(number_format(((int)$designValue('toast_duration_ms', '5000')) / 1000, 1, '.', '')) ?>"><input type="hidden" name="toast_duration_ms" id="toast-duration-ms" value="<?= e($designValue('toast_duration_ms', '5000')) ?>"><small>Empfohlen: 5 Sekunden</small></label>
                    <label class="wc-design-field"><span>Outlook Add-in: Standardschriftgröße in pt</span><input class="wc-input" type="number" min="8" max="16" step="0.5" name="outlook_addin_font_size_pt" value="<?= e($offerValue('outlook_addin_font_size_pt', '11')) ?>"><small>Gilt für Eingaben, Auswahllisten und Schaltflächen im Outlook Add-in. Standard: 11 pt.</small></label>
                </div>

                <hr>
                <h3 class="wc-card__title">Buttons</h3>
                <p class="wc-card__subtitle">Gemeinsame Maße und Typografie gelten für alle Buttons. Farben werden je Variante getrennt gepflegt; Icon-Buttons übernehmen automatisch die Farben ihrer Variante.</p>
                <div class="wc-button-variant-settings">
                    <?php foreach ($buttonVariants as $variant => $definition): ?>
                        <section class="wc-button-variant-settings__card" data-button-variant-preview="<?= e($variant) ?>">
                            <header class="wc-button-variant-settings__header">
                                <div><h4><?= e($definition['label']) ?></h4><p><?= e($definition['description']) ?></p></div>
                                <div class="wc-button-variant-settings__preview">
                                    <?= Ui::button('Beispiel', '', $variant, 'check') ?>
                                    <?= Ui::button('', '', $variant, 'pencil', ['aria-label' => $definition['label'].' als Icon-Button', 'title' => $definition['label'].' als Icon-Button']) ?>
                                </div>
                            </header>
                            <div class="wc-design-grid wc-design-grid--colors">
                                <?php foreach ($definition['fields'] as [$key, $label, $fallback, $cssVariable]): ?>
                                    <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input wc-color-input" type="color" name="<?= e($key) ?>" value="<?= e($designValue($key, $fallback)) ?>" data-button-css-variable="<?= e($cssVariable) ?>"><small><?= e($designValue($key, $fallback)) ?></small></label>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
                <div class="wc-design-grid wc-design-grid--colors"><label class="wc-design-field"><span>Globale Fokusfarbe</span><input class="wc-input wc-color-input" type="color" name="button_focus_color" value="<?= e($designValue('button_focus_color', '#82BC21')) ?>"><small><?= e($designValue('button_focus_color', '#82BC21')) ?></small></label><label class="wc-design-field"><span>Schattenfarbe</span><input class="wc-input wc-color-input" type="color" name="button_shadow_color" value="<?= e($designValue('button_shadow_color', '#111429')) ?>"><small><?= e($designValue('button_shadow_color', '#111429')) ?></small></label></div>
                <div class="wc-design-grid wc-design-grid--three">
                    <?php foreach ([
                        ['button_height_px', 'Höhe und Icon-Button-Breite in px', '44', '36', '64', '1'],
                        ['button_font_size_px', 'Schriftgröße in px', '14', '10', '24', '1'],
                        ['button_font_weight', 'Schriftstärke', '800', '400', '900', '100'],
                        ['button_line_height_percent', 'Zeilenhöhe in %', '115', '100', '180', '5'],
                        ['button_padding_horizontal_px', 'Horizontaler Innenabstand in px', '16', '4', '32', '1'],
                        ['button_content_gap_px', 'Abstand Icon zu Text in px', '8', '0', '20', '1'],
                        ['button_border_width_px', 'Rahmenbreite in px', '1', '0', '4', '1'],
                        ['button_border_radius_px', 'Eckenradius in px', '12', '0', '32', '1'],
                        ['button_icon_size_px', 'Icongröße in px', '18', '12', '32', '1'],
                        ['button_shadow_x_px', 'Schatten horizontal in px', '0', '-32', '32', '1'],
                        ['button_shadow_y_px', 'Schatten vertikal in px', '4', '-32', '32', '1'],
                        ['button_shadow_blur_px', 'Schatten-Weichzeichnung in px', '12', '0', '64', '1'],
                        ['button_shadow_spread_px', 'Schatten-Ausbreitung in px', '0', '-16', '32', '1'],
                        ['button_shadow_opacity_percent', 'Schatten-Deckkraft in %', '12', '0', '100', '1'],
                        ['button_hover_lift_px', 'Hover-Anhebung in px', '1', '0', '4', '1'],
                        ['button_transition_ms', 'Übergangsdauer in ms', '150', '0', '1000', '25'],
                        ['button_focus_width_px', 'Fokusbreite in px', '3', '0', '8', '1'],
                        ['button_disabled_opacity_percent', 'Deckkraft deaktiviert in %', '50', '20', '100', '5'],
                    ] as [$key, $label, $fallback, $min, $max, $step]): ?>
                        <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input" type="number" name="<?= e($key) ?>" value="<?= e($designValue($key, $fallback)) ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" step="<?= e($step) ?>"></label>
                    <?php endforeach; ?>
                    <label class="wc-design-field"><span>Groß-/Kleinschreibung</span><?= Ui::dropdown('button_text_transform', ['none' => 'Wie eingegeben', 'uppercase' => 'Großbuchstaben'], $designValue('button_text_transform', 'none'), 'button-text-transform') ?></label>
                </div>

                <hr>
                <h3 class="wc-card__title">Registerkarten</h3>
                <div class="wc-design-grid wc-design-grid--three">
                    <label class="wc-design-field"><span>Stil</span><?= Ui::dropdown('tab_design_style', ['modern' => 'Modern / segmentiert', 'underline' => 'Linie / reduziert', 'cards' => 'Karten / hervorgehoben'], $designValue('tab_design_style', 'modern'), 'tab-design-style') ?></label>
                    <label class="wc-design-field"><span>Ausrichtung</span><?= Ui::dropdown('tab_design_alignment', ['left' => 'Links, natürliche Breite', 'stretch' => 'Gesamte Breite'], $designValue('tab_design_alignment', 'left'), 'tab-design-alignment') ?></label>
                    <label class="wc-design-field"><span>Größe</span><?= Ui::dropdown('tab_design_size', ['standard' => 'Standard', 'compact' => 'Kompakt'], $designValue('tab_design_size', 'standard'), 'tab-design-size') ?></label>
                </div>
                <div class="wc-design-tabs-preview" id="tab-design-preview"><button type="button" class="is-active">Übersicht</button><button type="button">Leads <span>12</span></button><button type="button">Angebote <span>5</span></button><button type="button">Adressen <span>3</span></button></div>

                <hr>
                <h3 class="wc-card__title">Admin-Fußzeile</h3>
                <div class="wc-design-grid wc-design-grid--two">
                    <label class="wc-design-field"><span>Firmenname</span><input class="wc-input" name="admin_footer_company_name" value="<?= e($designValue('admin_footer_company_name', 'Wenzel Kalkulation')) ?>"><small>Wert der Variable <code>{company}</code>.</small></label>
                    <label class="wc-design-field wc-design-field--wide"><span>Fußzeilen-Vorlage</span><input class="wc-input" name="admin_footer_template" value="<?= e($designValue('admin_footer_template', '{company} · Professioneller Admin-Bereich · {username} · {date} · {time}')) ?>"><small>Variablen: <code>{company}</code>, <code>{username}</code>, <code>{date}</code>, <code>{time}</code>. Auch <code>{{variable}}</code> ist zulässig. Datum und Uhrzeit werden live aktualisiert.</small></label>
                </div>

                <hr>
                <?php if (\App\Tenancy\TenantDesignParameterContext::active()): ?><input type="hidden" name="design_security_present" value="1"><p class="wc-field__help">Suchmaschinenfreigabe und PDF-Schutzkennwort bleiben systemweite Sicherheitseinstellungen; sie werden nicht kopiert oder vererbt.</p><?php endif; ?>
                <?= Ui::checkbox('seo_noindex_nofollow', 'Suchmaschinen ausschließen', $designValue('seo_noindex_nofollow', '1') === '1', '1', 'Setzt noindex, nofollow, X-Robots-Tag und robots.txt. Für das interne System empfohlen.') ?>
            </div>
        </details>

        <?php require __DIR__.'/design-branding.php'; ?>

        <details class="wc-card wc-design-section" id="dokumente">
            <summary><span><strong>Briefpapier</strong><small>Allgemeine Kundenanschreiben, Angebote, Kooperationsvereinbarungen und Berichte</small></span><span uk-icon="chevron-down"></span></summary>
            <div class="wc-design-section__body">
                <div class="wc-design-grid wc-design-grid--three">
                    <div class="wc-design-upload">
                        <div class="wc-design-upload__preview"><span uk-icon="file-pdf; ratio:2"></span><strong>Anschreiben – Seite 1</strong></div>
                        <label>Briefpapier der ersten Seite</label>
                        <?= Ui::filePicker('customer_document_letterhead_pdf', 'design-customer-document-letterhead', false, 'application/pdf,.pdf') ?>
                        <small>Aktuell: <?= $customerDocumentLetterheadAvailable ? e(basename($customerDocumentLetterheadPath)) : 'nicht hinterlegt' ?> · maximal 10 MB</small>
                        <?= $customerDocumentLetterheadAvailable ? Ui::badge('Aktiv', 'success', 'check') : Ui::badge('Fehlt', 'danger', 'warning') ?>
                    </div>
                    <div class="wc-design-upload">
                        <div class="wc-design-upload__preview"><span uk-icon="copy; ratio:2"></span><strong>Anschreiben – ab Seite 2</strong></div>
                        <label>Briefpapier der Folgeseiten</label>
                        <?= Ui::filePicker('customer_document_following_letterhead_pdf', 'design-customer-document-following-letterhead', false, 'application/pdf,.pdf') ?>
                        <small>Aktuell: <?= $customerDocumentFollowingLetterheadAvailable ? e(basename($customerDocumentFollowingLetterheadPath)) : 'nicht hinterlegt' ?> · maximal 10 MB</small>
                        <?= $customerDocumentFollowingLetterheadAvailable ? Ui::badge('Aktiv', 'success', 'check') : Ui::badge('Optional', 'neutral', 'minus-circle') ?>
                    </div>
                    <?php foreach ([
                        ['offer_letterhead_pdf', 'Angebotsdokumente', 'Briefpapier für Angebote'],
                        ['cooperation_letterhead_pdf', 'Kooperationsvereinbarungen', 'Eigenes KV-Briefpapier'],
                        ['report_letterhead_pdf', 'Berichtsdokumente', 'Eigenes Berichtsbriefpapier'],
                    ] as [$key, $title, $label]): ?>
                        <div class="wc-design-upload"><div class="wc-design-upload__preview"><span uk-icon="file-pdf; ratio:2"></span><strong><?= e($title) ?></strong></div><label><?= e($label) ?></label><?= Ui::filePicker($key, 'design-'.$key, false, 'application/pdf,.pdf') ?><small>Aktuell: <?= e($assetPath($key, 'nicht hinterlegt')) ?> · maximal 20 MB</small><?php if ($assetPath($key) !== ''): ?><?= Ui::button('PDF öffnen', (\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl($key):'/system/asset?key='.$key), 'ghost', 'file-pdf', ['target' => '_blank']) ?><?php endif; ?></div>
                    <?php endforeach; ?>
                </div>
                <div class="wc-design-checks"><?= Ui::checkbox('report_pdf_use_letterhead', 'Berichtsbriefpapier als Hintergrund verwenden', $offerValue('report_pdf_use_letterhead', '1') === '1') ?></div>
                <hr>
                <section class="wc-document-type-block">
                    <div class="wc-document-type-block__header">
                        <span class="wc-document-type-block__icon" uk-icon="lock"></span>
                        <div><h4>Bearbeitungsschutz der Kundenanschreiben</h4><small>Alle neu erzeugten Anschreiben werden mit diesem Eigentümerkennwort gegen Bearbeitung geschützt.</small></div>
                        <?= $customerDocumentPdfPasswordConfigured ? Ui::badge('Kennwort aktiv', 'success', 'lock') : Ui::badge('Kennwort fehlt', 'danger', 'warning') ?>
                    </div>
                    <div class="wc-design-grid wc-design-grid--two">
                        <label class="wc-design-field">
                            <span>Neues Schutzkennwort</span>
                            <input class="wc-input" type="password" name="customer_document_pdf_owner_password" minlength="12" maxlength="32" autocomplete="new-password">
                            <small>12 bis 32 Zeichen. Leer lassen, um das aktive Kennwort beizubehalten.</small>
                        </label>
                        <label class="wc-design-field">
                            <span>Schutzkennwort wiederholen</span>
                            <input class="wc-input" type="password" name="customer_document_pdf_owner_password_confirmation" minlength="12" maxlength="32" autocomplete="new-password">
                            <small>Frühere Kennwörter können nicht erneut verwendet werden.</small>
                        </label>
                    </div>
                    <div class="uk-alert-primary uk-margin-small-top" uk-alert>Das PDF kann ohne Kennwort geöffnet und gedruckt werden. Das Eigentümerkennwort wird nur zum Aufheben der Bearbeitungssperre benötigt.</div>
                    <h5 class="uk-margin-top uk-margin-small-bottom">Passworthistorie</h5>
                    <?php if ($customerDocumentPdfPasswordHistory): ?>
                        <table class="wc-table">
                            <thead><tr><th>Änderung</th><th>Benutzer</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($customerDocumentPdfPasswordHistory as $historyIndex => $passwordHistory): ?>
                                <tr>
                                    <td><?= e(date('d.m.Y H:i:s', strtotime((string)$passwordHistory['changed_at']))) ?></td>
                                    <td><?= e((string)($passwordHistory['changed_by_name'] ?: 'System')) ?></td>
                                    <td><?= $historyIndex === 0 ? Ui::badge('Aktuell', 'success') : Ui::badge('Historisch', 'neutral') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="w-small w-muted">Noch kein Schutzkennwort hinterlegt. Bis zur Einrichtung wird keine PDF-Ausgabe erzeugt.</div>
                    <?php endif; ?>
                </section>
                <hr>
                <h3 class="wc-card__title">Seitenränder der Kundenanschreiben</h3>
                <div class="wc-document-type-blocks">
                    <?php foreach ([
                        [
                            'first',
                            'Erste Seite',
                            'Ränder des Textbereichs unterhalb von Anschrift und Datenblock',
                            ['left'=>$customerDocumentMarginFallbacks['left'], 'right'=>$customerDocumentMarginFallbacks['right'], 'top'=>$customerDocumentFirstTopFallback, 'bottom'=>$customerDocumentMarginFallbacks['bottom']],
                        ],
                        [
                            'following',
                            'Folgeseiten',
                            'Eigene Ränder für alle Seiten ab Seite 2',
                            $customerDocumentMarginFallbacks,
                        ],
                    ] as [$pageKey, $pageLabel, $pageHelp, $fallbacks]): ?>
                        <section class="wc-document-type-block">
                            <div class="wc-document-type-block__header">
                                <span class="wc-document-type-block__icon" uk-icon="<?= $pageKey === 'first' ? 'file-text' : 'copy' ?>"></span>
                                <div><h4><?= e($pageLabel) ?></h4><small><?= e($pageHelp) ?></small></div>
                            </div>
                            <div class="wc-design-grid wc-design-grid--two">
                                <?php foreach (['left'=>'Links', 'right'=>'Rechts', 'top'=>'Oben', 'bottom'=>'Unten'] as $side => $sideLabel): ?>
                                    <?php $settingKey = 'customer_document_'.$pageKey.'_margin_'.$side.'_mm'; ?>
                                    <label class="wc-design-field">
                                        <span><?= e($sideLabel) ?> mm</span>
                                        <input class="wc-input" type="number" name="<?= e($settingKey) ?>" value="<?= e($offerValue($settingKey, (string)$fallbacks[$side])) ?>" min="0" max="<?= $side === 'top' ? '250' : '100' ?>" step="0.1">
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
                <hr>
                <h3 class="wc-card__title">Typografie der Kundenanschreiben</h3>
                <div class="wc-document-type-blocks">
                    <section class="wc-document-type-block">
                        <div class="wc-document-type-block__header">
                            <span class="wc-document-type-block__icon" uk-icon="pencil"></span>
                            <div><h4>Betreff</h4><small>Schriftbild und Hervorhebung der Betreffzeile</small></div>
                        </div>
                        <div class="wc-design-grid wc-design-grid--two">
                            <label class="wc-design-field"><span>Schriftart</span><?= Ui::dropdown('customer_document_heading_font_family', ['Montserrat'=>'Montserrat','Helvetica'=>'Helvetica','Times'=>'Times','Courier'=>'Courier'], $offerValue('customer_document_heading_font_family', 'Montserrat'), 'customer-document-heading-font') ?></label>
                            <label class="wc-design-field"><span>Schriftschnitt</span><?= Ui::dropdown('customer_document_heading_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_heading_font_cut', 'bold'), 'customer-document-heading-cut') ?></label>
                            <label class="wc-design-field"><span>Schriftgröße pt</span><input class="wc-input" type="number" name="customer_document_heading_size_pt" value="<?= e($offerValue('customer_document_heading_size_pt', '11')) ?>" min="8" max="24" step="0.1"></label>
                            <label class="wc-design-field"><span>Ausrichtung</span><?= Ui::dropdown('customer_document_heading_alignment', ['left'=>'Links','center'=>'Zentriert','right'=>'Rechts'], $offerValue('customer_document_heading_alignment', 'left'), 'customer-document-heading-alignment') ?></label>
                        </div>
                        <div class="wc-design-checks">
                            <?= Ui::checkbox('customer_document_heading_italic', 'Kursiv darstellen', $offerValue('customer_document_heading_italic', '0') === '1') ?>
                            <?= Ui::checkbox('customer_document_heading_underline', 'Unterstreichen', $offerValue('customer_document_heading_underline', '0') === '1') ?>
                        </div>
                    </section>

                    <section class="wc-document-type-block">
                        <div class="wc-document-type-block__header">
                            <span class="wc-document-type-block__icon" uk-icon="file-text"></span>
                            <div><h4>Fließtext</h4><small>Grundschrift, Zeilenhöhe und Absatzabstand</small></div>
                        </div>
                        <div class="wc-design-grid wc-design-grid--two">
                            <label class="wc-design-field"><span>Schriftart</span><?= Ui::dropdown('customer_document_font_family', ['Montserrat'=>'Montserrat','Helvetica'=>'Helvetica','Times'=>'Times','Courier'=>'Courier'], $offerValue('customer_document_font_family', 'Montserrat'), 'customer-document-font') ?></label>
                            <label class="wc-design-field"><span>Fette Schriftart</span><?= Ui::dropdown('customer_document_bold_font_family', ['Montserrat'=>'Montserrat','Helvetica'=>'Helvetica','Times'=>'Times','Courier'=>'Courier'], $offerValue('customer_document_bold_font_family', 'Montserrat'), 'customer-document-bold-font') ?></label>
                            <label class="wc-design-field"><span>Schriftschnitt</span><?= Ui::dropdown('customer_document_body_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_body_font_cut', 'regular'), 'customer-document-body-cut') ?></label>
                            <label class="wc-design-field"><span>Ausrichtung</span><?= Ui::dropdown('customer_document_body_alignment', ['left'=>'Linksbündig','justify'=>'Blocksatz'], $offerValue('customer_document_body_alignment', 'left'), 'customer-document-body-alignment') ?></label>
                            <label class="wc-design-field"><span>Schriftgröße pt</span><input class="wc-input" type="number" name="customer_document_font_size_pt" value="<?= e($offerValue('customer_document_font_size_pt', '9')) ?>" min="6" max="16" step="0.1"></label>
                            <label class="wc-design-field"><span>Zeilenhöhe als Faktor</span><input class="wc-input" type="number" name="customer_document_line_height" value="<?= e($offerValue('customer_document_line_height', '1.45')) ?>" min="1" max="2.5" step="0.05"></label>
                            <label class="wc-design-field"><span>Absatzabstand mm</span><input class="wc-input" type="number" name="customer_document_paragraph_spacing_mm" value="<?= e($offerValue('customer_document_paragraph_spacing_mm', '4')) ?>" min="0" max="15" step="0.1"></label>
                        </div>
                    </section>

                    <section class="wc-document-type-block">
                        <div class="wc-document-type-block__header">
                            <span class="wc-document-type-block__icon" uk-icon="location"></span>
                            <div><h4>Anschrift</h4><small>Darstellung des DIN-Adressblocks</small></div>
                        </div>
                        <div class="wc-design-grid wc-design-grid--two">
                            <label class="wc-design-field"><span>Schriftschnitt</span><?= Ui::dropdown('customer_document_address_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_address_font_cut', 'regular'), 'customer-document-address-cut') ?><small>Die Schriftart wird vom Fließtext übernommen.</small></label>
                            <label class="wc-design-field"><span>Schriftgröße pt</span><input class="wc-input" type="number" name="customer_document_address_font_size_pt" value="<?= e($offerValue('customer_document_address_font_size_pt', '9')) ?>" min="5" max="16" step="0.1"></label>
                            <label class="wc-design-field"><span>Zeilenabstand mm</span><input class="wc-input" type="number" name="customer_document_address_line_height_mm" value="<?= e($offerValue('customer_document_address_line_height_mm', '4.5')) ?>" min="2" max="10" step="0.1"></label>
                            <label class="wc-design-field"><span>Dachzeile Schriftschnitt</span><?= Ui::dropdown('customer_document_sender_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_sender_font_cut', 'regular'), 'customer-document-sender-cut') ?></label>
                            <label class="wc-design-field"><span>Dachzeile Schriftgröße pt</span><input class="wc-input" type="number" name="customer_document_sender_font_size_pt" value="<?= e($offerValue('customer_document_sender_font_size_pt', '5.5')) ?>" min="4" max="12" step="0.1"></label>
                            <label class="wc-design-field"><span>Dachzeile Abstand unten mm</span><input class="wc-input" type="number" name="customer_document_sender_margin_bottom_mm" value="<?= e($offerValue('customer_document_sender_margin_bottom_mm', '5')) ?>" min="0" max="15" step="0.1"></label>
                            <label class="wc-design-field wc-design-field--wide"><span>Dachzeile / Absenderzeile</span><input class="wc-input" name="customer_document_sender_line" value="<?= e($offerValue('customer_document_sender_line', 'Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf')) ?>" maxlength="500"></label>
                        </div>
                    </section>

                    <section class="wc-document-type-block">
                        <div class="wc-document-type-block__header">
                            <span class="wc-document-type-block__icon" uk-icon="table"></span>
                            <div><h4>Datenblock</h4><small>Kunden- und Dokumentangaben, Position und Typografie</small></div>
                        </div>
                        <div class="wc-design-grid wc-design-grid--two">
                            <label class="wc-design-field"><span>Schriftschnitt Bezeichnungen</span><?= Ui::dropdown('customer_document_meta_label_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_meta_label_font_cut', 'semibold'), 'customer-document-meta-label-cut') ?></label>
                            <label class="wc-design-field"><span>Schriftschnitt Werte</span><?= Ui::dropdown('customer_document_meta_value_font_cut', ['regular'=>'Regular','semibold'=>'Semibold','bold'=>'Bold'], $offerValue('customer_document_meta_value_font_cut', 'regular'), 'customer-document-meta-value-cut') ?></label>
                            <?php foreach ([
                                ['customer_document_meta_x_mm', 'Position von links', '128', '10', '190'],
                                ['customer_document_meta_y_mm', 'Position von oben', '80', '20', '180'],
                                ['customer_document_meta_width_mm', 'Breite', '67', '35', '100'],
                                ['customer_document_meta_height_mm', 'Höhe', '18', '8', '60'],
                                ['customer_document_meta_font_size_pt', 'Schriftgröße pt', '7', '5', '12'],
                                ['customer_document_meta_line_height_mm', 'Zeilenabstand mm', '4', '2', '10'],
                                ['customer_document_meta_date_gap_mm', 'Abstand letzte Datenzeile zu Ort/Datum mm', '3', '0', '30'],
                            ] as [$key, $label, $fallback, $min, $max]): ?>
                                <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input" type="number" name="<?= e($key) ?>" value="<?= e($offerValue($key, $fallback)) ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" step="0.1"></label>
                            <?php endforeach; ?>
                            <div class="wc-design-field wc-design-field--wide"><small>Schriftgröße und Zeilenabstand werden unabhängig angewendet. Der Zeilenabstand verändert die Schriftgröße nicht.</small></div>
                            <label class="wc-design-field wc-design-field--wide"><span>Ort vor dem Datum</span><input class="wc-input" name="customer_document_place" value="<?= e($offerValue('customer_document_place', 'Werndorf')) ?>"></label>
                            <label class="wc-design-field wc-design-field--wide">
                                <span>Zeilen des Datenblocks</span>
                                <textarea class="wc-textarea" name="customer_document_meta_rows" rows="5" data-editorjs="<?= \App\Tenancy\TenantDesignParameterContext::active()?'on':'off' ?>" <?php if (\App\Tenancy\TenantDesignParameterContext::active()): ?>data-editor-preserve-lines data-editor-variables="<?= e(json_encode(\App\Tenancy\TenantDesignParameterText::variables('customer_document_meta_rows'),JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>><?= e($offerValue('customer_document_meta_rows', "Kundennummer|{customer.number}\nDokumentnummer|{document.number}")) ?></textarea>
                                <small>Eine Zeile je Angabe im Format <code>Bezeichnung|Variable</code>. Verfügbar sind unter anderem <code>{customer.name}</code>, <code>{customer.number}</code>, <code>{customer.contact}</code> (Ansprechpartner des Kunden), <code>{contact.name}</code>, <code>{document.number}</code>, <code>{document.title}</code>, <code>{document.subject}</code>, <code>{document.date}</code> und <code>{user.name}</code>.</small>
                            </label>
                        </div>
                    </section>
                </div>
            </div>
        </details>

        <?php require __DIR__.'/lead-report-design.php'; ?>

        <details class="wc-card wc-design-section" id="pdf" open>
            <summary><span><strong>PDF-Ausgabe</strong><small>Seitenränder, Schrift, Icons, Engine und Fußzeile</small></span><span uk-icon="chevron-down"></span></summary>
            <div class="wc-design-section__body">
                <h3 class="wc-card__title">Seitenränder</h3>
                <div class="wc-design-grid wc-design-grid--four">
                    <?php foreach (['pdf_margin_left_mm' => ['Links', '15'], 'pdf_margin_right_mm' => ['Rechts', '15'], 'pdf_margin_top_mm' => ['Oben', '20'], 'pdf_margin_bottom_mm' => ['Unten', '20']] as $key => [$label, $fallback]): ?>
                        <label class="wc-design-field"><span><?= e($label) ?> mm</span><input class="wc-input" type="number" step="0.1" min="0" max="100" name="<?= e($key) ?>" value="<?= e($offerValue($key, $fallback)) ?>"></label>
                    <?php endforeach; ?>
                </div>
                <hr>
                <?php require __DIR__.'/pdf-customer-logo.php'; ?>
                <?php require __DIR__.'/pdf-line-styles.php'; ?>
                <hr>
                <h3 class="wc-card__title">PDF-Schrift</h3>
                <div class="wc-design-grid wc-design-grid--three">
                    <label class="wc-design-field"><span>PDF-Schriftart</span><?= Ui::dropdown('pdf_font_family', ['Helvetica' => 'Helvetica', 'Times-Roman' => 'Times', 'Courier' => 'Courier', 'Montserrat' => 'Montserrat / Webfont'], $offerValue('pdf_font_family', 'Helvetica'), 'pdf-font-family') ?></label>
                    <?php foreach ([
                        ['pdf_font_size_base', 'Standardtextgröße pt', '10', '6', '18', '0.5'],
                        ['pdf_font_size_heading', 'Überschriftgröße pt', '16', '10', '30', '0.5'],
                        ['pdf_font_size_description', 'Beschreibungstext pt', '9', '5', '18', '0.5'],
                        ['pdf_font_size_offer_terms', 'Offertbedingungen pt', $offerValue('pdf_font_size_base', '10'), '5', '18', '0.1'],
                        ['pdf_terms_list_icon_size_mm', 'Icongröße Offert- und Lieferbedingungen mm', $offerValue('pdf_list_icon_size_mm', '3.2'), '1', '12', '0.1'],
                        ['pdf_font_size_footer', 'Fußzeile pt', '7.5', '5', '12', '0.5'],
                        ['pdf_list_icon_size_mm', 'Icongröße Aufzählungen mm', '3.2', '1', '12', '0.1'],
                    ] as [$key, $label, $fallback, $min, $max, $step]): ?>
                        <?php $localeDecimal = in_array($key, ['pdf_font_size_offer_terms', 'pdf_terms_list_icon_size_mm', 'pdf_list_icon_size_mm'], true); ?>
                        <label class="wc-design-field"><span><?= e($label) ?></span><input class="wc-input" type="<?= $localeDecimal ? 'text' : 'number' ?>"<?= $localeDecimal ? ' inputmode="decimal"' : '' ?> step="<?= e($step) ?>" min="<?= e($min) ?>" max="<?= e($max) ?>" name="<?= e($key) ?>" value="<?= e($offerValue($key, $fallback)) ?>"><?php if ($key === 'pdf_font_size_offer_terms'): ?><small>Gilt auch für den Text innerhalb der Aufzählungen.</small><?php elseif ($key === 'pdf_terms_list_icon_size_mm'): ?><small>Nur für Aufzählungen in den Offert- und Lieferbedingungen.</small><?php elseif ($key === 'pdf_list_icon_size_mm'): ?><small>Globale Icongröße für alle anderen Aufzählungen.</small><?php endif; ?></label>
                    <?php endforeach; ?>
                </div>
                <hr>
                <h3 class="wc-card__title">Frachtmatrix</h3>
                <div class="wc-design-grid wc-design-grid--two">
                    <label class="wc-design-field"><span>Zeilenabstand Frachtmatrix mm</span><input class="wc-input" type="text" inputmode="decimal" name="pdf_freight_matrix_row_padding_mm" value="<?= e($offerValue('pdf_freight_matrix_row_padding_mm', '2')) ?>"><small>Werte von 0 bis 10 mm; Komma und Punkt sind zulässig. Gilt ober- und unterhalb des Inhalts jeder Matrixzeile sowie für die Tabellenköpfe.</small></label>
                    <label class="wc-design-field"><span>Zeilenabstand Frachtmatrix über 10 Zeilen mm</span><input class="wc-input" type="text" inputmode="decimal" name="pdf_freight_matrix_large_row_padding_mm" value="<?= e($offerValue('pdf_freight_matrix_large_row_padding_mm', '0.5')) ?>"><small>0 bis 10 mm, Standard: 0,5 mm. Gilt oben und unten je Datenzeile bei mehr als 10 Datenzeilen, für Jahres- und Tagespreisofferten. Höchstens der allgemeine Matrixabstand; Tabellenköpfe zählen nicht mit.</small></label>
                </div>
                <hr>
                <h3 class="wc-card__title">Destinationen-Icons</h3>
                <div class="wc-design-grid wc-design-grid--two">
                    <?php foreach ([
                        ['pdf_destination_pickup_icon_file', 'pdf_destination_pickup_icon_asset', 'Icon Abholung / ausgehend', 'pickup'],
                        ['pdf_destination_delivery_icon_file', 'pdf_destination_delivery_icon_asset', 'Icon Lieferung / eintreffend', 'delivery'],
                    ] as [$fileKey, $assetKey, $label, $fallbackType]): ?>
                        <div class="wc-design-upload wc-destination-icon-setting"><div class="wc-destination-icon-preview" id="preview-<?= e($fallbackType) ?>"><?php if ($assetPath($assetKey) !== ''): ?><img src="<?= e(\App\Tenancy\TenantDesignParameterContext::active()?\App\Tenancy\TenantDesignParameterContext::assetUrl($assetKey):'/system/asset?key='.$assetKey.'&fallback=&v='.rawurlencode((string)($assets[$assetKey]['updated_at']??''))) ?>" alt="<?= e($label) ?>"><?php else: ?><span><?= e(\App\Views\OfferDestinationRenderer::iconFallbackGlyph($fallbackType)) ?></span><?php endif; ?></div><label><?= e($label) ?></label><?= Ui::filePicker($fileKey, 'design-'.$fileKey, false, '.svg,.png,.jpg,.jpeg,.webp', ['data-preview-target' => 'preview-'.$fallbackType]) ?><small>Aktuell: <?= e($assetPath($assetKey, 'Fallback-Symbol aktiv')) ?> · maximal 1 MB</small></div>
                    <?php endforeach; ?>
                </div>
                <hr>
                <?php require __DIR__.'/intermodal-icons.php'; ?>
                <hr>
                <h3 class="wc-card__title">Engine und Ausgabe</h3>
                <div class="wc-design-grid wc-design-grid--two">
                    <label class="wc-design-field"><span>PDF-Engine</span><?= Ui::dropdown('pdf_engine', ['auto' => 'Automatisch: mPDF, sonst Fallback', 'mpdf' => 'mPDF erzwingen', 'native' => 'Native Ausgabe'], $offerValue('pdf_engine', 'auto'), 'pdf-engine') ?></label>
                    <div class="wc-design-checks">
                        <?= Ui::checkbox('pdf_use_letterhead', 'Briefpapier als Hintergrund verwenden', $offerValue('pdf_use_letterhead', '1') === '1') ?>
                        <?= Ui::checkbox('pdf_toc_enabled', 'Inhaltsverzeichnis nach Deckblatt / Einleitung', $offerValue('pdf_toc_enabled', '0') === '1') ?>
                    </div>
                </div>
                <hr>
                <h3 class="wc-card__title">PDF-Fußzeile</h3>
                <div class="wc-design-checks"><?= Ui::checkbox('pdf_footer_enabled', 'Fußzeile in Angebots-PDFs anzeigen', $offerValue('pdf_footer_enabled', '1') === '1') ?></div>
                <div class="wc-form-grid">
                    <div class="wc-field wc-form-grid__wide"><label class="wc-field__label" for="design-parameter-pdf_footer_left_template">Linker Fußzeilentext</label><div><textarea id="design-parameter-pdf_footer_left_template" class="wc-textarea" name="pdf_footer_left_template" data-editorjs="on" data-editor-preserve-lines="1"<?= \App\Services\EditorVariableCatalogService::attributes(\App\Services\PdfFooterTemplateService::variables()) ?>><?= e(\App\Services\PdfFooterTemplateService::editorValue($footerTemplate)) ?></textarea></div><div data-design-source-container><small class="wc-field__help">Mehrere Zeilen und Absätze sind möglich. Über „Variablen“ Angebotsdaten einfügen. Gilt für neu erzeugte Angebots-PDFs.</small></div></div>
                    <div class="wc-field wc-form-grid__third"><label class="wc-field__label" for="design-parameter-pdf_footer_accent_color">Akzentfarbe</label><div><input id="design-parameter-pdf_footer_accent_color" class="wc-input wc-color-input" type="color" name="pdf_footer_accent_color" value="<?= e($footerAccent) ?>"></div><div data-design-source-container></div></div>
                </div>
                <div class="wc-footer-preview" style="--wc-footer-accent:<?= e($footerAccent) ?>;font-size:<?= e($footerFontSize) ?>pt"><span><?= \App\Services\PdfFooterTemplateService::html($footerTemplate, \App\Services\OfferTextVariableService::withBraceAliases(['{{offer_number}}'=>'AN-2026-001', '{{customer_name}}'=>'Musterkunde GmbH', '{{offer_date}}'=>date('d.m.Y')])) ?></span><span>Seite 1 von 3</span></div>
            </div>
        </details>

        <div class="wc-design-settings__footer"><?= Ui::button('Design & PDF speichern', '', 'primary', 'check', ['type' => 'submit']) ?></div>
    </form>
</div>
<script src="/assets/admin/design-settings.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/design-settings.js'), 0, 12)) ?>"></script>
<?php \page_end(); ?>
