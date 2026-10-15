<?php

declare(strict_types=1);

namespace App\Views;

final class OfferContactCardRenderer
{
    public static function multiple(string $label, array $contacts, int $offerId, bool $canEdit = true): string
    {
        $contacts = array_values(\App\Services\PersonNameService::sorted(array_filter($contacts, static fn(mixed $contact): bool => is_array($contact))));
        if ($contacts === []) {
            return '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card">'
                .'<div class="w-kpi-label">'.\e($label).'</div>'
                .'<div class="w-card-title">Nicht ausgewählt</div>'
                .($canEdit ? '<div class="w-small w-muted"><a href="/system/offers/edit?id='.(int)$offerId.'">Jetzt festlegen</a></div>' : '')
                .'</div>';
        }

        $html = '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card">';
        $html .= '<div class="w-kpi-label">'.\e($label).'</div>';
        foreach ($contacts as $index => $contact) {
            $roleLine = trim((string)(($contact['role_title'] ?? '') ?: ($contact['department_name'] ?? '')));
            $phoneLine = trim((string)((($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')) ?: '—'));
            $emailLine = trim((string)(($contact['email'] ?? '') ?: '—'));
            $showOnPdf = (int)($contact['assignment_show_on_pdf'] ?? 1) === 1;

            $html .= '<div'.($index > 0 ? ' class="uk-margin-small-top"' : '').'>';
            $html .= '<div class="w-card-title">'.\e((\App\Services\PersonNameService::listLabel($contact) ?: '—')).'</div>';
            $html .= '<div class="w-small w-muted">'.\e($roleLine !== '' ? $roleLine : '—').'</div>';
            $html .= '<div class="w-small">'.\e($emailLine).' · '.\e($phoneLine).'</div>';
            if (!$showOnPdf) {
                $html .= '<div class="w-small w-muted uk-margin-small-top"><span uk-icon="warning"></span> Ausgewählt, aber nicht im PDF angedruckt.</div>';
            }
            $html .= '</div>';
        }
        $html .= '</div>';

        return $html;
    }
    public static function render(string $label, ?array $contact, int $offerId, bool $canEdit = true): string {
    if ($contact) {
        $showOnPdf = ((int)($contact['assignment_show_on_pdf'] ?? 1) === 1);
        $roleLine = trim((string)(($contact['role_title'] ?? '') ?: ($contact['department_name'] ?? '')));
        $phoneLine = (string)((($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')) ?: '—');
        $html = '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card">';
        $html .= '<div class="w-kpi-label">'.e($label).'</div>';
        $html .= '<div class="w-card-title">'.e((\App\Services\PersonNameService::listLabel($contact) ?: '—')).'</div>';
        $html .= '<div class="w-small w-muted">'.e($roleLine ?: '—').'</div>';
        $html .= '<div class="w-small">'.e((string)(($contact['email'] ?? '') ?: '—')).' · '.e($phoneLine).'</div>';
        if (!$showOnPdf) {
            $html .= '<div class="w-small w-muted uk-margin-small-top"><span uk-icon="warning"></span> Ausgewählt, aber nicht im PDF angedruckt.</div>';
        }
        $html .= '</div>';
        return $html;
    }
    return '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">'.e($label).'</div><div class="w-card-title">Nicht ausgewählt</div>'.($canEdit ? '<div class="w-small w-muted"><a href="/system/offers/edit?id='.(int)$offerId.'">Jetzt festlegen</a></div>' : '').'</div>';
}

}
