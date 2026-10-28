<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use PDO;
use RuntimeException;

/** Installation-wide settings; no customer or tenant data is sent to OpenAI. */
final class AiSettingsService
{
    public const SETTING = 'contact_signature_ai_secret_config';

    public function __construct(private readonly ?PDO $pdo) {}

    /** Shared recognition key; retain the older signature-specific environment name. */
    private static function environmentApiKey(): string
    {
        $shared = trim((string)Env::get('OPENAI_APIKEY', ''));
        return $shared !== '' ? $shared : trim((string)Env::get('CONTACT_SIGNATURE_OPENAI_API_KEY', ''));
    }

    public static function defaults(): array
    {
        return [
            'enabled'=>filter_var(Env::get('CONTACT_SIGNATURE_AI_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN),
            'model'=>trim((string)Env::get('CONTACT_SIGNATURE_OPENAI_MODEL', 'gpt-4.1-mini')),
            'infer_salutation'=>true, 'normalize_phone'=>true, 'additional_instructions'=>'',
            'key_source'=>'env', 'api_key_encrypted'=>'', 'api_region'=>OpenAiEndpoint::DEFAULT_REGION,
        ];
    }

    private function stored(): array
    {
        if ($this->pdo === null) { return ['', []]; }
        $query = $this->pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key AND is_active=1 LIMIT 1');
        $query->execute([':key'=>self::SETTING]);
        $raw = $query->fetchColumn();
        if ($raw === false || $raw === '') { return ['', []]; }
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new AiSettingsDataException('Die gespeicherten KI-Einstellungen sind kein vollständiger gültiger JSON-Datensatz. Möglicherweise wurde der Inhalt beim Speichern abgeschnitten. Bitte Migration 358 und eine Wiederherstellung aus einer intakten Sicherung prüfen. Der gespeicherte Inhalt wird nicht überschrieben.');
        }
        if (!in_array($data['version'] ?? null, [1, 2], true)) {
            throw new AiSettingsDataException('Die gespeicherten KI-Einstellungen haben eine nicht unterstützte Formatversion. Bitte den bereitgestellten Programmstand prüfen. Der gespeicherte Inhalt wird nicht überschrieben.');
        }
        return [(string)$raw, $data];
    }

    private static function expanded(array $stored): array
    {
        $settings = array_replace(self::defaults(), $stored);
        $profiles = AiRecognitionCatalog::profiles($settings);
        if (isset($stored['recognitions'])) {
            if (!is_array($stored['recognitions'])) { throw new AiSettingsDataException('Die gespeicherte Struktur der Erkennungseinstellungen ist ungültig. Bitte eine intakte Sicherung prüfen.'); }
            foreach ($profiles as $key=>$defaults) {
                $saved = $stored['recognitions'][$key] ?? [];
                if (!is_array($saved)) { throw new AiSettingsDataException('Die gespeicherte Struktur der Erkennungseinstellungen ist ungültig. Bitte eine intakte Sicherung prüfen.'); }
                $profiles[$key] = array_replace($defaults, array_intersect_key($saved, $defaults));
            }
        }
        $settings['recognitions'] = $profiles;
        $settings['recognitions']['european_holidays']['official_sources'] = EuropeanHolidaySourceSettings::validate($settings['recognitions']['european_holidays']['official_sources']);
        return $settings;
    }

    public function runtime(string $recognition = 'contact_signature'): array
    {
        [, $stored] = $this->stored();
        $settings = self::expanded($stored);
        if (!isset(AiRecognitionCatalog::all()[$recognition])) { throw new RuntimeException('Unbekannte KI-Erkennung.'); }
        $profile = $settings['recognitions'][$recognition];
        $apiKey = match ($settings['key_source']) {
            'stored' => AiSettingsSecret::decrypt($settings['api_key_encrypted']),
            'none' => '',
            default => self::environmentApiKey(),
        };
        $profile['enabled'] = $settings['enabled'] && $profile['enabled'];
        // Resolve before any request; an invalid stored region must not reach another endpoint.
        $region = OpenAiEndpoint::validRegion($settings['api_region']);
        return $profile + ['api_key'=>$apiKey, 'key_source'=>$settings['key_source'], 'api_region'=>$region, 'responses_url'=>OpenAiEndpoint::responsesUrl($region)];
    }

    /** Public view data deliberately excludes plaintext and encrypted secrets. */
    public function data(): array
    {
        [$raw, $stored] = $this->stored();
        $settings = self::expanded($stored);
        $keyError = '';
        try { $configured = $this->runtime()['api_key'] !== ''; }
        catch (RuntimeException $e) { $configured = false; $keyError = $e->getMessage(); }
        unset($settings['api_key_encrypted']);
        return $settings + [
            'revision'=>hash('sha256', $raw), 'key_configured'=>$configured, 'key_error'=>$keyError,
            'configuration_source'=>$raw === '' ? 'env' : 'settings',
            'env_key_present'=>self::environmentApiKey() !== '',
        ];
    }

    public function save(array $input): void
    {
        if ($this->pdo === null) { throw new RuntimeException('Die Einstellungsdatenbank ist nicht verfügbar.'); }
        [$raw, $stored] = $this->stored();
        $read = static function(string $name, string $default = '') use ($input): string {
            if (!is_string($input[$name] ?? $default)) { throw new RuntimeException('Ungültige KI-Eingabe.'); }
            return trim($input[$name] ?? $default);
        };
        if (!hash_equals(hash('sha256', $raw), $read('revision'))) { throw new RuntimeException('Die KI-Einstellungen wurden inzwischen geändert. Bitte die Seite neu laden.'); }
        $settings = self::expanded($stored);
        $previous = $settings;
        $settings['enabled'] = $read('enabled') === '1';
        // Forms opened before the region field existed keep the stored region.
        if (array_key_exists('api_region', $input)) { $settings['api_region'] = OpenAiEndpoint::validRegion($input['api_region']); }
        if (($input['recognition_settings_present'] ?? '') === '1') {
            $rawProfiles = $input['recognitions'] ?? null;
            if (!is_array($rawProfiles) || array_diff(array_keys($rawProfiles), array_keys(AiRecognitionCatalog::all()))) {
                throw new RuntimeException('Ungültige Erkennungseinstellungen.');
            }
            foreach (AiRecognitionCatalog::all() as $id=>$definition) {
                // Already open settings forms predate the new recognition: preserve it.
                if (in_array($id, ['freight_matrix', 'offer_address', 'european_holidays'], true) && !array_key_exists($id, $rawProfiles)) { continue; }
                $rawProfile = $rawProfiles[$id] ?? null;
                if (!is_array($rawProfile)) { throw new RuntimeException('Bitte alle Erkennungsbereiche übermitteln.'); }
                $profile = [];
                foreach (['enabled', ...array_keys($definition['options'])] as $field) {
                    $value = $rawProfile[$field] ?? '';
                    if (!is_string($value) || !in_array($value, ['', '1'], true)) { throw new RuntimeException('Ungültige Erkennungsoption.'); }
                    $profile[$field] = $value === '1';
                }
                $profile['model'] = self::validModel($rawProfile['model'] ?? null);
                $profile['additional_instructions'] = self::validRules($rawProfile['additional_instructions'] ?? '');
                $profile['instructions'] = self::validInstructions($rawProfile['instructions'] ?? ($settings['recognitions'][$id]['instructions'] ?? ''), $id, $settings['recognitions'][$id]);
                foreach ($definition['text_fields'] ?? [] as $field=>$metadata) { $profile[$field] = self::validRules($rawProfile[$field] ?? $settings['recognitions'][$id][$field]); }
                if ($id === 'european_holidays') {
                    $profile['official_sources'] = ($input['holiday_sources_present'] ?? '') === '1'
                        ? EuropeanHolidaySourceSettings::validate($rawProfile['official_sources'] ?? null)
                        : $settings['recognitions'][$id]['official_sources'];
                }
                $settings['recognitions'][$id] = $profile;
            }
        } else {
            // Old forms keep their semantics; loading-specific settings are preserved.
            $settings['recognitions']['contact_signature'] = [
                'enabled'=>$settings['recognitions']['contact_signature']['enabled'],
                'instructions'=>$settings['recognitions']['contact_signature']['instructions'] ?? '',
                'model'=>self::validModel($read('model')),
                'additional_instructions'=>self::validRules($read('additional_instructions')),
                'infer_salutation'=>$read('infer_salutation') === '1',
                'normalize_phone'=>$read('normalize_phone') === '1',
            ];
        }
        // Keep the legacy projection for compatibility; runtime uses the selected task only.
        foreach (['model','additional_instructions','infer_salutation','normalize_phone'] as $field) {
            $settings[$field] = $settings['recognitions']['contact_signature'][$field];
        }
        $action = $read('key_action', 'keep');
        if (!in_array($action, ['keep','replace','env','remove'], true)) { throw new RuntimeException('Ungültige Aktion für den API-Schlüssel.'); }
        $key = $read('api_key');
        if ($action === 'replace') {
            if (preg_match('/^sk-[A-Za-z0-9_-]{16,500}$/D', $key) !== 1) { throw new RuntimeException('Bitte einen gültigen OpenAI-Projekt-API-Schlüssel eintragen.'); }
            $settings['api_key_encrypted'] = AiSettingsSecret::encrypt($key);
            $settings['key_source'] = 'stored';
        } elseif ($key !== '') {
            throw new RuntimeException('Zum Speichern des eingegebenen API-Schlüssels bitte „Neuen Schlüssel speichern“ auswählen.');
        } elseif ($action === 'env' || $action === 'remove') {
            $settings['api_key_encrypted'] = '';
            $settings['key_source'] = $action === 'env' ? 'env' : 'none';
        }
        $settings = AiInstructionVersionService::recordChanges($settings, $previous);
        $this->persist($raw, $settings);
    }

    private function persist(string $raw, array $settings): void
    {
        foreach (['model','additional_instructions','infer_salutation','normalize_phone'] as $field) {
            $settings[$field] = $settings['recognitions']['contact_signature'][$field];
        }
        $settings['version'] = 2;
        $encoded = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertStorageCapacity($encoded);
        if ($raw === '') {
            $statement = $this->pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES (:key,:value,\'json\',\'KI-Einstellungen\',\'Installationweite KI-Erkennungsfunktionen\',1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
            $statement->execute([':key'=>self::SETTING, ':value'=>$encoded]);
        } else {
            $comparison = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'BINARY setting_value=BINARY :previous' : 'setting_value=:previous';
            $statement = $this->pdo->prepare('UPDATE offer_settings SET setting_value=:value, updated_at=CURRENT_TIMESTAMP WHERE setting_key=:key AND '.$comparison.' AND is_active=1');
            $statement->execute([':key'=>self::SETTING, ':value'=>$encoded, ':previous'=>$raw]);
            if ($statement->rowCount() === 0 && $encoded !== $raw) { throw new RuntimeException('Die KI-Einstellungen wurden inzwischen geändert. Bitte neu laden.'); }
        }
    }

    private function assertStorageCapacity(string $encoded): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { return; }
        // Non-strict MySQL/MariaDB silently truncates TEXT. Check bytes before any write.
        $capacity = $this->pdo->query("SELECT CHARACTER_OCTET_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_settings' AND COLUMN_NAME='setting_value'")->fetchColumn();
        if ($capacity === false || $capacity === null || !is_numeric($capacity)) {
            throw new RuntimeException('Die Speicherkapazität der KI-Einstellungsdatenbank konnte nicht geprüft werden. Die Einstellungen wurden nicht gespeichert.');
        }
        if (strlen($encoded) > (int)$capacity) {
            throw new RuntimeException('Die KI-Anweisungsversionen überschreiten die Größe der Einstellungsdatenbankspalte. Bitte Migration 358 (LONGTEXT) ausführen. Die bisherigen Einstellungen bleiben unverändert.');
        }
    }

    public function instructionVersion(array $input): array
    {
        if ($this->pdo === null) { throw new RuntimeException('Die Einstellungsdatenbank ist nicht verfügbar.'); }
        [$raw, $stored] = $this->stored();
        if (!is_string($input['revision'] ?? null) || !hash_equals(hash('sha256', $raw), $input['revision'])) {
            throw new RuntimeException('Die KI-Einstellungen wurden inzwischen geändert. Bitte die Seite neu laden.');
        }
        $action = is_string($input['instruction_action'] ?? null) ? $input['instruction_action'] : '';
        [$operation, $id] = array_pad(explode(':', $action, 2), 2, '');
        $definition = AiRecognitionCatalog::all()[$id] ?? null;
        if (!$definition || !in_array($operation, ['create','activate'], true)) { throw new RuntimeException('Ungültige Versionsaktion.'); }
        $settings = self::expanded($stored);
        if ($operation === 'create') {
            $values = $input['recognitions'][$id] ?? null;
            if (!is_array($values)) { throw new RuntimeException('Bitte die Anweisungen für diese Erkennung übermitteln.'); }
            $profile = $settings['recognitions'][$id];
            $profile['additional_instructions'] = self::validRules($values['additional_instructions'] ?? '');
            $profile['instructions'] = self::validInstructions($values['instructions'] ?? ($profile['instructions'] ?? ''), $id, $settings['recognitions'][$id]);
            foreach ($definition['options'] as $field=>$metadata) {
                if (empty($metadata['versioned'])) { continue; }
                $value = $values[$field] ?? '';
                if (!is_string($value) || !in_array($value, ['', '1'], true)) { throw new RuntimeException('Ungültige Erkennungsoption.'); }
                $profile[$field] = $value === '1';
            }
            foreach ($definition['text_fields'] ?? [] as $field=>$metadata) { $profile[$field] = self::validRules($values[$field] ?? $profile[$field]); }
            $name = $input['version_names'][$id] ?? '';
            if (!is_string($name)) { throw new RuntimeException('Ungültiger Versionsname.'); }
            $created = AiInstructionVersionService::create($settings, $id, $profile, $name);
            $settings = $created['settings']; $version = $created['version'];
        } else {
            $version = filter_var($input['selected_versions'][$id] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$version) { throw new RuntimeException('Bitte eine vorhandene Anweisungsversion wählen.'); }
            $settings = AiInstructionVersionService::activate($settings, $id, $version);
        }
        $this->persist($raw, $settings);
        return ['recognition'=>$id,'version'=>$version,'operation'=>$operation];
    }

    private static function validInstructions(mixed $value, string $id, array $previous): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 20000) {
            throw new RuntimeException('Die KI-Anweisung darf höchstens 20.000 Zeichen enthalten.');
        }
        $value = trim($value);
        $definition = AiRecognitionCatalog::all()[$id];
        // An unchanged automatic text stays automatic, so option switches still update it.
        if (empty($previous['instructions']) && $value === $definition['service']::editableInstructions($previous)) { return ''; }
        return $value;
    }

    private static function validModel(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,149}$/D', trim($value)) !== 1) {
            throw new RuntimeException('Bitte für jede Erkennung eine gültige OpenAI-Modellkennung eintragen.');
        }
        return trim($value);
    }

    private static function validRules(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 6000) {
            throw new RuntimeException('Zusätzliche Regeln dürfen je Erkennung höchstens 6.000 Zeichen enthalten.');
        }
        return trim($value);
    }

    /** Restore nonsecret submitted fields after a validation error. */
    public static function formValues(array $settings, array $input): array
    {
        $settings['enabled'] = ($input['enabled'] ?? '') === '1';
        if (is_string($input['key_action'] ?? null) && in_array($input['key_action'], ['keep','replace','env','remove'], true)) { $settings['key_action'] = $input['key_action']; }
        if (is_string($input['api_region'] ?? null) && isset(OpenAiEndpoint::regions()[$input['api_region']])) { $settings['api_region'] = $input['api_region']; }
        foreach (AiRecognitionCatalog::all() as $id=>$definition) {
            if (is_string($input['version_names'][$id] ?? null)) { $settings['version_form_names'][$id] = mb_substr($input['version_names'][$id], 0, 120); }
            $raw = $input['recognitions'][$id] ?? null;
            if (!is_array($raw)) { continue; }
            foreach (['model','additional_instructions','instructions', ...array_keys($definition['text_fields'] ?? [])] as $field) {
                if (is_string($raw[$field] ?? null)) { $settings['recognitions'][$id][$field] = mb_substr($raw[$field], 0, $field === 'instructions' ? 20000 : 6000); }
            }
            if ($id === 'european_holidays' && ($input['holiday_sources_present'] ?? '') === '1') {
                $settings['recognitions'][$id]['official_sources'] = EuropeanHolidaySourceSettings::formValues($settings['recognitions'][$id]['official_sources'], $raw['official_sources'] ?? null);
            }
            foreach (['enabled', ...array_keys($definition['options'])] as $field) {
                $settings['recognitions'][$id][$field] = ($raw[$field] ?? '') === '1';
            }
        }
        return $settings;
    }

}
