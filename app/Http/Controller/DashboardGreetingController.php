<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use Throwable;

final class DashboardGreetingController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('settings.dashboard');
        \require_offers_ready();

        $pdo = Database::pdo();
        $error = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();

            try {
                $this->handlePost($pdo);
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        $schemaReady = \wenzel_dashboard_greeting_schema_ready($pdo);
        $triggerSchemaReady = $schemaReady && \wenzel_dashboard_greeting_trigger_schema_ready();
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
            $editId = max(0, (int)($_GET['edit'] ?? 0));
            if ($editId > 0) {
                $statement = $pdo->prepare('SELECT * FROM dashboard_greeting_quotes WHERE id=:id LIMIT 1');
                $statement->execute([':id' => $editId]);
                $edit = $statement->fetch(PDO::FETCH_ASSOC) ?: $edit;
            }

            $statement = $pdo->query('SELECT * FROM dashboard_greeting_quotes ORDER BY is_active DESC, time_scope, category, sort_order, id DESC');
            $quotes = $statement ? ($statement->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        }

        $activeCount = count(array_filter($quotes, static fn (array $quote): bool => !empty($quote['is_active'])));
        $endpoint = \offer_setting_value('dashboard_greeting_ai_endpoint', 'https://api.openai.com/v1/chat/completions');
        $model = \offer_setting_value('dashboard_greeting_ai_model', '');
        $apiConfigured = trim((string)\offer_setting_value(
            'dashboard_greeting_ai_api_key_encrypted',
            \offer_setting_value('dashboard_greeting_ai_api_key', '')
        )) !== '';

        return $this->render('settings/dashboard-greetings', [
            'error' => $error,
            'schemaReady' => $schemaReady,
            'triggerSchemaReady' => $triggerSchemaReady,
            'edit' => $edit,
            'quotes' => $quotes,
            'activeCount' => $activeCount,
            'endpoint' => $endpoint,
            'model' => $model,
            'apiConfigured' => $apiConfigured,
            'timeSettings' => \wenzel_dashboard_greeting_time_settings(),
            'scopes' => \wenzel_dashboard_greeting_scopes(),
            'weekdayScopes' => \wenzel_dashboard_greeting_weekday_scopes(),
            'monthScopes' => \wenzel_dashboard_greeting_month_scopes(),
            'seasonScopes' => \wenzel_dashboard_greeting_season_scopes(),
        ]);
    }

    private function handlePost(PDO $pdo): never
    {
        $action = (string)($_POST['action'] ?? 'save_quote');

        if ($action === 'save_time_settings') {
            $settings = \wenzel_dashboard_greeting_validate_time_settings([
                'morning' => $_POST['time_morning_start'] ?? '',
                'midday' => $_POST['time_midday_start'] ?? '',
                'afternoon' => $_POST['time_afternoon_start'] ?? '',
                'evening' => $_POST['time_evening_start'] ?? '',
            ]);
            $labels = [
                'morning' => 'Morgen',
                'midday' => 'Mittag',
                'afternoon' => 'Nachmittag',
                'evening' => 'Abend',
            ];
            foreach ($settings as $scope => $value) {
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
                    'dashboard_greeting_time_'.$scope.'_start',
                    $value,
                    'text',
                    'Startseiten-Begrüßung Start '.$labels[$scope],
                    'Startzeit für den Tageszeit-Trigger „'.$labels[$scope].'“.'
                );
            }
            Audit::log('dashboard.greetings.time_settings_updated', \current_user_id(), 'offer_settings', 'dashboard_greetings_time', $settings);
            $this->redirect('/admin/settings/dashboard-greetings?saved=1#time-settings');
        }

        if ($action === 'save_ai_settings') {
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'dashboard_greeting_ai_endpoint', trim((string)($_POST['dashboard_greeting_ai_endpoint'] ?? '')), 'text', 'Startseiten-Begrüßung KI-Endpunkt', 'OpenAI-kompatibler Chat-Completions-Endpunkt.');
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'dashboard_greeting_ai_model', trim((string)($_POST['dashboard_greeting_ai_model'] ?? '')), 'text', 'Startseiten-Begrüßung KI-Modell', 'Modellname für die KI-Befüllung der Startseiten-Sprüche.');
            $apiKey = trim((string)($_POST['dashboard_greeting_ai_api_key'] ?? ''));
            if ($apiKey !== '') {
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'dashboard_greeting_ai_api_key_encrypted', \wenzel_dashboard_greeting_ai_encrypt($apiKey), 'text', 'Startseiten-Begrüßung KI API-Key', 'Verschlüsselter API-Key für die KI-Befüllung.');
            }
            Audit::log('dashboard.greetings.ai_settings_updated', \current_user_id(), 'offer_settings', 'dashboard_greetings_ai');
            $this->redirect('/admin/settings/dashboard-greetings?saved=1');
        }

        if ($action === 'ai_generate') {
            $created = \wenzel_dashboard_greeting_ai_generate($pdo, (int)($_POST['ai_count'] ?? 12), (string)($_POST['ai_tone'] ?? ''));
            Audit::log('dashboard.greetings.ai_generated', \current_user_id(), 'dashboard_greeting_quotes', 'ai', ['created' => $created]);
            $this->redirect('/admin/settings/dashboard-greetings?saved=1&created='.$created);
        }

        if ($action === 'deactivate_quote') {
            if (!\wenzel_dashboard_greeting_schema_ready($pdo)) {
                throw new \RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.');
            }

            $id = max(0, (int)($_POST['id'] ?? 0));
            if ($id > 0) {
                $statement = $pdo->prepare('UPDATE dashboard_greeting_quotes SET is_active=0, updated_at=NOW() WHERE id=:id');
                $statement->execute([':id' => $id]);
                Audit::log('dashboard.greetings.deactivated', \current_user_id(), 'dashboard_greeting_quotes', (string)$id);
            }
            $this->redirect('/admin/settings/dashboard-greetings?saved=1');
        }

        $id = max(0, (int)($_POST['id'] ?? 0));
        \wenzel_dashboard_greeting_save_quote(
            $pdo,
            $id,
            (string)($_POST['quote_text'] ?? ''),
            (string)($_POST['time_scope'] ?? 'all'),
            (string)($_POST['weekday_scope'] ?? 'all'),
            (string)($_POST['month_scope'] ?? 'all'),
            (string)($_POST['season_scope'] ?? 'all'),
            (string)($_POST['category'] ?? ''),
            isset($_POST['is_active'])
        );
        Audit::log('dashboard.greetings.saved', \current_user_id(), 'dashboard_greeting_quotes', (string)$id);
        $this->redirect('/admin/settings/dashboard-greetings?saved=1');
    }
}
