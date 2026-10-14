<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeInterface;

/** Shared decision rules for diagnostics and dispatch; no database or mail access. */
final class OfferReminderDecisionService
{
    public static function check(array $offer, string $type, bool $enabled, int $days, int $repeatDays, bool $statusAllowed, string $recipient, ?DateTimeInterface $now = null): array
    {
        $isCustomer = $type === 'customer';
        $deliveryAt = trim((string)($offer['effective_delivery_at'] ?? ''));
        $dueAt = $isCustomer ? trim((string)($offer['customer_reminder_due_at'] ?? '')) : trim((string)($offer['sales_reminder_due_at'] ?? ''));
        if ($dueAt === '') { $dueAt = \App\Services\ReminderDateService::dueFromDelivery($deliveryAt, $days); }
        $sentAt = $isCustomer ? trim((string)($offer['customer_reminder_sent_at'] ?? '')) : trim((string)($offer['sales_reminder_sent_at'] ?? ''));
        $lastError = $isCustomer ? trim((string)($offer['customer_reminder_last_error'] ?? '')) : trim((string)($offer['sales_reminder_last_error'] ?? ''));
        $result = 'ausgeschlossen';
        $reason = '';
        $level = 'muted';
        if (!$enabled) { $reason = 'Reminder global deaktiviert'; }
        elseif ($days <= 0) { $reason = 'Tage = 0 / deaktiviert'; }
        elseif (!$statusAllowed) { $reason = 'Status nicht für Reminder freigegeben'; }
        elseif ($deliveryAt === '') { $reason = 'kein Versand-/Zustelldatum gefunden'; }
        elseif ($sentAt !== '' && $repeatDays <= 0) { $reason = 'Reminder bereits gesendet'; }
        elseif ($sentAt !== '' && $repeatDays > 0 && !\App\Services\ReminderDateService::isDue($dueAt, $now)) { $reason = 'Wiedererinnerung noch nicht fällig'; }
        elseif (!\App\Services\ReminderDateService::isDue($dueAt, $now)) { $reason = 'noch nicht fällig'; $result = 'bald fällig'; $level = 'warning'; }
        elseif ($recipient === '') { $reason = $isCustomer ? 'Kunden-E-Mail fehlt' : 'Kundenbetreuer-E-Mail fehlt'; $result = 'Fehler'; $level = 'danger'; }
        elseif (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { $reason = 'Empfänger-E-Mail ungültig'; $result = 'Fehler'; $level = 'danger'; }
        else { $reason = 'versandbereit'; $result = 'fällig'; $level = 'success'; }
        if ($lastError !== '' && $result !== 'fällig') { $reason .= ' · letzter Fehler: '.$lastError; }
        return [
            'enabled'=>$enabled,
            'days'=>$days,
            'repeat_days'=>$repeatDays,
            'status_allowed'=>$statusAllowed,
            'delivery_at'=>$deliveryAt,
            'due_at'=>$dueAt,
            'sent_at'=>$sentAt,
            'recipient'=>$recipient,
            'result'=>$result,
            'reason'=>$reason,
            'level'=>$level,
        ];
    }

}
