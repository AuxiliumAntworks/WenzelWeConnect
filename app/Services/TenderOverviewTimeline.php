<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class TenderOverviewTimeline
{
    public static function date(?string $value): ?DateTimeImmutable
    {
        if (!$value) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('Europe/Vienna'));
        return $date && $date->format('Y-m-d H:i:s') === $value && $date->format('Y') !== '0000' ? $date : null;
    }

    public static function build(array $tender,array $rules,?array $approval,?array $submission,string $createdAt): array
    {
        $events = [];
        $add = static function(?string $date,string $title,string $detail) use (&$events): void {
            $parsed = self::date($date);
            if ($parsed) $events[] = ['at'=>$date,'title'=>$title,'detail'=>$detail];
        };
        $add($tender['created_at'] ?? null,'Ausschreibung erstellt','Projektstart');
        if ($approval) {
            $add($approval['created_at'] ?? null,($approval['mode'] ?? '') === 'none' ? 'Ohne Freigabe bestätigt' : 'Freigabe angefordert',self::approvalLabel($approval));
            foreach ($approval['decisions'] ?? [] as $decision) {
                $add($decision['decided_at'] ?? null,'Freigabeentscheidung',($decision['name'] ?? '').' · '.self::decisionLabel((string)$decision['status']));
            }
            $add($approval['reopened']['occurred_at'] ?? null,'Zur Bearbeitung geöffnet','Frühere Freigabe aufgehoben');
        }
        $add($submission['submitted_at'] ?? null,'Ausschreibung abgegeben','Tatsächlicher Abgabezeitpunkt');
        $add($createdAt,'Stand der Übersicht','PDF erstellt');
        $add($tender['submission_deadline'] ?? null,'Abgabefrist','Stichtag für die Angebotsabgabe');
        foreach ($rules as $rule) {
            $due = TenderReminderService::generalReminderDueAt($tender,$rule,new DateTimeZone('Europe/Vienna'));
            $events[] = ['at'=>$due?->format('Y-m-d H:i:s'),'title'=>trim((string)($rule['title'] ?? '')) ?: TenderReminderService::generalReminderKindLabel((string)$rule['reminder_kind']),
                'detail'=>((($rule['status_code'] ?? 'active') === 'active') ? 'Aktiver Reminder' : 'Inaktiver Reminder').($due ? '' : ' · Keine Abgabefrist gesetzt')];
        }
        usort($events,static fn(array $a,array $b):int=>strcmp($a['at'] ?? '9999',$b['at'] ?? '9999'));
        return $events;
    }

    public static function approvalLabel(?array $approval): string
    {
        if (!$approval) return 'Keine Freigaberunde vorhanden';
        return ['prepared'=>'Ohne Freigabe bestätigt','pending'=>'Freigabe ausstehend','approved'=>'Intern freigegeben',
            'rejected'=>'Abgelehnt','withdrawn'=>'Zur Bearbeitung geöffnet','stopped'=>'Teilnahme beendet'][$approval['status']] ?? (string)$approval['status'];
    }
    public static function decisionLabel(string $status): string
    {
        return ['pending'=>'Ausstehend','approved'=>'Freigegeben','rejected'=>'Abgelehnt'][$status] ?? $status;
    }
}
