<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string) file_get_contents($root.'/app/Http/Controller/DesignSettingsController.php');
$layout = (string) file_get_contents($root.'/app/Admin/Layout.php');
$view = (string) file_get_contents($root.'/app/Views/settings/design.php');
$css = (string) file_get_contents($root.'/public/assets/design-system/wc-design-system.css');

$keys = [
    'button_height_px',
    'button_font_size_px',
    'button_font_weight',
    'button_line_height_percent',
    'button_text_transform',
    'button_padding_horizontal_px',
    'button_content_gap_px',
    'button_border_width_px',
    'button_border_radius_px',
    'button_icon_size_px',
    'button_shadow_x_px',
    'button_shadow_y_px',
    'button_shadow_blur_px',
    'button_shadow_spread_px',
    'button_shadow_color',
    'button_shadow_opacity_percent',
    'button_hover_lift_px',
    'button_transition_ms',
    'button_focus_width_px',
    'button_disabled_opacity_percent',
    'button_text_color',
    'button_background_color',
    'button_border_color',
    'button_hover_text_color',
    'button_hover_background_color',
    'button_hover_border_color',
    'button_focus_color',
    'button_primary_text_color',
    'button_primary_background_color',
    'button_primary_border_color',
    'button_primary_hover_text_color',
    'button_primary_hover_background_color',
    'button_primary_hover_border_color',
    'button_main_action_text_color',
    'button_main_action_background_color',
    'button_main_action_border_color',
    'button_main_action_hover_text_color',
    'button_main_action_hover_background_color',
    'button_main_action_hover_border_color',
    'button_danger_text_color',
    'button_danger_background_color',
    'button_danger_border_color',
    'button_danger_hover_text_color',
    'button_danger_hover_background_color',
    'button_danger_hover_border_color',
    'button_ghost_text_color',
    'button_ghost_hover_text_color',
    'button_ghost_hover_background_color',
    'button_ghost_hover_border_color',
];

foreach ($keys as $key) {
    foreach (['controller' => $controller, 'layout' => $layout, 'view' => $view] as $sourceName => $source) {
        if (!str_contains($source, $key)) {
            fwrite(STDERR, "Missing button setting {$key} in {$sourceName}.\n");
            exit(1);
        }
    }
}

foreach ([
    '--wc-button-font-size',
    '--wc-button-font-weight',
    '--wc-button-line-height',
    '--wc-button-text-transform',
    '--wc-button-padding-inline',
    '--wc-button-content-gap',
    '--wc-button-border-width',
    '--wc-button-border-radius',
    '--wc-button-icon-size',
    '--wc-button-shadow',
    '--wc-button-hover-lift',
    '--wc-button-transition',
    '--wc-button-focus-width',
    '--wc-button-disabled-opacity',
    '--wc-button-text-color',
    '--wc-button-background-color',
    '--wc-button-border-color',
    '--wc-button-hover-text-color',
    '--wc-button-hover-background-color',
    '--wc-button-hover-border-color',
    '--wc-button-focus-color',
    '--wc-button-primary-text-color',
    '--wc-button-primary-background-color',
    '--wc-button-primary-hover-background-color',
    '--wc-button-main-action-text-color',
    '--wc-button-main-action-background-color',
    '--wc-button-main-action-hover-text-color',
    '--wc-button-danger-text-color',
    '--wc-button-danger-background-color',
    '--wc-button-danger-hover-background-color',
    '--wc-button-ghost-text-color',
    '--wc-button-ghost-hover-background-color',
    '--wc-click-target-min: var(--wc-control-height)',
    'width: var(--wc-control-height)',
    'height: var(--wc-control-height)',
] as $needle) {
    if (!str_contains($css, $needle)) {
        fwrite(STDERR, "Missing global button CSS invariant: {$needle}\n");
        exit(1);
    }
}

if (!str_contains($view, '<h3 class="wc-card__title">Buttons</h3>')
    || !str_contains($view, 'Farben werden je Variante getrennt gepflegt')
    || !str_contains($view, 'Hauptfunktion hellgrün')
    || !str_contains($view, 'Icon-Buttons übernehmen automatisch die Farben ihrer Variante')
    || !str_contains($view, 'data-button-css-variable')
    || !str_contains($view, 'Eckenradius in px')) {
    fwrite(STDERR, "Button settings section is incomplete.\n");
    exit(1);
}

echo "design_button_settings_test: ok\n";
