<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Core\Audit;
final class DashboardGreetingSettingsService
{
    public static function save(PDO $pdo, array $input, ?int $actorId): string
    {
        $action = (string)($input['action'] ?? 'save_quote');

        if ($action === 'save_time_settings') {
            $settings = \App\Services\DashboardGreetingTimeService::validateTimeSettings([
                'morning' => $input['time_morning_start'] ?? '',
                'midday' => $input['time_midday_start'] ?? '',
                'afternoon' => $input['time_afternoon_start'] ?? '',
                'evening' => $input['time_evening_start'] ?? '',
            ]);
            $labels = [
                'morning' => 'Morgen',
                'midday' => 'Mittag',
                'afternoon' => 'Nachmittag',
                'evening' => 'Abend',
            ];
            foreach ($settings as $scope => $value) {
                \App\Services\OfferSettingStore::save($pdo,
                    'dashboard_greeting_time_'.$scope.'_start',
                    $value,
                    'text',
                    'Startseiten-Begrüßung Start '.$labels[$scope],
                    'Startzeit für den Tageszeit-Trigger „'.$labels[$scope].'“.'
                );
            }
            Audit::log('dashboard.greetings.time_settings_updated', $actorId, 'offer_settings', 'dashboard_greetings_time', $settings);
            return '/system/settings/dashboard-greetings?saved=1#time-settings';
        }

        if ($action === 'save_ai_settings') {
            \App\Services\OfferSettingStore::save($pdo, 'dashboard_greeting_ai_endpoint', trim((string)($input['dashboard_greeting_ai_endpoint'] ?? '')), 'text', 'Startseiten-Begrüßung KI-Endpunkt', 'OpenAI-kompatibler Chat-Completions-Endpunkt.');
            \App\Services\OfferSettingStore::save($pdo, 'dashboard_greeting_ai_model', trim((string)($input['dashboard_greeting_ai_model'] ?? '')), 'text', 'Startseiten-Begrüßung KI-Modell', 'Modellname für die KI-Befüllung der Startseiten-Sprüche.');
            $apiKey = trim((string)($input['dashboard_greeting_ai_api_key'] ?? ''));
            if ($apiKey !== '') {
                \App\Services\OfferSettingStore::save($pdo, 'dashboard_greeting_ai_api_key_encrypted', \App\Services\DashboardGreetingCipher::encrypt($pdo, $apiKey), 'text', 'Startseiten-Begrüßung KI API-Key', 'Verschlüsselter API-Key für die KI-Befüllung.');
            }
            Audit::log('dashboard.greetings.ai_settings_updated', $actorId, 'offer_settings', 'dashboard_greetings_ai');
            return '/system/settings/dashboard-greetings?saved=1';
        }

        if ($action === 'ai_generate') {
            $created = \App\Services\DashboardGreetingAiService::generate($actorId, $pdo, (int)($input['ai_count'] ?? 12), (string)($input['ai_tone'] ?? ''));
            Audit::log('dashboard.greetings.ai_generated', $actorId, 'dashboard_greeting_quotes', 'ai', ['created' => $created]);
            return '/system/settings/dashboard-greetings?saved=1&created='.$created;
        }

        if ($action === 'deactivate_quote') {
            if (!\App\Services\DashboardGreetingSchemaService::schemaReady($pdo)) {
                throw new \RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.');
            }

            $id = max(0, (int)($input['id'] ?? 0));
            if ($id > 0) {
                $statement = $pdo->prepare('UPDATE dashboard_greeting_quotes SET is_active=0, updated_at=NOW() WHERE id=:id');
                $statement->execute([':id' => $id]);
                Audit::log('dashboard.greetings.deactivated', $actorId, 'dashboard_greeting_quotes', (string)$id);
            }
            return '/system/settings/dashboard-greetings?saved=1';
        }

        $id = max(0, (int)($input['id'] ?? 0));
        \App\Services\DashboardGreetingService::saveQuote($actorId,
            $pdo,
            $id,
            (string)($input['quote_text'] ?? ''),
            (string)($input['time_scope'] ?? 'all'),
            (string)($input['weekday_scope'] ?? 'all'),
            (string)($input['month_scope'] ?? 'all'),
            (string)($input['season_scope'] ?? 'all'),
            (string)($input['category'] ?? ''),
            isset($input['is_active'])
        );
        Audit::log('dashboard.greetings.saved', $actorId, 'dashboard_greeting_quotes', (string)$id);
        return '/system/settings/dashboard-greetings?saved=1';
    }
    public static function data(PDO $pdo, array $query, string $error): array
    {
        $schemaReady = \App\Services\DashboardGreetingSchemaService::schemaReady($pdo);
        $triggerSchemaReady = $schemaReady && \App\Services\DashboardGreetingSchemaService::triggerSchemaReady($pdo);
        $edit = [
            'id' => 0,
            'quote_text' => '',
            'time_scope' => 'all',
            'weekday_scope' => 'all',
            'month_scope' => 'all',
            'season_scope' => 'all',
            'category' => 'Alltag',
            'is_active' => 1,
        ];
        $quotes = [];

        if ($schemaReady) {
            $editId = max(0, (int)($query['edit'] ?? 0));
            if ($editId > 0) {
                $statement = $pdo->prepare('SELECT * FROM dashboard_greeting_quotes WHERE id=:id LIMIT 1');
                $statement->execute([':id' => $editId]);
                $edit = $statement->fetch(PDO::FETCH_ASSOC) ?: $edit;
            }

            $statement = $pdo->query('SELECT * FROM dashboard_greeting_quotes ORDER BY is_active DESC, time_scope, category, sort_order, id DESC');
            $quotes = $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        }

        foreach ($quotes as &$quote) {
            foreach (['time','weekday','month','season'] as $dimension) { $quote[$dimension.'_label'] = DashboardGreetingTimeService::triggerLabel($pdo, $dimension, (string)($quote[$dimension.'_scope'] ?? 'all')); }
        }
        unset($quote);
        $activeCount = count(array_filter($quotes, static fn (array $quote): bool => !empty($quote['is_active'])));
        $endpoint = OfferSettingStore::get($pdo, 'dashboard_greeting_ai_endpoint', 'https://api.openai.com/v1/chat/completions');
        $model = OfferSettingStore::get($pdo, 'dashboard_greeting_ai_model', '');
        $apiConfigured = trim((string)OfferSettingStore::get($pdo,
            'dashboard_greeting_ai_api_key_encrypted',
            OfferSettingStore::get($pdo, 'dashboard_greeting_ai_api_key', '')
        )) !== '';

        return [
            'error' => $error,
            'schemaReady' => $schemaReady,
            'triggerSchemaReady' => $triggerSchemaReady,
            'edit' => $edit,
            'quotes' => $quotes,
            'activeCount' => $activeCount,
            'endpoint' => $endpoint,
            'model' => $model,
            'apiConfigured' => $apiConfigured,
            'timeSettings' => \App\Services\DashboardGreetingTimeService::timeSettings($pdo),
            'scopes' => \App\Services\DashboardGreetingTimeService::scopes($pdo),
            'weekdayScopes' => \App\Services\DashboardGreetingTimeService::weekdayScopes(),
            'monthScopes' => \App\Services\DashboardGreetingTimeService::monthScopes(),
            'seasonScopes' => \App\Services\DashboardGreetingTimeService::seasonScopes(),
        ];
    }
}
