<?php

namespace App\Http\Controller;

use App\Admin\Layout;
use App\Auth\Auth;

final class DesignPatternController extends AbstractController
{
    public function show(): string
    {
        \require_login();
        Auth::requirePermission('settings.design');

        if (TenantDesignController::enabled()) { $this->redirect('/system/settings/tenant-design?scope=0&mode=patterns',303); }
        return $this->preview();
    }

    public function preview(array $tenantDesign = []): string
    {
        $settings = Layout::settings();

        return $this->render('settings/design-patterns', [
            'tenantDesign' => $tenantDesign,
            'settings' => $settings,
            'tokens' => $this->tokens($settings),
            'actionColors' => [
                'positive' => (string)($settings['project_action_color_accept'] ?? '#82BC21'),
                'review' => (string)($settings['project_action_color_change'] ?? '#FBBA02'),
                'negative' => (string)($settings['project_action_color_reject'] ?? '#D93025'),
            ],
            'tabDesign' => [
                'style' => (string)($settings['tab_design_style'] ?? 'modern'),
                'alignment' => (string)($settings['tab_design_alignment'] ?? 'left'),
                'size' => (string)($settings['tab_design_size'] ?? 'standard'),
            ],
        ]);
    }

    /** @return array<int,array{label:string,key:string,value:string,role:string}> */
    private function tokens(array $settings): array
    {
        $tokens = [
            ['Primärfarbe', 'color_primary', '#82BC21', 'primary'],
            ['Hauptfunktion hellgrün', 'color_main_action_light', '#EAF6D5', 'main-action'],
            ['Dunkle Fläche', 'color_background_dark', '#111429', 'dark'],
            ['Hintergrund', 'color_background_light', '#F5F5F5', 'background'],
            ['Text', 'color_text', '#000000', 'text'],
            ['Oberfläche', 'color_surface', '#FFFFFF', 'surface'],
            ['Erfolg', 'color_success', '#2E7D32', 'success'],
            ['Warnung', 'color_warning', '#9A5B00', 'warning'],
            ['Fehler', 'color_danger', '#B42318', 'danger'],
            ['Information', 'color_info', '#175CD3', 'info'],
        ];

        return array_map(static function (array $row) use ($settings): array {
            [$label, $key, $fallback, $role] = $row;
            return [
                'label' => $label,
                'key' => $key,
                'value' => (string)($settings[$key] ?? $fallback),
                'role' => $role,
            ];
        }, $tokens);
    }
}
