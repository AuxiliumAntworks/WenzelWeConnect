<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferStatusService;

final class OfferStatusRenderer
{
    public static function badge(string $status, array $labels, ?array $approvalDetails = null, ?string $downloadedAt = null, ?string $acceptedAt = null, array $colors = []): string
    {
        $statusKey = OfferStatusService::key($status);
        if (!$labels) {
            foreach (OfferStatusService::defaults() as $row) { $labels[(string)$row[0]] = (string)$row[1]; }
        }
        $class = match ($statusKey) {
            'accepted','approved' => 'w-badge-active',
            'sent','delivered','downloaded','viewed','approval_pending','review','calculation','change_requested' => 'w-badge-locked',
            'rejected','expired','cancelled','archived' => 'w-badge-disabled',
            default => 'w-badge-inactive',
        };
        $background = \App\Services\OfferStatusColorService::color($statusKey, $colors);
        $style = 'background-color:'.$background.';color:'.\App\Services\OfferStatusColorService::textColor($background);
        $label = OfferStatusService::label($status, $labels);
        $attributes = '';
        $eventAt = match ($statusKey) { 'downloaded' => $downloadedAt, 'accepted' => $acceptedAt, default => null };
        if ($eventAt !== null && trim($eventAt) !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', trim($eventAt));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $plain = ($statusKey === 'accepted' ? 'Angenommen am ' : 'Zuletzt heruntergeladen am ').$date->format('d.m.Y').' um '.$date->format('H:i').' Uhr';
                $tooltip = json_encode(['title'=>$plain, 'pos'=>'top'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $attributes = ' tabindex="0" title="'.e($plain).'" aria-label="'.e($label.'. '.$plain).'" uk-tooltip="'.e($tooltip).'"';
            }
        }
        if ($statusKey === 'approval_pending' && $approvalDetails !== null) {
            $lines = [];
            foreach ($approvalDetails as $decision) {
                $name = trim((string)($decision['approver_name'] ?? '')) ?: 'Kontakt #'.(int)($decision['approver_contact_id'] ?? 0);
                $decisionLabel = match ((string)($decision['status'] ?? 'pending')) {
                    'approved' => 'Freigegeben',
                    'rejected' => 'Abgelehnt',
                    'pending' => 'Noch offen',
                    default => 'Status unbekannt',
                };
                $lines[] = $name.': '.$decisionLabel;
            }
            if (!$lines) { $lines[] = 'Keine Freigebenden hinterlegt.'; }
            $plain = implode("\n", $lines);
            $tooltip = json_encode(['title'=>implode('<br>', array_map('e', $lines)), 'pos'=>'top'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $attributes = ' tabindex="0" title="'.e($plain).'" aria-label="'.e($label.'. '.$plain).'" uk-tooltip="'.e($tooltip).'"';
        }
        return '<span class="uk-label '.$class.'" style="'.$style.'"'.$attributes.'>'.e($label !== '' ? $label : '—').'</span>';
    }

    public static function rows(array $offers, array $labels, array $colors = []): array
    {
        foreach ($offers as &$offer) {
            $offer['status_key'] = OfferStatusService::key((string)($offer['status'] ?? 'draft'));
            $acceptedAt = $offer['accepted_at'] ?? null;
            if (!$acceptedAt && ($offer['customer_response_status'] ?? '') === 'accepted') {
                $acceptedAt = $offer['customer_response_at'] ?? null;
            }
            $offer['status_html'] = self::badge((string)($offer['status'] ?? ''), $labels, $offer['approval_details'] ?? null, $offer['downloaded_at'] ?? null, $acceptedAt, $colors);
        }
        unset($offer);
        return $offers;
    }
}
