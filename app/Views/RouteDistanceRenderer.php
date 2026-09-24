<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\RouteDistanceService;

final class RouteDistanceRenderer
{
    public static function durationLabel(int $seconds): string
    {
        if ($seconds <= 0) { return '—'; }
        $minutes = (int)round($seconds / 60);
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        if ($hours > 0) { return $hours.' Std. '.str_pad((string)$rest, 2, '0', STR_PAD_LEFT).' Min.'; }
        return $rest.' Min.';
    }

    public static function customerSection(array $routes, int $customerId, bool $canEdit): void
    {
        echo '<div id="customer-routes" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="addresses" role="tabpanel" aria-labelledby="customer-tab-button-addresses" hidden>';
        echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Gespeicherte Routen</h3><div class="w-small w-muted">Europaweit berechnete Straßenentfernungen mit unveränderlichem Adress-Snapshot.</div></div><a class="uk-button w-primary uk-button-small" href="/system/tools/route-distance?customer_id='.(int)$customerId.'"><span uk-icon="world"></span> Entfernung berechnen</a></div>';
        echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Route</th><th>Absender</th><th>Empfänger</th><th>Entfernung</th><th>Berechnet</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
        foreach ($routes as $route) {
            $sender = trim((string)($route['sender_company'] ?? ''));
            $senderSub = trim((string)($route['sender_street'] ?? '').', '.(string)($route['sender_zip'] ?? '').' '.(string)($route['sender_city'] ?? '')).' · '.\App\Services\CountryDisplayService::name((string)($route['sender_country_code'] ?? ''));
            $recipient = trim((string)($route['recipient_company'] ?? ''));
            $recipientSub = trim((string)($route['recipient_street'] ?? '').', '.(string)($route['recipient_zip'] ?? '').' '.(string)($route['recipient_city'] ?? '')).' · '.\App\Services\CountryDisplayService::name((string)($route['recipient_country_code'] ?? ''));
            $distance = number_format(((int)($route['distance_m'] ?? 0))/1000, 1, ',', '.').' km';
            $calculated = !empty($route['calculated_at']) ? date('d.m.Y H:i', strtotime((string)$route['calculated_at'])) : '—';
            echo '<tr><td><strong>'.e((string)($route['route_name'] ?? 'Route')).'</strong><div class="w-small w-muted">'.e((string)($route['route_provider'] ?? RouteDistanceService::PROVIDER)).'</div></td>';
            echo '<td>'.($sender !== '' ? '<strong>'.e($sender).'</strong><br>' : '').'<span class="w-small">'.e($senderSub).'</span></td>';
            echo '<td>'.($recipient !== '' ? '<strong>'.e($recipient).'</strong><br>' : '').'<span class="w-small">'.e($recipientSub).'</span></td>';
            echo '<td><strong>'.e($distance).'</strong><div class="w-small w-muted">'.e(\App\Views\RouteDistanceRenderer::durationLabel((int)($route['duration_s'] ?? 0))).'</div></td>';
            echo '<td>'.e($calculated).'</td><td class="uk-text-right"><div class="uk-flex uk-flex-right uk-flex-wrap" style="gap:6px"><a class="uk-button uk-button-default uk-button-small" href="/system/tools/route-distance?route_id='.(int)$route['id'].'"><span uk-icon="refresh"></span> Verwenden</a>';
            if ($canEdit) {
                echo '<form method="post" action="/system/tools/route-distance/delete" onsubmit="return confirm(\'Gespeicherte Route wirklich löschen?\');">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$route['id'].'"><input type="hidden" name="customer_id" value="'.(int)$customerId.'"><button class="uk-button uk-button-danger uk-button-small" type="submit" title="Route löschen"><span uk-icon="trash"></span></button></form>';
            }
            echo '</div></td></tr>';
        }
        if (!$routes) { echo '<tr><td colspan="6" class="w-muted">Noch keine Route bei diesem Kunden gespeichert.</td></tr>'; }
        echo '</tbody></table></div></div>';
    }
}
