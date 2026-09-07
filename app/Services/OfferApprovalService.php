<?php
declare(strict_types=1);

namespace App\Services;


final class OfferApprovalService
{
    public static function statusMeta(string $status): array {
        return match ($status) {
            'requested' => ['label'=>'Freigabe angefordert','class'=>'uk-label-warning','icon'=>'clock','ok'=>false],
            'approved' => ['label'=>'Freigegeben','class'=>'w-badge-active','icon'=>'check','ok'=>true],
            'rejected' => ['label'=>'Abgelehnt','class'=>'uk-label-danger','icon'=>'ban','ok'=>false],
            default => ['label'=>'Nicht angefordert','class'=>'w-badge-disabled','icon'=>'lock','ok'=>false],
        };
    }

    public static function status(array $offer): string {
        return trim((string)($offer['approval_status'] ?? '')) ?: 'not_requested';
    }

    public static function customerSendAllowed(array $offer): bool {
        // Die Bearbeitungssperre schützt ausschließlich den Angebotsinhalt und darf den Versand nicht blockieren.
        // Fachlich freigegebene Angebote dürfen gesendet werden. Ein bereits auf "Gesendet" stehendes Angebot
        // darf ebenfalls erneut versendet werden, auch wenn historische Datensätze keinen Approval-Status enthalten.
        $status = \App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        return \App\Services\OfferApprovalService::status($offer) === 'approved' || in_array($status, ['approved','sent'], true);
    }

    public static function notePlain(?string $value): string {
        $raw = trim((string)$value);
        if ($raw === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($raw)) {
            $plain = trim(editorjs_plain_text($raw));
            return $plain;
        }
        return $raw;
    }

    public static function noteHtml(?string $value): string {
        $plain = \App\Services\OfferApprovalService::notePlain($value);
        if ($plain === '') { return ''; }
        return nl2br(e($plain));
    }
}
