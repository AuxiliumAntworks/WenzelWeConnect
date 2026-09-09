<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DateTimeImmutable;
final class DashboardGreetingPageService
{
    public static function data(PDO $pdo, array $user): array
    {
        $now = new DateTimeImmutable('now', \App\Services\DashboardGreetingTimeService::timezone());
        $scope = \App\Services\DashboardGreetingTimeService::timeScope($pdo, $now);
        $name = trim((string)($user['name'] ?? $user['username'] ?? ''));
        $firstName = trim((string)preg_split('/\s+/u', $name)[0]);
        $greeting = \App\Services\DashboardGreetingTimeService::label($scope) . ($firstName !== '' ? ', ' . $firstName : '');
        $quote = \App\Services\DashboardGreetingService::pick($pdo, (int)($user['id'] ?? 0), $scope, $now);
        $quoteText = trim((string)($quote['quote_text'] ?? ''));
        if ($quoteText === '') {
            $quoteText = 'Heute ist ein guter Tag, um Dinge klarer, schneller und besser zu machen.';
        }
        $scopeLabel = DashboardGreetingTimeService::scopeLabel($scope);
        return compact('now', 'scope', 'greeting', 'quoteText', 'scopeLabel');
    }
}
