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

    public static function customerSendAllowed(array $offer, ?\PDO $pdo=null, ?int $actor=null, bool $lock=true): bool {
        // Die Bearbeitungssperre schützt ausschließlich den Angebotsinhalt und darf den Versand nicht blockieren.
        // Fachlich freigegebene Angebote dürfen gesendet werden. Ein bereits auf "Gesendet" stehendes Angebot
        // und ein bereits angenommenes Angebot dürfen erneut versendet werden, auch ohne eigenen Approval-Status.
        $status = \App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        if(self::status($offer)==='approved'||in_array($status,['approved','sent'],true))return true;
        if($status==='accepted'&&!in_array(self::status($offer),['requested','rejected'],true))return true;
        if(in_array(self::status($offer),['requested','rejected'],true)||!in_array($status,['draft','prepared','created','calculation','review','ready','change_requested'],true))return false;
        if($actor===null){
            if(!class_exists(\App\Auth\Auth::class))return false;
            $actor=(int)(\App\Auth\Auth::user()['id']??0);
        }
        if($actor<1)return false;
        $pdo??=\App\Core\Database::pdo();
        return !(new ApprovalRequirementService($pdo))->required($actor,'offers',isset($offer['tenant_id'])?(int)$offer['tenant_id']:null,$lock);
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
