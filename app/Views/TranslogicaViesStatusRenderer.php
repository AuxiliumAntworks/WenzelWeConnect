<?php

declare(strict_types=1);

namespace App\Views;

use App\Admin\Ui;

/**
 * Anzeige „VIES-Prüfungen“ und „VIES“ auf der Seite Translogica-Abgleich (Nutzerauftrag 19.11.2026).
 * Dieselbe Ausgabe für die Erstdarstellung und die Live-Aktualisierung (JSON), damit beide nicht auseinanderlaufen.
 */
final class TranslogicaViesStatusRenderer
{
    /** @param array{open:int,vies:string,last_attempt_at:?string,last_error:string} $status */
    public static function openText(array $status): string
    {
        return $status['open'] > 0 ? $status['open'].' offen' : 'keine offen';
    }

    /** @param array{open:int,vies:string,last_attempt_at:?string,last_error:string} $status */
    public static function viesHtml(array $status): string
    {
        if ($status['vies'] === 'unknown' || $status['last_attempt_at'] === null) {
            return Ui::badge('noch keine Abfrage', 'neutral');
        }
        $time = strtotime($status['last_attempt_at']);
        $html = $status['vies'] === 'ok' ? Ui::badge('erreichbar', 'success', 'check') : Ui::badge('gestört', 'danger', 'warning');
        $html .= ' · letzte Abfrage '.e($time ? date('d.m.Y H:i:s', $time) : $status['last_attempt_at']);
        if ($status['vies'] === 'error' && $status['last_error'] !== '') {
            $html .= '<div class="w-small uk-text-danger">'.e($status['last_error']).'</div>';
        }
        return $html;
    }
}
