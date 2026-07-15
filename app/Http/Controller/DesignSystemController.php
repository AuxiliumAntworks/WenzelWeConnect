<?php

namespace App\Http\Controller;

use App\Auth\Auth;

final class DesignSystemController extends AbstractController
{
    public function show(): string
    {
        \require_admin();
        Auth::requirePermission('settings.design');

        return $this->render('settings/design-system', [
            'actionColors' => \wenzel_portal_action_colors(),
            'tokens' => $this->tokens(),
        ]);
    }

    /** @return array<int,array{label:string,token:string,swatch:string}> */
    private function tokens(): array
    {
        return [
            ['label' => 'Primärfarbe', 'token' => '--wc-color-primary', 'swatch' => 'primary'],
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
