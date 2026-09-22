<?php
declare(strict_types=1);

namespace App\Views;

final class DashboardGreetingRenderer
{
    public static function render(array $data): void {
        extract($data, EXTR_SKIP);
        echo '<section class="uk-card uk-card-default uk-card-body w-card w-dashboard-greeting uk-margin-bottom">';
        echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap" style="gap:16px">';
        echo '<div><div class="w-small w-muted">'.e($now->format('d.m.Y H:i')).' · '.e($scopeLabel).'</div><h2 class="uk-margin-small-top uk-margin-remove-bottom">'.e($greeting).'</h2><p class="uk-text-lead uk-margin-small-top uk-margin-remove-bottom">'.e($quoteText).'</p></div>';
        echo '<a class="uk-button uk-button-default uk-button-small" href="/system/settings/dashboard-greetings"><span uk-icon="settings"></span> Begrüßungen</a>';
        echo '</div></section>';
    }
}
