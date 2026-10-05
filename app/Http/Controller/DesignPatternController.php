<?php

namespace App\Http\Controller;

use App\Admin\Layout;
use App\Auth\Auth;
use App\Core\{Database, Env};
use App\Tenancy\TenantDesignService;
use DomainException;
use InvalidArgumentException;

final class DesignPatternController extends AbstractController
{
    public function show(): string
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) return (new TenantDesignParameterController())->page('design-patterns');
        Auth::requireLogin();
        if (Env::get('TENANT_PERMISSION_UI') === '1' && Env::get('TENANT_DESIGN_UI') === '1') {
            header('Cache-Control: no-store');
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                http_response_code(403);
                return 'Designvorschau ist im Ansichtswechsel gesperrt.';
            }
            try {
                $service = new TenantDesignService(Database::pdo());
                $actor = (int) Auth::user()['id'];
                $scope = $service->patternScope($actor, $_GET['scope'] ?? null);
                $panel = $service->load($actor, $scope);
                $menu=$scope>0?(new \App\Tenancy\TenantMenuService(Database::pdo()))->read($scope)['values']:[];
                return \App\Tenancy\TenantMenuPresentation::withPreview($menu,fn()=>Layout::withDesignPreview($panel['effective'], fn() => $this->preview([
                    'panel' => $panel, 'scope' => $scope, 'draft' => null, 'draftId' => '',
                    'mode' => 'patterns', 'patternsOnly' => true,
                    'canEditDesign' => TenantDesignController::enabled(),
                ])));
            } catch (DomainException $e) {
                http_response_code(403);
                return \e($e->getMessage());
            } catch (InvalidArgumentException $e) {
                http_response_code(422);
                return \e($e->getMessage());
            }
        }
        Auth::requirePermission('settings.design');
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
