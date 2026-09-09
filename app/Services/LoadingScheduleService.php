<?php
declare(strict_types=1);
namespace App\Services;
use Throwable;
final class LoadingScheduleService
{
    public static function days(): array {
    return ['mon'=>'Montag','tue'=>'Dienstag','wed'=>'Mittwoch','thu'=>'Donnerstag','fri'=>'Freitag'];
}
    public static function normalize(mixed $value, string $legacyFrom = '', string $legacyTo = ''): array {
    if (is_string($value) && trim($value) !== '') {
        try { $value=json_decode($value, true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { $value=[]; }
    }
    if (!is_array($value)) { $value=[]; }
    $normalized=[];
    foreach (\App\Services\LoadingScheduleService::days() as $day=>$label) {
        $windows=[];
        foreach (array_slice(is_array($value[$day] ?? null) ? $value[$day] : [], 0, 8) as $window) {
            if (!is_array($window)) { continue; }
            $from=\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($window['from'] ?? ''));
            $to=\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($window['to'] ?? ''));
            if ($from === '' || $to === '' || $from >= $to) { continue; }
            $windows[$from.'-'.$to]=['from'=>$from,'to'=>$to];
        }
        if ($windows) { ksort($windows); $normalized[$day]=array_values($windows); }
    }
    if (!$normalized) {
        $from=\App\Services\PublicRequestFormatter::quarterTimeNormalize($legacyFrom);
        $to=\App\Services\PublicRequestFormatter::quarterTimeNormalize($legacyTo);
        if ($from !== '' && $to !== '' && $from < $to) {
            foreach (\App\Services\LoadingScheduleService::days() as $day=>$label) { $normalized[$day]=[['from'=>$from,'to'=>$to]]; }
        }
    }
    return $normalized;
}
    public static function fromInput(mixed $value): ?string {
    $raw=[];
    foreach (\App\Services\LoadingScheduleService::days() as $day=>$label) {
        $fromValues=is_array($value[$day]['from'] ?? null) ? $value[$day]['from'] : [];
        $toValues=is_array($value[$day]['to'] ?? null) ? $value[$day]['to'] : [];
        $count=max(count($fromValues), count($toValues));
        for ($index=0; $index<$count; $index++) {
            $raw[$day][]=['from'=>(string)($fromValues[$index] ?? ''),'to'=>(string)($toValues[$index] ?? '')];
        }
    }
    $normalized=\App\Services\LoadingScheduleService::normalize($raw);
    return $normalized ? json_encode($normalized, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null;
}
    public static function firstWindow(?string $json): array {
    $schedule=\App\Services\LoadingScheduleService::normalize((string)$json);
    foreach (\App\Services\LoadingScheduleService::days() as $day=>$label) {
        if (!empty($schedule[$day][0])) { return $schedule[$day][0]; }
    }
    return ['from'=>'','to'=>''];
}
}
