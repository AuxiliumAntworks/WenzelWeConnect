<?php

namespace App\Http\Controller;

use App\Admin\Layout;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class DesignSystemController extends AbstractController
{
    public function show(): string
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) return (new TenantDesignParameterController())->page('design-system');
        \require_login();
        Auth::requirePermission('settings.design');

        return $this->render('settings/design-system', [
            'actionColors' => \App\Services\OfferPortalPresentationService::actionColors(\App\Core\Database::pdo()),
            'spacingValues' => $this->spacingValues(),
            'tokens' => $this->tokens(),
        ]);
    }

    public function saveSpacing(): never
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) { echo (new TenantDesignParameterController())->page('design-system'); exit; }
        \require_login();
        Auth::requirePermission('settings.design');
        \csrf_check();

        try {
            $definitions = [
                'spacing_inline_px' => ['Inline-Abstand', 8],
                'spacing_field_px' => ['Feldgruppen-Abstand', 12],
                'spacing_block_px' => ['Block-Abstand', 16],
                'spacing_section_px' => ['Section-Abstand', 24],
                'spacing_page_px' => ['Seiten-Abstand', 32],
            ];
            $values = [];
            foreach ($definitions as $key => [$label, $default]) {
                $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
                if ($value === false || $value < 4 || $value > 64 || $value % 4 !== 0) {
                    throw new RuntimeException($label.' muss zwischen 4 und 64 px liegen und durch 4 teilbar sein.');
                }
                $values[$key] = $value;
            }
            $ordered = array_values($values);
            $sorted = $ordered;
            sort($sorted, SORT_NUMERIC);
            if ($ordered !== $sorted) {
                throw new RuntimeException('Die Abstände müssen von Inline bis Seite aufsteigend angeordnet sein.');
            }

            $statement = Database::pdo()->prepare(
                'INSERT INTO design_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) '
                .'VALUES (:key,:value,"number",:label,:description,1,NOW(),NOW()) '
                .'ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_type=VALUES(setting_type),label=VALUES(label),description=VALUES(description),is_active=1,updated_at=NOW()'
            );
            foreach ($definitions as $key => [$label, $default]) {
                $statement->execute([
                    ':key' => $key,
                    ':value' => (string)$values[$key],
                    ':label' => $label,
                    ':description' => 'Globaler semantischer Abstand im WeConnect Design-System in Pixel.',
                ]);
            }
            Audit::log('design.spacing.updated', \current_user_id(), 'design_settings', 'spacing', $values);
            $this->redirect('/system/settings/design-system?spacing_saved=1#abstaende');
        } catch (Throwable $exception) {
            $this->redirect('/system/settings/design-system?spacing_error='.rawurlencode($exception->getMessage()).'#abstaende');
        }
    }

    /** @return array<string,int> */
    private function spacingValues(): array
    {
        $settings = Layout::settings();
        $defaults = [
            'spacing_inline_px' => 8,
            'spacing_field_px' => 12,
            'spacing_block_px' => 16,
            'spacing_section_px' => 24,
            'spacing_page_px' => 32,
        ];
        foreach ($defaults as $key => $default) {
            $value = (int)($settings[$key] ?? $default);
            $defaults[$key] = $value >= 4 && $value <= 64 && $value % 4 === 0 ? $value : $default;
        }
        return $defaults;
    }

    /** @return array<int,array{label:string,token:string,swatch:string}> */
    private function tokens(): array
    {
        return [
            ['label' => 'Primärfarbe', 'token' => '--wc-color-primary', 'swatch' => 'primary'],
            ['label' => 'Hauptfunktion hellgrün', 'token' => '--wc-color-main-action-light', 'swatch' => 'main-action'],
            ['label' => 'Dunkle Markenfarbe', 'token' => '--wc-color-dark', 'swatch' => 'dark'],
            ['label' => 'Hintergrund', 'token' => '--wc-color-background', 'swatch' => 'background'],
            ['label' => 'Oberfläche', 'token' => '--wc-color-surface', 'swatch' => 'surface'],
            ['label' => 'Erfolg', 'token' => '--wc-color-success', 'swatch' => 'success'],
            ['label' => 'Warnung', 'token' => '--wc-color-warning', 'swatch' => 'warning'],
            ['label' => 'Fehler', 'token' => '--wc-color-danger', 'swatch' => 'danger'],
            ['label' => 'Information', 'token' => '--wc-color-info', 'swatch' => 'info'],
        ];
    }
}
